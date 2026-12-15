<?php

namespace Artwork\Modules\ExternalIssue\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Core\FileHandling\Download\PrivateFileResponse;
use Artwork\Core\FileHandling\Naming\StoredFileName;
use Artwork\Modules\ExternalIssue\Exports\ExternalIssueListExport;
use Artwork\Modules\ExternalIssue\Http\Requests\StoreExternalIssueRequest;
use Artwork\Modules\ExternalIssue\Http\Requests\UpdateExternalIssueRequest;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\GeneralSettings\Services\InstanceFormatter;
use Artwork\Modules\ExternalIssue\Enums\ExternalIssuePaymentMethodEnum;
use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\ExternalIssue\Models\ExternalIssueFile;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\ExternalIssue\Services\ExternalIssueService;
use Artwork\Modules\ExternalIssue\Services\RentalCustomerService;
use Artwork\Modules\InternalIssue\Models\InternalIssueFile;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleStatus;
use Artwork\Modules\Inventory\Services\InventoryUserFilterShareService;
use Artwork\Modules\MaterialSet\Models\MaterialSet;
use Artwork\Modules\Project\Services\ProjectTabService;
use Artwork\Modules\User\Models\User;
use Barryvdh\Snappy\Facades\SnappyPdf;
use Illuminate\Auth\AuthManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExternalIssueController extends Controller
{
    public function __construct(
        protected ExternalIssueService $externalIssueService,
        protected AuthManager $auth,
        protected InventoryUserFilterShareService $inventoryUserFilterShareService,
        protected ProjectTabService $projectTabService,
    ) {
    }

    /**
     * Namenssuche über externe Materialausgaben als Kopierquelle: liefert die
     * Artikel (inkl. pivot.quantity) mit, damit das Frontend sie übernehmen kann.
     */
    public function searchForCopy(): JsonResponse
    {
        $this->authorize('viewAny', ExternalIssue::class);

        $q = trim($this->stringParameter('q') ?? '');
        $excludeId = (int) request()->input('exclude_id', 0);

        $issues = ExternalIssue::query()
            ->with([
                // articles() schließt Papierkorb-Artikel ein (Historie); kopieren lassen sie sich nicht
                'articles' => fn ($articles) => $articles->withoutTrashed(),
                'articles.images',
                'articles.category',
                'articles.subCategory',
            ])
            ->when($excludeId > 0, fn ($builder) => $builder->where('id', '!=', $excludeId))
            ->when($q !== '', fn ($builder) => $builder->where('name', 'like', "%{$q}%"))
            ->orderByDesc('created_at')
            ->limit(15)
            ->get();

        return response()->json($issues);
    }

    public function index()
    {
        // Liste der Verleihe auch mit dem Recht "Verleih"; rentalListScope() zeigt dann nur diese
        $this->authorize($this->onlyRentalsAllowed() ? 'viewRentals' : 'viewAny', ExternalIssue::class);

        $entitiesPerPage = min(max(request()->integer('entitiesPerPage', 10), 1), 100);
        $articleIds = $this->requestedIds('article_ids');

        $issuesQuery = $this->filteredIssuesQuery()->with([
            'files',
            'articles', 'articles.images',
            // $appends room/manufacturer/category/subCategory – sonst drei Abfragen je Artikel
            'articles.properties', 'articles.category', 'articles.subCategory',
            'specialItems',
            'issuedBy',
            'receivedBy',
            'project',
            'crmContact:id,display_name',
            'charges',
        ]);

        // Deep-Link aus der Rückgabe-Erinnerung (?issue=): auf die Seite
        // springen, auf der die Ausgabe liegt — sonst läuft der Link auf
        // Seite 1 ins Leere. Frontend hebt die Zeile anhand des Params hervor.
        $page = null;
        $highlightIssueId = request()?->filled('issue') ? (int) request()->input('issue') : null;
        if ($highlightIssueId !== null && !request()->filled('page')) {
            $position = (clone $issuesQuery)->pluck('id')->search($highlightIssueId);
            if ($position !== false) {
                $page = intdiv($position, max($entitiesPerPage, 1)) + 1;
            }
        }

        $issues = $issuesQuery->paginate($entitiesPerPage, ['*'], 'page', $page);
        // Seite hinter dem Ende (etwa nach dem Löschen der letzten Einträge): letzte vorhandene Seite zeigen
        if ($issues->isEmpty() && $issues->total() > 0 && $issues->currentPage() > $issues->lastPage()) {
            $issues = $issuesQuery->paginate($entitiesPerPage, ['*'], 'page', $issues->lastPage());
        }

        ExternalIssue::preloadArticlePieces($issues->getCollection());

        $this->inventoryUserFilterShareService->getFilterDataForUser($this->auth->user());

        return Inertia::render('IssueOfMaterial/ExternIssueOfMaterialManagement', [
            'issues' => $issues,
            'articlesInFilter' => !empty($articleIds)
                ? InventoryArticle::with(['properties', 'category', 'subCategory'])->whereIn('id', $articleIds)->get()
                : [],
            'materialSets' => MaterialSet::with(
                'items.article',
                'items.article.category',
                'items.article.subCategory',
                'items.article.properties'
            )->get(),
            'detailedArticle' => Inertia::optional(fn () =>
            InventoryArticle::with([
                'category',
                'subCategory',
                'properties',
                'images' => fn ($q) => $q->orderBy('is_main_image', 'desc')->orderBy('id'),
                'statusValues',
                'detailedArticleQuantities.status',
            ])->find(request()?->get('articleId'))),
            // optional, falls du urlParameters nutzt:
            'first_project_tab_id' => $this->projectTabService->getFirstProjectTabId(),
            'urlParameters' => array_merge(request()->only([
                'article_ids', 'date_from', 'date_to', 'issued_by_id', 'received_by_id',
                'project_id', 'overdue_only', 'q', 'issue', 'return_state', 'special_open', 'sort', 'direction',
                'shop_requests',
            ]), ['rental_only' => $this->rentalListScope() === true]),
        ]);
    }

    /**
     * Spalten, nach denen die Liste sortiert werden darf (Parameter `sort`).
     */
    private const SORTABLE_COLUMNS = ['name', 'issue_date', 'return_date', 'material_value', 'external_name'];

    /**
     * Werte des Rückgabe-Filters (Parameter `return_state`).
     */
    private const RETURN_STATES = ['open', 'overdue', 'unreturned', 'returned'];

    /**
     * IDs aus einem Parameter, der als Liste oder kommagetrennt ankommt.
     *
     * @return array<int, int>
     */
    private function requestedIds(string $key): array
    {
        $input = request()->input($key, '');
        $values = is_array($input) ? $input : (is_string($input) && $input !== '' ? explode(',', $input) : []);

        return array_values(array_unique(array_filter(array_map('intval', $values))));
    }

    /**
     * Recht "Verleih" ohne Inventardisposition: von den externen Ausgaben sind nur die Verleihe zugänglich.
     */
    private function onlyRentalsAllowed(): bool
    {
        $user = $this->auth->user();

        return $user instanceof \Artwork\Modules\User\Models\User
            && app(InventoryLendingSettings::class)->rental_desk_enabled
            && !$user->can('viewAny', ExternalIssue::class)
            && $user->can('viewRentals', ExternalIssue::class);
    }

    /**
     * Welche Art die Liste zeigt: true nur Verleihe, false nur Materialausgaben, null beides (ohne
     * Verleih-Arbeitsplatz gibt es die Trennung nicht). Der Deep-Link auf eine bestimmte Ausgabe (?issue=)
     * zeigt die Art, zu der sie gehört.
     */
    private function rentalListScope(): ?bool
    {
        if ($this->onlyRentalsAllowed()) {
            return true;
        }

        if (!app(InventoryLendingSettings::class)->rental_desk_enabled) {
            return request()->boolean('rental_only') ? true : null;
        }

        // Projekt-Tab: alle Ausgaben des Projekts, gleich welcher Art
        if (request()->filled('project_id')) {
            return request()->boolean('rental_only') ? true : null;
        }

        if (request()->filled('issue') && !request()->has('rental_only')) {
            return (bool) ExternalIssue::query()->whereKey((int) request()->input('issue'))->value('is_rental');
        }

        return request()->boolean('rental_only');
    }

    /**
     * Gefilterte und sortierte Ausgaben – gemeinsame Grundlage für Liste und Excel-Export, damit
     * beide dieselben Filter anwenden.
     *
     * @return Builder<ExternalIssue>
     */
    private function filteredIssuesQuery(): Builder
    {
        $articleIds = $this->requestedIds('article_ids');
        $selectedIds = $this->requestedIds('ids');
        $dateFrom = $this->stringParameter('date_from');
        $dateTo   = $this->stringParameter('date_to');
        $issuedBy    = request()->filled('issued_by_id')    ? (int) request()->input('issued_by_id')    : null;
        $receivedBy  = request()->filled('received_by_id')  ? (int) request()->input('received_by_id')  : null;
        $projectId   = request()->filled('project_id')      ? (int) request()->input('project_id')      : null;
        // "Nur überfällige" (alter Parameter, auch im Deep-Link der Erinnerung) = Rückgabe-Filter "overdue"
        $returnState = request()->boolean('overdue_only') ? 'overdue' : request()->input('return_state');
        $returnState = in_array($returnState, self::RETURN_STATES, true) ? $returnState : null;
        $q = trim($this->stringParameter('q') ?? '');
        $sort = in_array(request()->input('sort'), self::SORTABLE_COLUMNS, true) ? request()->input('sort') : null;
        $direction = request()->input('direction') === 'desc' ? 'desc' : 'asc';
        $today = now()->toDateString();
        $rentalOnly = $this->rentalListScope();

        return ExternalIssue::query()
            ->when($selectedIds !== [], fn ($query) => $query->whereIn('external_issues.id', $selectedIds))
            ->when($articleIds !== [], function ($query) use ($articleIds): void {
                $query->whereHas('articles', function ($sub) use ($articleIds): void {
                    $sub->whereIn('inventory_articles.id', $articleIds);
                });
            })
            // Zeitfilter: entweder im Ausgabedatum ODER im Rückgabedatum innerhalb Range
            ->overlapping($dateFrom, $dateTo)
            ->when($issuedBy !== null, fn ($query) => $query->where('issued_by_id', $issuedBy))
            ->when($receivedBy !== null, fn ($query) => $query->where('received_by_id', $receivedBy))
            ->when($projectId !== null, fn ($query) => $query->where('project_id', $projectId))
            // Rückgabe: gleiche Regel wie Verfügbarkeit/Abzeichen (Status, „Erhalten von“, Altbestand)
            // Verleihe sind eine eigene Art: die Liste zeigt Materialausgaben, mit dem Schalter "Ausleihen des
            // Verleihs" stattdessen nur die Verleihe. Eine ausdrückliche Auswahl (ids) gilt unabhängig davon,
            // außer für das Recht "Verleih" allein: dort bleiben es immer nur Verleihe.
            ->when(
                $rentalOnly !== null && ($selectedIds === [] || $this->onlyRentalsAllowed()),
                fn ($query) => $query->where('is_rental', $rentalOnly)
            )
            ->when($returnState === 'overdue', fn ($query) => $query
                ->notReturned()
                ->whereDate('return_date', '<', $today))
            ->when($returnState === 'open', fn ($query) => $query
                ->notReturned()
                ->where(function ($open) use ($today): void {
                    $open->whereNull('return_date')->orWhereDate('return_date', '>=', $today);
                }))
            // noch nicht zurück, ob fällig oder nicht: für die Rückgabe per Scan (das Stück kommt oft verspätet)
            ->when($returnState === 'unreturned', fn ($query) => $query->notReturned())
            ->when($returnState === 'returned', fn ($query) => $query
                ->whereNotIn('external_issues.id', ExternalIssue::query()->notReturned()->select('external_issues.id')))
            // Nur Ausgaben mit noch offenen Sonderartikeln
            ->when(request()->boolean('special_open'), fn ($query) => $query
                ->where('special_items_done', false)
                ->whereHas('specialItems'))
            ->when($q !== '', function ($query) use ($q): void {
                $query->where(function ($sub) use ($q): void {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('external_name', 'like', "%{$q}%")
                        ->orWhere('return_remarks', 'like', "%{$q}%");
                });
            })
            ->when(
                $sort !== null,
                fn ($query) => $query->orderBy($sort, $direction)->orderBy('id'),
                fn ($query) => $query->orderBy('issue_date')->orderBy('return_date')
            );
    }

    /**
     * Excel-Export der Liste mit denselben Filtern wie die Übersicht (mit `ids` nur die Auswahl).
     */
    public function export(): BinaryFileResponse
    {
        $this->authorize('viewAny', ExternalIssue::class);

        // die Tabelle nennt nur Anzahlen: zählen statt ganze Positionen laden
        $issues = $this->filteredIssuesQuery()
            ->with(['issuedBy:id,first_name,last_name', 'receivedBy:id,first_name,last_name', 'project:id,name'])
            ->withCount(['articles', 'specialItems', 'files'])
            ->get();

        return (new ExternalIssueListExport($issues))
            ->download('externe-materialausgaben-' . now()->format('Y-m-d') . '.xlsx');
    }

    /**
     * Löscht mehrere Ausgaben auf einmal. Fehlt für eine davon das Recht, wird keine gelöscht.
     */
    public function bulkDestroy(Request $request): JsonResponse
    {
        // Sammelaktionen gehören zur Liste: erst das Recht für die Liste, dann die Eingabe prüfen
        $this->authorize('viewAny', ExternalIssue::class);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $issues = ExternalIssue::query()->whereIn('id', $validated['ids'])->get();
        abort_unless($issues->count() === count($validated['ids']), 404);
        $issues->each(fn (ExternalIssue $issue) => $this->authorize('delete', $issue));

        // alles oder nichts: scheitert eine Ausgabe, bleibt keine gelöscht
        DB::transaction(fn () => $issues->each(fn (ExternalIssue $issue) => $this->externalIssueService->delete($issue)));

        return response()->json(['deleted' => $issues->count()]);
    }


    public function store(StoreExternalIssueRequest $request): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('create', [
            ExternalIssue::class,
            $request->integer('project_id') ?: null,
            $request->boolean('is_rental') && app(InventoryLendingSettings::class)->rental_desk_enabled,
        ]);

        $issue = $this->externalIssueService->store($request->validated(), $request->file('files', []));
        // zurück zur aufrufenden Seite: aus dem Projekt-Reiter heraus fehlt oft das Recht für die Listenseite
        return redirect()->back();
    }

    public function update(
        UpdateExternalIssueRequest $request,
        ExternalIssue $externalIssue
    ): \Illuminate\Http\RedirectResponse {
        $this->authorize('update', $externalIssue);

        $issue = $this->externalIssueService->update(
            $externalIssue,
            $request->validated(),
            $request->file('files', [])
        );

        // zurück zur aufrufenden Seite: aus dem Projekt-Reiter heraus fehlt oft das Recht für die Listenseite
        return redirect()->back();
    }

    public function destroy(ExternalIssue $externalIssue): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('delete', $externalIssue);

        $this->externalIssueService->delete($externalIssue);

        // zurück zur aufrufenden Seite: aus dem Projekt-Reiter heraus fehlt oft das Recht für die Listenseite
        return redirect()->back();
    }

    /**
     * Rückgabe bestätigen — aus der Übersicht wie aus der Benachrichtigung.
     * redirect()->back(), damit die Notification-Seite nicht verlassen wird.
     */
    public function returnExternal(ExternalIssue $externalIssue, Request $request): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('handleReturn', $externalIssue);

        $validated = $request->validate([
            'return_remarks' => ['nullable', 'string'],
            // Zustand je Position oder Einzelstück: wandert als Status an den Artikel bzw. das Stück
            'conditions' => ['nullable', 'array', 'max:500'],
            'conditions.*.article_id' => ['required', 'integer'],
            'conditions.*.detailed_article_id' => ['nullable', 'integer'],
            'conditions.*.status_id' => ['required', 'integer', 'exists:inventory_article_statuses,id'],
        ]);

        // Zustand nur mit Verleih-Arbeitsplatz: die einfache externe Ausgabe bleibt, wie sie war
        $this->externalIssueService->confirmReturnWithConditions(
            $externalIssue,
            app(InventoryLendingSettings::class)->rental_desk_enabled ? ($validated['conditions'] ?? []) : [],
            $validated['return_remarks'] ?? null,
            $request->exists('return_remarks')
        );

        return redirect()->back();
    }

    public function declineReturn(ExternalIssue $externalIssue): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('handleReturn', $externalIssue);

        $this->externalIssueService->declineReturn($externalIssue);

        return redirect()->back();
    }

    public function setSpecialItemsDone(ExternalIssue $externalIssue): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('update', $externalIssue);

        $this->externalIssueService->markSpecialItemsDone($externalIssue);

        // zurück zur aufrufenden Seite: aus dem Projekt-Reiter heraus fehlt oft das Recht für die Listenseite
        return redirect()->back();
    }

    /**
     * Druckansicht mehrerer Ausgaben in einer PDF-Datei. Reine Ansicht: anders als der Einzeldruck
     * wird nichts gespeichert oder an die Ausgaben gehängt.
     */
    public function printMany(): \Illuminate\Http\Response
    {
        $this->authorize('viewAny', ExternalIssue::class);

        $ids = $this->requestedIds('ids');
        abort_if($ids === [] || count($ids) > 50, 422);

        $issues = ExternalIssue::query()
            ->whereIn('id', $ids)
            ->with([
                'articles.category', 'articles.subCategory', 'specialItems.category', 'specialItems.subCategory',
                'files', 'issuedBy', 'receivedBy', 'charges',
            ])
            ->orderBy('issue_date')
            ->orderBy('return_date')
            ->get();
        abort_unless($issues->count() === count($ids), 404);
        $issues->each(fn (ExternalIssue $issue) => $this->authorize('view', $issue));

        $createdAt = now()->format('d.m.Y');
        $createdBy = $this->auth->user()->full_name;
        // Je Ausgabe ein eigenes Dokument: Snappy fügt mehrere Eingaben zu einer PDF zusammen
        $documents = $issues->map(fn (ExternalIssue $issue): string => view('pdf.external_issue', [
            'issue' => $issue,
            'createdAt' => $createdAt,
            'createdBy' => $createdBy,
        ])->render())->all();

        return response(SnappyPdf::loadHTML($documents)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_INLINE,
                'externe-materialausgaben-' . now()->format('Y-m-d') . '.pdf'
            ),
        ]);
    }

    /**
     * Angaben für den Rückgabe-Dialog: Positionen mit ihren Einzelstücken und die wählbaren Status.
     */
    public function returnOptions(ExternalIssue $externalIssue): JsonResponse
    {
        $this->authorize('handleReturn', $externalIssue);

        // ohne Verleih-Arbeitsplatz bleibt die Rückgabe die bisherige mit Bemerkung
        if (!app(InventoryLendingSettings::class)->rental_desk_enabled) {
            return response()->json(['default_status_id' => null, 'statuses' => [], 'positions' => []]);
        }

        $externalIssue->load('articles');
        $pieces = $externalIssue->article_pieces;

        return response()->json([
            'default_status_id' => InventoryArticleStatus::defaultStatusId(),
            'statuses' => InventoryArticleStatus::query()->orderBy('order')->orderBy('id')->get(['id', 'name', 'color']),
            'positions' => $externalIssue->articles->map(fn (InventoryArticle $article): array => [
                'article_id' => $article->id,
                'name' => $article->name,
                'inventory_number' => $article->inventory_number,
                'quantity' => (int) $article->getRelationValue('pivot')->quantity,
                'pieces' => $pieces[$article->id] ?? [],
                // Artikel mit Einzelstücken: der Status hängt am Stück, nicht an der Position
                'is_detailed_quantity' => (bool) $article->is_detailed_quantity,
            ])->values(),
        ]);
    }

    /**
     * Rückgabe verschieben. Sind Stücke im zusätzlichen Zeitraum schon anderweitig verplant, kommt eine
     * Liste der Engpässe zurück; mit `force` wird trotzdem verlängert.
     */
    public function extend(Request $request, ExternalIssue $externalIssue): JsonResponse
    {
        $this->authorize('update', $externalIssue);

        $validated = $request->validate([
            'return_date' => array_filter([
                'required',
                'date_format:Y-m-d',
                $externalIssue->issue_date ? 'after_or_equal:' . $externalIssue->issue_date->toDateString() : null,
            ]),
            'force' => ['nullable', 'boolean'],
        ]);

        $conflicts = $this->externalIssueService->extensionConflicts($externalIssue, $validated['return_date']);

        if ($conflicts !== [] && !($validated['force'] ?? false)) {
            return response()->json(['conflicts' => $conflicts], 409);
        }

        // derselbe Weg wie das Bearbeiten: alle Erinnerungen gelten für den neuen Termin wieder
        $this->externalIssueService->update($externalIssue, ['return_date' => $validated['return_date']]);

        return response()->json(['return_date' => $externalIssue->return_date->toDateString()]);
    }

    /**
     * Eintrag im Logbuch der Materialausgaben für einen Schritt an der Kasse (Bezahlt-Vermerk, Unterschrift).
     *
     * @param array{old: array<string, mixed>, attributes: array<string, mixed>} $changes
     */
    private function logRentalStep(ExternalIssue $issue, string $event, string $description, array $changes): void
    {
        $this->externalIssueService->logActivity($issue, $event, $description, [
            'translation_key' => $description,
            'issue_type' => 'external',
            'issue_name' => $issue->name,
            'external_name' => $issue->external_name,
            ...$changes,
        ]);
    }

    /**
     * Gespeicherte Unterschrift als Data-URL für das PDF; null, wenn es keine gibt.
     */
    private function signatureImage(ExternalIssue $issue): ?string
    {
        $path = $issue->signature_path;

        return $path && Storage::disk('local')->exists($path)
            ? 'data:image/png;base64,' . base64_encode((string) Storage::disk('local')->get($path))
            : null;
    }

    /**
     * Unterschrift der ausleihenden Person am Bildschirm (Tablet an der Kasse). Eine einfache elektronische
     * Unterschrift: sie steht als Bild auf dem Leihschein, ohne Zertifikat.
     */
    public function sign(
        Request $request,
        ExternalIssue $externalIssue,
        InventoryLendingSettings $lendingSettings
    ): JsonResponse {
        $this->authorize('update', $externalIssue);
        abort_unless($lendingSettings->rental_desk_enabled, 404);

        $validated = $request->validate([
            'signed_name' => ['required', 'string', 'max:255'],
            // PNG als Data-URL aus der Zeichenfläche, höchstens rund 300 KB
            'signature' => ['required', 'string', 'max:420000', 'regex:/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/'],
        ]);

        $binary = base64_decode(substr($validated['signature'], strlen('data:image/png;base64,')), true);
        // nur echte PNG-Dateien: die ersten Bytes sind fest
        abort_if($binary === false || !str_starts_with($binary, "\x89PNG\r\n\x1a\n"), 422);
        // ein kleines PNG kann riesige Maße angeben: nur übliche Größen einer Unterschrift annehmen
        $size = @getimagesizefromstring($binary);
        abort_if($size === false || $size[0] > 2400 || $size[1] > 1200, 422);

        $path = 'external_material_issues/signatures/' . $externalIssue->id . '-' . Str::random(16) . '.png';
        Storage::disk('local')->put($path, $binary);

        if ($externalIssue->signature_path) {
            Storage::disk('local')->delete($externalIssue->signature_path);
        }

        $previousName = $externalIssue->signed_name;
        $externalIssue->update([
            'signature_path' => $path,
            'signed_name' => $validated['signed_name'],
            'signed_at' => now(),
        ]);
        $this->logRentalStep($externalIssue, 'signed', 'External issue signed', [
            'old' => ['signed_name' => $previousName],
            'attributes' => ['signed_name' => $externalIssue->signed_name],
        ]);

        return response()->json(['signed_at' => $externalIssue->signed_at->toIso8601String()]);
    }

    public function unsign(ExternalIssue $externalIssue): JsonResponse
    {
        $this->authorize('update', $externalIssue);

        if ($externalIssue->signature_path) {
            Storage::disk('local')->delete($externalIssue->signature_path);
        }

        $previousName = $externalIssue->signed_name;
        $hadSignature = $externalIssue->signed_at !== null;
        $externalIssue->update(['signature_path' => null, 'signed_name' => null, 'signed_at' => null]);

        if ($hadSignature) {
            $this->logRentalStep($externalIssue, 'signature_removed', 'External issue signature removed', [
                'old' => ['signed_name' => $previousName],
                'attributes' => ['signed_name' => null],
            ]);
        }

        return response()->json(status: 204);
    }

    /**
     * E-Mail und Telefon eines CRM-Kontakts aus den in den Einstellungen gewählten Feldern, um sie beim
     * Verknüpfen in die Ausleihe zu übernehmen.
     */
    public function customerContact(CrmContact $crmContact, RentalCustomerService $rentalCustomers): JsonResponse
    {
        $this->authorize('viewRentals', ExternalIssue::class);
        abort_unless($rentalCustomers->enabled(), 404);
        // Kontaktdaten aus dem CRM nur mit dem Recht, das auch die Kontaktsuche verlangt
        Gate::authorize('crm.contacts.lookup', $crmContact);

        return response()->json($rentalCustomers->contactData($crmContact) + [
            // Hinweis im Verleih-Dialog: die Person hat noch etwas, das längst zurück sein sollte
            'overdue_rentals' => ExternalIssue::query()
                ->where('crm_contact_id', $crmContact->id)
                ->where('is_rental', true)
                ->whereNotNull('handed_over_at')
                ->where('return_date', '<', now()->toDateString())
                ->notReturned()
                ->count(),
        ]);
    }

    /**
     * Ausleihen eines CRM-Kontakts für sein Profil: laufende zuerst, dann vergangene.
     */
    public function contactRentals(
        CrmContact $crmContact,
        RentalCustomerService $rentalCustomers,
        InventoryLendingSettings $lendingSettings
    ): JsonResponse {
        $this->authorize('viewRentals', ExternalIssue::class);
        abort_unless($rentalCustomers->enabled(), 404);

        $issues = ExternalIssue::query()
            ->where('crm_contact_id', $crmContact->id)
            ->with(['articles', 'charges'])
            ->orderByDesc('issue_date')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return response()->json([
            'rentals' => $issues->map(fn (ExternalIssue $issue): array => [
                'id' => $issue->id,
                'name' => $issue->name,
                'issue_date' => $issue->issue_date?->toDateString(),
                'return_date' => $issue->return_date?->toDateString(),
                'returned' => $issue->counts_as_returned,
                'overdue' => $issue->overdue_unreturned,
                'articles' => $issue->articles->map(fn (InventoryArticle $article): array => [
                    'name' => $article->name,
                    'quantity' => (int) $article->getRelationValue('pivot')->quantity,
                ])->values(),
                'total' => $lendingSettings->pricing_enabled ? ($issue->pricing['total'] ?? null) : null,
                'paid_at' => $issue->paid_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    /**
     * Tagesabschluss der Kasse: an einem Tag als bezahlt vermerkte Ausleihen, nach Zahlungsart summiert.
     */
    public function payments(Request $request, InventoryLendingSettings $lendingSettings): JsonResponse
    {
        $this->authorize('viewRentals', ExternalIssue::class);
        abort_unless($lendingSettings->rental_desk_enabled, 404);

        return response()->json($this->dayClose($request));
    }

    /**
     * Tagesabschluss als Datei für die Buchhaltung: `format=csv` (Semikolon, für Excel) oder `format=pdf`.
     */
    public function paymentsExport(
        Request $request,
        InventoryLendingSettings $lendingSettings,
        InstanceFormatter $formatter
    ): \Symfony\Component\HttpFoundation\Response {
        $this->authorize('viewRentals', ExternalIssue::class);
        abort_unless($lendingSettings->rental_desk_enabled, 404);

        $dayClose = $this->dayClose($request);
        $fileName = 'tagesabschluss-' . $dayClose['date'];

        if ($request->query('format') === 'pdf') {
            $pdf = SnappyPdf::loadView('pdf.external_issue_day_close', [
                'dayClose' => $dayClose,
                'createdBy' => $this->auth->user()->full_name,
            ]);

            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => HeaderUtils::makeDisposition(
                    HeaderUtils::DISPOSITION_ATTACHMENT,
                    $fileName . '.pdf'
                ),
            ]);
        }

        $lines = [[
            __('Borrowing slip no.'), __('Paid at'), __('Recipient'), __('Name'), __('Payment method'), __('Amount'),
        ]];
        foreach ($dayClose['rows'] as $row) {
            $lines[] = [
                $row['id'],
                $row['paid_at'] ? $formatter->dateTime($row['paid_at']) : '',
                $row['external_name'],
                $row['name'],
                __(ExternalIssuePaymentMethodEnum::tryFrom((string) $row['payment_method'])?->label() ?? ''),
                $formatter->number($row['total']),
            ];
        }
        $lines[] = [];
        foreach ($dayClose['by_method'] as $group) {
            $lines[] = [
                '', '', '', __('Total'),
                __(ExternalIssuePaymentMethodEnum::tryFrom((string) $group['payment_method'])?->label() ?? ''),
                $formatter->number($group['total']),
            ];
        }
        $lines[] = ['', '', '', __('Total'), '', $formatter->number($dayClose['total'])];

        $stream = fopen('php://temp', 'r+');
        foreach ($lines as $line) {
            // Zellen, die wie eine Formel beginnen, entschärfen: der Empfängername kommt von außen
            fputcsv($stream, array_map(
                static fn (mixed $cell): string => preg_match('/^[=+\-@\t\r]/', (string) $cell) === 1
                    && preg_match('/^-?[\d.,\s]+$/', (string) $cell) !== 1
                    ? "'" . $cell
                    : (string) $cell,
                $line
            ), ';', '"', '');
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        // BOM, damit Excel Umlaute richtig liest
        return response("\xEF\xBB\xBF" . $csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                $fileName . '.csv'
            ),
        ]);
    }

    /**
     * Zahlen des Tagesabschlusses für einen Tag (Parameter `date`, sonst heute).
     *
     * @return array{
     *     date: string,
     *     rows: array<int, array{
     *         id: int, name: string|null, external_name: string|null, paid_at: string|null,
     *         payment_method: string|null, total: float
     *     }>,
     *     by_method: array<int, array{payment_method: string|null, count: int, total: float}>,
     *     total: float
     * }
     */
    private function dayClose(Request $request): array
    {
        $date = $request->query('date');
        $day = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1
            ? \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $date)
            : \Illuminate\Support\Carbon::today();

        $issues = ExternalIssue::query()
            ->whereBetween('paid_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get(['id', 'name', 'external_name', 'paid_at', 'payment_method', 'paid_amount',
                'issue_date', 'return_date', 'price_mode', 'discount_name', 'discount_type', 'discount_value']);
        // Positionen braucht nur der Altbestand ohne festgehaltenen Betrag
        $issues->whereNull('paid_amount')->load(['articles', 'charges']);

        $rows = $issues->map(fn (ExternalIssue $issue): array => [
            'id' => $issue->id,
            'name' => $issue->name,
            'external_name' => $issue->external_name,
            'paid_at' => $issue->paid_at?->toIso8601String(),
            'payment_method' => $issue->payment_method,
            // der beim Vermerk festgehaltene Betrag; ältere Vermerke ohne ihn rechnen mit dem heutigen Preis
            'total' => $issue->paid_amount !== null
                ? (float) $issue->paid_amount
                : (float) ($issue->pricing['total'] ?? 0),
        ]);

        return [
            'date' => $day->toDateString(),
            'rows' => $rows->values()->all(),
            'by_method' => $rows->groupBy('payment_method')
                ->map(fn ($group, $method): array => [
                    'payment_method' => $method === '' ? null : $method,
                    'count' => $group->count(),
                    'total' => round($group->sum('total'), 2),
                ])->values()->all(),
            'total' => round($rows->sum('total'), 2),
        ];
    }

    /**
     * Verleih-Arbeitsplatz der Kasse: laufende Ausleihen, Kennzahlen und der Einstieg in Anfragen und Rückgabe.
     * Die Seite gibt es nur mit eingeschaltetem Verleih-Arbeitsplatz.
     */
    public function rentalDesk(InventoryLendingSettings $lendingSettings): \Inertia\Response
    {
        $this->authorize('viewRentals', ExternalIssue::class);
        abort_unless($lendingSettings->rental_desk_enabled, 404);

        $rentals = ExternalIssue::query()
            ->where('is_rental', true)
            ->notReturned()
            ->with([
                'files',
                'articles', 'articles.images',
                'articles.properties', 'articles.category', 'articles.subCategory',
                'specialItems',
                'issuedBy',
                'receivedBy',
                'project',
                'crmContact:id,display_name',
                'charges',
            ])
            ->orderBy('return_date')
            ->orderBy('id')
            ->get();

        ExternalIssue::preloadArticlePieces($rentals);

        // Reservierung absagen: nur wer über den Shop mit E-Mail angefragt hat, lässt sich benachrichtigen
        $notifiable = \Artwork\Modules\Inventory\Models\InventoryShopRequest::query()
            ->whereIn('external_issue_id', $rentals->pluck('id'))
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->pluck('external_issue_id')
            ->flip();
        $rentals->each(fn (ExternalIssue $issue) => $issue->setAttribute(
            'shop_request_notifiable',
            $notifiable->has($issue->id)
        ));
        // Positionen ohne Leihpreis: die Zeile zeigt „Preis fehlt“, solange nicht bezahlt ist
        if ($lendingSettings->pricing_enabled) {
            $rentals->each(fn (ExternalIssue $issue) => $issue->setAttribute(
                'unpriced_positions',
                $issue->unpricedPositions()
            ));
        }

        $this->inventoryUserFilterShareService->getFilterDataForUser($this->auth->user());

        // zurückgenommen, aber ohne Bezahlt-Vermerk: verschwindet sonst mit der Rückgabe aus dem Blick
        $returnedUnpaid = $lendingSettings->pricing_enabled
            ? ExternalIssue::query()
                ->where('is_rental', true)
                ->where('return_status', ExternalIssue::RETURN_STATUS_RETURNED)
                ->whereNull('paid_at')
                ->with(['articles', 'charges'])
                ->latest('id')
                ->limit(100)
                ->get()
                ->filter(fn (ExternalIssue $issue): bool => (float) ($issue->pricing['total'] ?? 0) > 0)
                ->count()
            : null;

        return Inertia::render('IssueOfMaterial/RentalDesk', [
            'rentals' => $rentals,
            'returnedUnpaid' => $returnedUnpaid,
            'stats' => [
                'active' => $rentals->count(),
                'reserved' => $rentals->filter(
                    fn (ExternalIssue $issue): bool => $issue->rental_state === ExternalIssue::RENTAL_STATE_RESERVED
                )->count(),
                // überfällig ist nur, was auch übergeben wurde; eine nicht abgeholte Reservierung zählt eigens
                'overdue' => $rentals->filter(
                    fn (ExternalIssue $issue): bool => $issue->overdue_unreturned && $issue->handed_over_at !== null
                )->count(),
                'unpaid' => $lendingSettings->pricing_enabled
                    ? $rentals->filter(
                        fn (ExternalIssue $issue): bool => $issue->paid_at === null
                            && (float) ($issue->pricing['total'] ?? 0) > 0
                    )->count()
                    : null,
                // bezahlt, aber seit dem Vermerk ist etwas dazugekommen (Verlängerung, freie Position)
                'rest_open' => $lendingSettings->pricing_enabled
                    ? $rentals->filter(
                        fn (ExternalIssue $issue): bool => $issue->paid_at !== null
                            && (float) $issue->payment_open > 0
                    )->count()
                    : null,
                'due_today' => $rentals->filter(
                    fn (ExternalIssue $issue): bool => $issue->return_date?->isToday() ?? false
                )->count(),
            ],
            'materialSets' => MaterialSet::with(
                'items.article',
                'items.article.category',
                'items.article.subCategory',
                'items.article.properties'
            )->get(),
            'first_project_tab_id' => $this->projectTabService->getFirstProjectTabId(),
        ]);
    }

    /**
     * Bezahlt-Vermerk einer Ausleihe setzen oder zurücknehmen. Die Zahlung selbst läuft außerhalb von artwork.
     */
    public function payment(
        Request $request,
        ExternalIssue $externalIssue,
        InventoryLendingSettings $lendingSettings
    ): JsonResponse {
        $this->authorize('update', $externalIssue);
        abort_unless($lendingSettings->rental_desk_enabled, 404);

        $validated = $request->validate([
            'paid' => ['required', 'boolean'],
            'payment_method' => [
                'nullable',
                'required_if:paid,true',
                \Illuminate\Validation\Rule::enum(ExternalIssuePaymentMethodEnum::class),
            ],
        ]);

        // der Betrag wird festgehalten: der Tagesabschluss ändert sich nicht, wenn die Ausleihe später
        // angepasst wird oder früher zurückkommt
        $externalIssue->loadMissing(['articles', 'charges']);
        $before = [
            'payment_method' => $externalIssue->payment_method,
            'paid_amount' => $externalIssue->paid_amount !== null ? (float) $externalIssue->paid_amount : null,
        ];
        $wasPaid = $externalIssue->paid_at !== null;
        $externalIssue->update($validated['paid']
            ? [
                'paid_at' => now(),
                'payment_method' => $validated['payment_method'],
                'paid_amount' => (float) ($externalIssue->pricing['total'] ?? 0),
            ]
            : ['paid_at' => null, 'payment_method' => null, 'paid_amount' => null]);

        // ein zurückgenommener Vermerk, den es nicht gab, ist kein Eintrag wert
        if ($validated['paid'] || $wasPaid) {
            $this->logRentalStep(
                $externalIssue,
                $validated['paid'] ? 'paid' : 'payment_removed',
                $validated['paid'] ? 'External issue marked as paid' : 'External issue payment note removed',
                [
                    'old' => $before,
                    'attributes' => [
                        'payment_method' => $externalIssue->payment_method,
                        'paid_amount' => $externalIssue->paid_amount !== null
                            ? (float) $externalIssue->paid_amount
                            : null,
                    ],
                ]
            );
        }

        return response()->json([
            'paid_at' => $externalIssue->paid_at?->toIso8601String(),
            'payment_method' => $externalIssue->payment_method,
            'paid_amount' => $externalIssue->paid_amount !== null ? (float) $externalIssue->paid_amount : null,
            'payment_open' => $externalIssue->payment_open,
        ]);
    }

    /**
     * Abrechnung einer Ausleihe als PDF: Empfänger, Positionen, Rabatte und Summe. Keine Rechnung
     * (keine Nummer, kein Steuerausweis); ein Hinweis unter der Summe kommt aus den Einstellungen.
     */
    public function statement(
        ExternalIssue $externalIssue,
        InventoryLendingSettings $lendingSettings,
        GeneralSettings $generalSettings
    ): \Illuminate\Http\Response {
        $this->authorize('view', $externalIssue);
        abort_unless($lendingSettings->pricing_enabled, 404);

        $externalIssue->load(['articles', 'charges']);

        $pdf = SnappyPdf::loadView('pdf.external_issue_statement', [
            'issue' => $externalIssue,
            'note' => $lendingSettings->statement_note,
            'showPayment' => $lendingSettings->rental_desk_enabled,
            'sender' => [
                'name' => $generalSettings->letterhead_name ?: $generalSettings->business_name,
                'street' => $generalSettings->letterhead_street,
                'zip_code' => $generalSettings->letterhead_zip_code,
                'city' => $generalSettings->letterhead_city,
                'email' => $generalSettings->letterhead_email ?: $generalSettings->business_email,
            ],
        ]);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Abrechnung_Nr_' . $externalIssue->id . '.pdf"',
        ]);
    }

    /**
     * Übergabe eines Verleihs eintragen (handed_over true) oder zurücknehmen (false).
     */
    public function handOver(
        Request $request,
        ExternalIssue $externalIssue,
        InventoryLendingSettings $lendingSettings
    ): JsonResponse {
        $this->authorize('update', $externalIssue);
        abort_unless($lendingSettings->rental_desk_enabled && $externalIssue->is_rental, 404);
        abort_if($externalIssue->isReturned(), 409, __('The rental has already been returned.'));

        $validated = $request->validate(['handed_over' => ['required', 'boolean']]);
        $issue = $this->externalIssueService->setHandedOver($externalIssue, (bool) $validated['handed_over']);

        return response()->json([
            'handed_over_at' => $issue->handed_over_at?->toIso8601String(),
            'rental_state' => $issue->rental_state,
        ]);
    }

    /**
     * Reservierung absagen: nur solange der Verleih noch nicht übergeben ist.
     */
    public function cancelReservation(
        Request $request,
        ExternalIssue $externalIssue,
        InventoryLendingSettings $lendingSettings
    ): JsonResponse {
        $this->authorize('delete', $externalIssue);
        abort_unless($lendingSettings->rental_desk_enabled && $externalIssue->is_rental, 404);
        abort_unless(
            $externalIssue->rental_state === ExternalIssue::RENTAL_STATE_RESERVED,
            409,
            __('Only a reservation that has not been handed over can be cancelled.')
        );

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
            'notify_requester' => ['nullable', 'boolean'],
        ]);

        $this->externalIssueService->cancelReservation(
            $externalIssue,
            $validated['reason'] ?? null,
            (bool) ($validated['notify_requester'] ?? false)
        );

        return response()->json(null, 204);
    }

    /**
     * Überfälligen Verleih von Hand per E-Mail anmahnen.
     */
    public function remind(ExternalIssue $externalIssue, InventoryLendingSettings $lendingSettings): JsonResponse
    {
        $this->authorize('update', $externalIssue);
        abort_unless($lendingSettings->rental_desk_enabled && $externalIssue->is_rental, 404);
        abort_unless(
            $externalIssue->handed_over_at !== null && $externalIssue->overdue_unreturned,
            409,
            __('Only an overdue rental can be reminded.')
        );
        abort_if(
            blank($externalIssue->external_email),
            422,
            __('This rental has no e-mail address.')
        );

        $issue = $this->externalIssueService->sendOverdueReminder($externalIssue);

        return response()->json([
            'customer_overdue_notice_sent_at' => $issue->customer_overdue_notice_sent_at?->toIso8601String(),
        ]);
    }

    /**
     * Verspätungsgebühr an einen überfälligen Verleih hängen; die Summe und ein offener Rest kommen zurück.
     */
    public function lateFee(
        Request $request,
        ExternalIssue $externalIssue,
        InventoryLendingSettings $lendingSettings
    ): JsonResponse {
        $this->authorize('update', $externalIssue);
        abort_unless(
            $lendingSettings->rental_desk_enabled && $lendingSettings->pricing_enabled && $externalIssue->is_rental,
            404
        );
        abort_unless(
            $externalIssue->handed_over_at !== null && $externalIssue->overdue_unreturned,
            409,
            __('A late fee is only possible for an overdue rental.')
        );

        $validated = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'max:999999']]);

        $issue = $this->externalIssueService->addLateFee($externalIssue, (float) $validated['amount']);
        $issue->loadMissing('articles');

        return response()->json([
            'pricing' => $issue->pricing,
            'payment_open' => $issue->payment_open,
        ]);
    }

    /**
     * Verleihübersicht: jede Position, die noch nicht zurück ist, mit Empfänger, Rückgabetermin und Preis.
     */
    public function lentOverview(InventoryLendingSettings $lendingSettings): JsonResponse
    {
        $this->authorize('viewRentals', ExternalIssue::class);
        abort_unless($lendingSettings->rental_desk_enabled, 404);

        $issues = ExternalIssue::query()
            ->notReturned()
            // reservierte Ausleihen sind noch im Haus: verliehen ist erst, was übergeben wurde
            ->where(fn ($query) => $query->where('is_rental', false)->orWhereNotNull('handed_over_at'))
            ->when($this->onlyRentalsAllowed(), fn ($query) => $query->where('is_rental', true))
            ->with(['charges', 'articles' => fn ($query) => $query->withTrashed()->select([
                'inventory_articles.id',
                'inventory_articles.name',
                'inventory_articles.inventory_number',
            ])])
            ->orderBy('return_date')
            ->orderBy('id')
            ->get();

        $rows = [];
        $total = 0.0;
        foreach ($issues as $issue) {
            // der Preis wird je Ausgabe einmal gerechnet und für Positionen und Summe genutzt
            $pricing = $lendingSettings->pricing_enabled ? $issue->pricing : null;
            $positions = collect($pricing['positions'] ?? [])->keyBy('article_id');
            $total += (float) ($pricing['total'] ?? 0);

            foreach ($issue->articles as $article) {
                $rows[] = [
                    'issue_id' => $issue->id,
                    'issue_name' => $issue->name,
                    'article_id' => $article->id,
                    'article_name' => $article->name,
                    'inventory_number' => $article->inventory_number,
                    'quantity' => (int) $article->getRelationValue('pivot')->quantity,
                    'external_name' => $issue->external_name,
                    'external_email' => $issue->external_email,
                    'external_phone' => $issue->external_phone,
                    'issue_date' => $issue->issue_date?->toDateString(),
                    'return_date' => $issue->return_date?->toDateString(),
                    'overdue' => $issue->overdue_unreturned,
                    'price' => $positions->get($article->id)['total'] ?? null,
                ];
            }
        }

        return response()->json([
            'rows' => $rows,
            'issue_count' => $issues->count(),
            'pricing_enabled' => $lendingSettings->pricing_enabled,
            // Summe der Ausgaben (mit Ausgabe-Rabatt), nicht der Positionen
            'total' => $lendingSettings->pricing_enabled ? round($total, 2) : null,
        ]);
    }

    public function print(ExternalIssue $externalIssue)
    {
        $this->authorize('view', $externalIssue);

        $externalIssue->load([
            'articles.category',
            'articles.subCategory',
            'specialItems.category',
            'specialItems.subCategory',
            'files',
            'issuedBy',
            'receivedBy',
        ]);

        $createdAt = now()->format('d.m.Y');
        $createdBy = $this->auth->user()->full_name;

        $pdf = SnappyPdf::loadView('pdf.external_issue', [
            'issue' => $externalIssue,
            'createdAt' => $createdAt,
            'createdBy' => $createdBy,
            'signatureImage' => $this->signatureImage($externalIssue),
        ]);

        $pdfContent = $pdf->output();
        $fileName = ($externalIssue->is_rental ? 'Leihschein_Nr._' : 'ext._Materialausgabe_Nr._') . $externalIssue->id . '_' . now()->format('Y-m-d') . '.pdf';

        // Vorschau-Modus (Abnahme MAT-03 Ref. 1.14): PDF nur anzeigen, NICHT speichern
        // und NICHT als Datei an die Ausgabe hängen — das passiert erst beim finalen Erstellen
        if (!request()->boolean('preview')) {
            $storagePath = 'external_material_issues/'
                . StoredFileName::forGenerated('pdf', (string) $externalIssue->id);

            Storage::disk('local')->put($storagePath, $pdfContent);

            ExternalIssueFile::create([
                'external_issue_id' => $externalIssue->id,
                'file_path' => $storagePath,
                'original_name' => $fileName,
            ]);
        }

        return response($pdfContent, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_INLINE,
                $fileName,
                'materialausgabe.pdf'
            ),
        ]);
    }

    /**
     * Nur mit MaterialIssuePolicy::view und nur für Dateien dieser Ausgabe (?inline=1 für Bilder/PDF).
     */
    public function fileDownload(
        Request $request,
        ExternalIssue $externalIssue,
        ExternalIssueFile $externalIssueFile
    ): StreamedResponse {
        $this->authorize('view', $externalIssue);
        abort_unless((int) $externalIssueFile->external_issue_id === (int) $externalIssue->id, 404);

        return PrivateFileResponse::make(
            (string) $externalIssueFile->file_path,
            $externalIssueFile->original_name,
            $request->boolean('inline')
        );
    }

    public function fileDelete(ExternalIssueFile $externalIssueFile): \Illuminate\Http\JsonResponse
    {
        $this->externalIssueService
            ->deleteFile($externalIssueFile);

        return response()->json(['message' => 'File deleted successfully'], 200);
    }

    /**
     * Abfrage-Parameter nur als Text: Felder (?q[]=x) führten sonst zu einem Fehler statt zu "kein Filter".
     */
    private function stringParameter(string $key): ?string
    {
        $value = request()->input($key);

        return is_string($value) ? $value : null;
    }
}
