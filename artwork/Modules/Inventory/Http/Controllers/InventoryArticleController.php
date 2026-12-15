<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Rules\InventoryPropertyFileValue;
use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\InternalIssue\Models\InternalIssue;
use Artwork\Modules\Inventory\Http\Requests\StoreInventoryArticleRequest;
use Artwork\Modules\Inventory\Http\Requests\UpdateInventoryArticleRequest;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\Inventory\Services\InventoryIdentifierService;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryArticleStatus;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryPropertyValue;
use Artwork\Modules\Inventory\Services\InventoryArticleService;
use Artwork\Modules\Inventory\Services\InventoryCategorySchemaService;
use Artwork\Modules\Inventory\Services\InventoryPlanningService;
use Artwork\Modules\Inventory\Services\InventoryUserFilterService;
use Artwork\Modules\Inventory\Services\InventoryUserFilterShareService;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Services\ProjectTabService;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Services\UserService;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Illuminate\Auth\AuthManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryArticleController extends Controller
{
    /** Obergrenze für ID-Listen in Sammelaufrufen; großzügig über der Auswahl in der Oberfläche. */
    private const MAX_BATCH_IDS = 2000;

    public function __construct(
        private readonly InventoryArticleService $inventoryArticleService,
        private readonly AuthManager $authManager,
        protected InventoryPlanningService $inventoryPlanningService,
        private readonly InventoryUserFilterService $inventoryUserFilterService,
        private readonly InventoryUserFilterShareService $inventoryUserFilterShareService,
        private readonly ProjectTabService $projectTabService,
    ) {
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {

        /** @var User $user */
        $user = $this->authManager->user();
        $this->inventoryUserFilterShareService->getFilterDataForUser($user);
        $data = $this->inventoryPlanningService->getAvailabilityData($user);

        if (request()?->has(['article_id', 'date'])) {
            $data['detailsForModal'] = $this->inventoryPlanningService->getDetailsForModal(
                request('article_id'),
                request('date')
            );
        }

        $data['projectMaterialIssueTabId'] = $this->projectTabService
            ->getFirstProjectTabWithTypeIdOrFirstProjectTabId(
                ProjectTabComponentEnum::PROJECT_MATERIAL_ISSUE_COMPONENT
            );

        return Inertia::render('Inventory/InventoryArticlePlanning', $data);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): void
    {
        //
    }

    public function indexTrash(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $perPage = (int) $request->input('entitiesPerPage', 25);

        $trashedArticles = InventoryArticle::onlyTrashed()
            ->with([
                'properties',
                'category',
                'subCategory',
                'images' => fn ($query) => $query->withTrashed(),
                'detailedArticleQuantities' => fn ($query) => $query->withTrashed()->with('properties'),
            ])
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%' . $search . '%'))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();
        $trashInfo = app(\Artwork\Modules\Trash\Services\TrashInfoService::class)->forModels($trashedArticles->getCollection());
        $trashedArticles->through(static fn ($model) => $model->setAttribute('trash', $trashInfo[$model->id] ?? null));

        return Inertia::render('Trash/InventoryArticles', [
            'trashedArticles' => $trashedArticles
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(
        StoreInventoryArticleRequest $request,
        InventoryLendingSettings $lendingSettings,
        InventoryIdentifierService $identifierService
    ): void {
        $article = $this->inventoryArticleService->store($request);

        // Einstellung "neue Artikel bekommen automatisch einen Code": für den Artikel bzw. jedes Einzelstück
        $types = $lendingSettings->enabledIdentifierTypes();
        if ($lendingSettings->identifier_auto_generate && $types !== []) {
            rescue(fn () => $identifierService->ensureForArticles(
                InventoryArticle::query()->whereKey($article->id)->get(),
                $types[0],
                $lendingSettings->defaultContentMode(),
                $request->user()
            ));
        }
    }
    /**
     * Display the specified resource.
     */
    public function show(InventoryArticle $inventoryArticle): void
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(InventoryArticle $inventoryArticle): void
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateInventoryArticleRequest $request, InventoryArticle $inventoryArticle): void
    {
        $this->authorizeTagAccess($inventoryArticle);
        $this->inventoryArticleService->update($inventoryArticle, $request);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(InventoryArticle $inventoryArticle): void
    {
        $this->authorizeTagAccess($inventoryArticle);
        $this->inventoryArticleService->delete($inventoryArticle);
    }

    /**
     * Verschiebt mehrere Artikel in den Papierkorb. Ist einer davon über eingeschränkte Tags
     * geschützt oder unbekannt, wird keiner gelöscht.
     */
    public function bulkDestroy(Request $request): JsonResponse
    {
        $articles = $this->selectedArticles($request);
        // alles oder nichts: scheitert ein Artikel, bleibt keiner gelöscht
        DB::transaction(
            fn () => $articles->each(fn (InventoryArticle $article) => $this->inventoryArticleService->delete($article))
        );

        return response()->json(['deleted' => $articles->count()]);
    }

    /**
     * Sammeländerung für mehrere Artikel: Kategorie/Unterkategorie setzen oder Tags hinzufügen bzw.
     * entfernen. Alles oder nichts: scheitert die Prüfung für einen Artikel, bleibt alles unverändert.
     */
    /**
     * Prüft eine ID-Liste mit einer einzigen Abfrage auf Dubletten und Existenz. Ersetzt die Regeln
     * `distinct` und `exists` je Element, die bei langen Listen quadratisch bzw. mit einer Abfrage je ID
     * rechnen.
     *
     * @param array<int, mixed> $ids
     * @throws \Illuminate\Validation\ValidationException
     */
    private function ensureDistinctExistingIds(array $ids, string $table, string $attribute): void
    {
        if ($ids === []) {
            return;
        }

        $uniqueIds = array_values(array_unique(array_map('intval', $ids)));

        if (count($uniqueIds) !== count($ids)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $attribute => [__('validation.distinct', ['attribute' => $attribute])],
            ]);
        }

        $existingCount = DB::table($table)->whereIn('id', $uniqueIds)->count();

        if ($existingCount !== count($uniqueIds)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $attribute => [__('validation.exists', ['attribute' => $attribute])],
            ]);
        }
    }

    public function bulkUpdate(Request $request): JsonResponse
    {
        $articles = $this->selectedArticles($request);

        $validated = $request->validate([
            'action' => ['required', 'in:category,add_tags,remove_tags,show_in_shop,hide_in_shop'],
            'inventory_category_id' => ['required_if:action,category', 'integer', 'exists:inventory_categories,id'],
            'inventory_sub_category_id' => ['nullable', 'integer', 'exists:inventory_sub_categories,id'],
            'tag_ids' => [
                'required_if:action,add_tags,remove_tags',
                'array',
                'min:1',
                'max:' . self::MAX_BATCH_IDS,
            ],
            'tag_ids.*' => ['integer'],
        ]);
        $this->ensureDistinctExistingIds($validated['tag_ids'] ?? [], 'inventory_tags', 'tag_ids');

        if (in_array($validated['action'], ['show_in_shop', 'hide_in_shop'], true)) {
            InventoryArticle::query()
                ->whereIn('id', $articles->modelKeys())
                ->update(['show_in_shop' => $validated['action'] === 'show_in_shop']);

            return response()->json(['updated' => $articles->count()]);
        }

        if ($validated['action'] === 'category') {
            $subCategoryId = $validated['inventory_sub_category_id'] ?? null;
            if (
                $subCategoryId !== null
                && !InventorySubCategory::query()
                    ->whereKey($subCategoryId)
                    ->where('inventory_category_id', $validated['inventory_category_id'])
                    ->exists()
            ) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'inventory_sub_category_id' => [__('The subcategory does not belong to the selected category.')],
                ]);
            }

            DB::transaction(static function () use ($articles, $validated, $subCategoryId): void {
                $articles->each(static fn (InventoryArticle $article) => $article->update([
                    'inventory_category_id' => $validated['inventory_category_id'],
                    'inventory_sub_category_id' => $subCategoryId,
                ]));
            });

            return response()->json(['updated' => $articles->count()]);
        }

        /** @var User $user */
        $user = $this->authManager->user();
        $tags = \Artwork\Modules\Inventory\Models\InventoryTag::query()
            ->with(['allowedUsers:id', 'allowedDepartments:id'])
            ->whereIn('id', $validated['tag_ids'])
            ->get();
        if (!$user->hasRole(\Artwork\Modules\Role\Enums\RoleEnum::ARTWORK_ADMIN->value)) {
            $tagPermissions = app(\Artwork\Modules\Inventory\Services\InventoryTagPermissionService::class);
            abort_unless(
                $tags->every(static fn ($tag): bool => $tagPermissions->userCanEditTag($user, $tag)),
                403,
                __('You are not allowed to use one or more selected tags.')
            );
        }

        $tagIds = $tags->pluck('id')->all();
        DB::transaction(static function () use ($articles, $validated, $tagIds): void {
            $articles->each(static function (InventoryArticle $article) use ($validated, $tagIds): void {
                if ($validated['action'] === 'add_tags') {
                    $article->tags()->syncWithoutDetaching($tagIds);
                } else {
                    $article->tags()->detach($tagIds);
                }
            });
        });

        return response()->json(['updated' => $articles->count()]);
    }

    /**
     * Auswahl einer Sammelaktion: alle Artikel müssen existieren und dürfen nicht über
     * eingeschränkte Tags gesperrt sein.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, InventoryArticle>
     */
    private function selectedArticles(Request $request): \Illuminate\Database\Eloquent\Collection
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $articles = InventoryArticle::query()
            ->with(['tags.allowedUsers:id', 'tags.allowedDepartments:id'])
            ->whereIn('id', $validated['ids'])
            ->get();
        abort_unless($articles->count() === count($validated['ids']), 404);
        $articles->each(fn (InventoryArticle $article) => $this->authorizeTagAccess($article));

        return $articles;
    }

    /**
     * Anzahl künftiger (noch nicht beendeter) interner und externer Ausgaben mit diesem Artikel –
     * der Löschdialog warnt damit, dass die Reservierungen am Papierkorb-Artikel hängen bleiben.
     */
    public function futureIssues(InventoryArticle $inventoryArticle): JsonResponse
    {
        $this->authorizeTagAccess($inventoryArticle);

        $today = now()->toDateString();
        $internal = $inventoryArticle->internalIssues()->where('end_date', '>=', $today)->count();
        $external = $inventoryArticle->externalIssues()->reservedOnOrAfter($today)->count();

        return response()->json(['count' => $internal + $external]);
    }

    public function forceDelete(int $inventoryArticle): void
    {
        /** @var InventoryArticle $article */
        $article = InventoryArticle::onlyTrashed()->findOrFail($inventoryArticle);
        $this->authorizeTagAccess($article);
        $this->inventoryArticleService->forceDelete($article);
    }

    public function forceDeleteAll(): void
    {
        /** @var \Artwork\Modules\User\Models\User $user */
        $user = $this->authManager->user();
        $isAdmin = $user->hasRole(\Artwork\Modules\Role\Enums\RoleEnum::ARTWORK_ADMIN->value);
        $tagPermissions = app(\Artwork\Modules\Inventory\Services\InventoryTagPermissionService::class);

        // Artikel mit gesperrten Tags bleiben im Papierkorb, statt endgültig gelöscht zu werden
        InventoryArticle::onlyTrashed()->each(function ($article) use ($isAdmin, $tagPermissions, $user): void {
            if ($isAdmin || $tagPermissions->userCanEditArticle($user, $article)) {
                $this->inventoryArticleService->forceDelete($article);
            }
        });
    }

    public function restore(int $inventoryArticle): void
    {
        /** @var InventoryArticle $article */
        $article = InventoryArticle::onlyTrashed()->findOrFail($inventoryArticle);
        $this->authorizeTagAccess($article);
        $this->inventoryArticleService->restore($article);
    }

    /**
     * Ein Artikel in Listenform, damit das Artikel-Detail auch ohne geladene Liste geöffnet werden kann
     * (Scan, Link aus einem Code).
     */
    public function detail(int $inventoryArticle): \Illuminate\Http\JsonResponse
    {
        $article = $this->inventoryArticleService->findForDetail($inventoryArticle);

        abort_if($article === null, 404);

        return response()->json($article);
    }

    public function availableStock(InventoryArticle $inventoryArticle, string $startDate, string $endDate)
    {
       // get all available stock for the given article
        // get article stock for the given date range in all issues and returns the available stock of the article
        $availableStock = $this->inventoryArticleService->getAvailableStock($inventoryArticle, $startDate, $endDate);
        return response()->json([
            'availableStock' => $availableStock
        ]);
    }

    public function availableStockBatch(Request $request)
    {
        $validated = $request->validate([
            'article_ids'   => ['required', 'array', 'min:1', 'max:' . self::MAX_BATCH_IDS],
            'article_ids.*' => ['integer'],
            'start_date'    => ['required', 'date'],
            'end_date'      => ['required', 'date', 'after_or_equal:start_date'],
            // Uhrzeiten sind optional – nur wenn mitgegeben, wird stundengenau gerechnet
            'start_time'    => ['nullable', 'date_format:H:i'],
            'end_time'      => ['nullable', 'date_format:H:i'],
            'type'          => ['nullable', 'in:intern,extern'],
            'issue_id'      => ['nullable', 'integer', 'min:1'],
        ]);

        $this->ensureDistinctExistingIds($validated['article_ids'], 'inventory_articles', 'article_ids');

        $articleIds = array_map('intval', $validated['article_ids']);
        $startDate  = $validated['start_date'];
        $endDate    = $validated['end_date'];
        $startTime  = $validated['start_time'] ?? null;
        $endTime    = $validated['end_time'] ?? null;
        $type       = $validated['type'] ?? null;
        $issueId    = $validated['issue_id'] ?? null;

        // Wenn Zeiten mitgeliefert → stundengenau, sonst ganztägig
        $hasTime = filled($startTime) && filled($endTime);

        $startAt = $hasTime
            ? \Carbon\Carbon::parse("{$startDate} {$startTime}:00")
            : \Carbon\Carbon::parse($startDate)->startOfDay();

        $endAt = $hasTime
            // Ende exklusiv: „bis 14:00“ überschneidet sich nicht mit einer Ausgabe ab 14:00 (vorher
            // :59 + 1 s im Modell → 14:01 und eine falsche „überbucht“-Anzeige)
            ? \Carbon\Carbon::parse("{$endDate} {$endTime}:00")
            : \Carbon\Carbon::parse($endDate)->endOfDay();

        // Hilfs-Raws: TIMESTAMP(date, time) – fällt auf 00:00:00 bzw. 23:59:59 zurück, wenn time NULL ist
        $tsInternalStart = DB::raw("TIMESTAMP(start_date, COALESCE(start_time,'00:00:00'))");
        $tsInternalEnd   = DB::raw("TIMESTAMP(COALESCE(end_date,start_date), COALESCE(end_time,'23:59:59'))");

        // External issues have dates only (no separate time columns). Use full-day bounds for overlap checks.
        $tsExternalStart = DB::raw("TIMESTAMP(issue_date, '00:00:00')");

        $articles = InventoryArticle::whereIn('id', $articleIds)
            ->with([
                'statusValues',
                'detailedArticleQuantities.status',
                // Interne Verplanungen: Zeitüberlappung (start <= endAt) && (end >= startAt)
                'internalIssues' => function ($q) use ($tsInternalStart, $tsInternalEnd, $startAt, $endAt): void {
                    $q->where($tsInternalStart, '<=', $endAt)
                        ->where(function ($qq) use ($tsInternalEnd, $startAt): void {
                            $qq->where($tsInternalEnd, '>=', $startAt)
                                ->orWhereNull('end_date'); // Sicherheit wie bisher, falls offene Enden genutzt werden
                        });
                },
                // Externe Ausgaben (Verleih): gleiche Logik
                // inkl. überfälliger, nicht zurückgegebener Ausgaben (bleiben reserviert)
                'externalIssues' => function ($q) use ($tsExternalStart, $startAt, $endAt): void {
                    $q->where($tsExternalStart, '<=', $endAt)
                        ->reservedOnOrAfter($startAt->toDateString());
                },
            ])
            ->get()
            ->keyBy('id');

        $results = [];
        foreach ($articleIds as $id) {
            if (isset($articles[$id])) {
                // Passe ggf. die Signatur deiner Model-Methode an (siehe Kommentar unten)
                $results[$id] = $articles[$id]->getAvailableStock(
                    $startAt->toDateTimeString(),
                    // ganztägig: reines Datum → Fenster bis Tagesende einschließlich
                    $hasTime ? $endAt->toDateTimeString() : $endAt->toDateString(),
                    $issueId,
                    $type
                );
            }
        }

        return response()->json(['data' => $results]);
    }

    public function search(Request $request): \Illuminate\Http\JsonResponse
    {
        $search = $request->input('article_search');

        if (empty(trim($search))) {
            return response()->json([], 200); // Oder returniere eine sinnvolle Fehlermeldung
        }

        $articles = $this->inventoryArticleService->searchArticles((string) $search, 50)
            ->load([
                'category',
                'subCategory',
                'properties',
                'detailedArticleQuantities.status',
                'detailedArticleQuantities.properties',
                'images',
            ]);

        return response()->json($articles);
    }

    public function loadArticlesByFilter(Request $request)
    {
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');
        $search = $request->get('search');
        /** @var User $user */
        $user = $this->authManager->user();
        $articlesByFilter = $this->inventoryUserFilterService->getFilteredArticlesNew($user);

        // Verleih-Dialog: nur Artikel, die für den Verleih freigegeben sind (Artikel und Kategorie)
        if ($request->boolean('rental_only')) {
            $articlesByFilter->releasedForRental();
        }

        // Apply search filter if provided (search by name, category, or subcategory)
        if (!empty($search)) {
            $articlesByFilter = $articlesByFilter->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%' . $search . '%')
                    ->orWhereHas('category', function ($q) use ($search): void {
                        $q->where('name', 'like', '%' . $search . '%');
                    })
                    ->orWhereHas('subCategory', function ($q) use ($search): void {
                        $q->where('name', 'like', '%' . $search . '%');
                    });
            });
        }

        return response()->json([
            // detailedArticleQuantities.properties: die $appends room/manufacturer der Detail-Artikel
            // lasen properties sonst je Detail-Artikel nach (42 Queries bei 15 Artikeln)
            'articles' => $articlesByFilter->with([
                'category',
                'subCategory',
                'detailedArticleQuantities.status',
                'detailedArticleQuantities.properties',
                'images',
                'statusValues',
                'properties',
                'tags',
            ])->paginate(15)
        ]);
    }

    public function updateField(Request $request, InventoryArticle $inventoryArticle)
    {
        $this->authorizeTagAccess($inventoryArticle);
        $fieldRules = [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'quantity' => ['required', 'integer', 'min:0'],
            'inventory_category_id' => ['required', 'integer', 'exists:inventory_categories,id'],
            'inventory_sub_category_id' => ['nullable', 'integer', 'exists:inventory_sub_categories,id'],
        ];

        $field = $request->input('field');
        $value = $request->input('value');

        if (!is_string($field) || !array_key_exists($field, $fieldRules)) {
            return response()->json(['error' => __('Invalid field.')], 422);
        }

        $validator = Validator::make(['value' => $value], ['value' => $fieldRules[$field]]);
        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }

        // Bei Einzelinventar ist die Gesamtmenge IMMER die Summe der Einzelbestände
        // (Abnahme MAT-05 Ref. 1.24) — ein direkter quantity-Write würde die im
        // Store/Update erzwungene Ableitung umgehen.
        if ($field === 'quantity' && $inventoryArticle->is_detailed_quantity) {
            return response()->json(
                ['error' => __('Quantity is derived from the individual inventory items.')],
                422
            );
        }

        $data = [$field => $value];

        // Keep category and sub category consistent when either side changes.
        if ($field === 'inventory_sub_category_id' && $value !== null) {
            $belongsToCategory = InventorySubCategory::query()
                ->where('id', $value)
                ->where('inventory_category_id', $inventoryArticle->inventory_category_id)
                ->exists();
            if (!$belongsToCategory) {
                return response()->json(['error' => 'Sub category does not belong to the article category.'], 422);
            }
        }

        if ($field === 'inventory_category_id' && $inventoryArticle->inventory_sub_category_id !== null) {
            $stillMatches = InventorySubCategory::query()
                ->where('id', $inventoryArticle->inventory_sub_category_id)
                ->where('inventory_category_id', $value)
                ->exists();
            if (!$stillMatches) {
                $data['inventory_sub_category_id'] = null;
            }
        }

        if ($field === 'quantity' && !$this->syncReadyStatusWithQuantity($inventoryArticle, (int) $value)) {
            return response()->json(
                ['error' => __('The total quantity cannot be lower than the quantities in the other statuses.')],
                422
            );
        }

        $inventoryArticle->update($data);

        // Statusmengen nach dem Ausgleich mitliefern: das Bearbeiten-Modal zieht damit den
        // Standard-Status nach, sonst überschreibt „Speichern“ den Ausgleich mit den alten Werten
        if ($field === 'quantity') {
            return response()->json([
                'success' => true,
                'status_values' => $inventoryArticle->statusValues()->get()
                    ->map(fn (InventoryArticleStatus $status): array => [
                        'id' => $status->id,
                        'value' => (int) $status->getRelation('pivot')->getAttribute('value'),
                        // derselbe Standard-Status, über den der Server ausgleicht (genau einer)
                        'default' => $status->id === InventoryArticleStatus::defaultStatusId(),
                    ])
                    ->values(),
            ]);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Gesamtmenge = Summe der Statusmengen. Ändert sich die Gesamtmenge inline, wird die Differenz
     * im Standard-Status ausgeglichen (vorher liefen Gesamt- und Statussumme auseinander). Artikel
     * ohne gepflegte Statusmengen bleiben unberührt.
     */
    private function syncReadyStatusWithQuantity(InventoryArticle $article, int $newQuantity): bool
    {
        $statusValues = $article->statusValues()->get();
        $readyStatusId = InventoryArticleStatus::defaultStatusId();
        if ($statusValues->isEmpty() || $readyStatusId === null) {
            return true;
        }

        $otherStatusesTotal = (int) $statusValues
            ->reject(fn (InventoryArticleStatus $status): bool => $status->id === $readyStatusId)
            ->sum(fn (InventoryArticleStatus $status): int => (int) $status->pivot->value);
        $newReadyValue = $newQuantity - $otherStatusesTotal;
        if ($newReadyValue < 0) {
            return false;
        }

        $article->statusValues()->syncWithoutDetaching([$readyStatusId => ['value' => $newReadyValue]]);

        return true;
    }

    public function updateDetailedArticleField(
        Request $request,
        InventoryDetailedQuantityArticle $inventoryDetailedQuantityArticle
    ) {
        $fieldRules = [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'quantity' => ['required', 'integer', 'min:0'],
            // No DB foreign key on this column — the exists rule is the only guard
            // against silently storing a dead status id (breaks availability sums).
            'inventory_article_status_id' => ['nullable', 'integer', 'exists:inventory_article_statuses,id'],
        ];

        $this->authorizeDetailedArticleTagAccess($inventoryDetailedQuantityArticle);

        $field = $request->input('field');
        $value = $request->input('value');

        if (!is_string($field) || !array_key_exists($field, $fieldRules)) {
            return response()->json(['error' => __('Invalid field.')], 422);
        }

        $validator = Validator::make(['value' => $value], ['value' => $fieldRules[$field]]);
        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }

        $inventoryDetailedQuantityArticle->update([$field => $value]);

        // Gesamtmenge des Artikels folgt der Summe der Einzelbestände (Abnahme MAT-05
        // Ref. 1.24) — ohne Neuberechnung bliebe sie nach einem Inline-Save dauerhaft
        // veraltet, das Gesamtmengen-Feld im Modal ist bewusst nicht mehr editierbar.
        if ($field === 'quantity') {
            $article = InventoryArticle::query()->find($inventoryDetailedQuantityArticle->inventory_article_id);
            if ($article !== null && $article->is_detailed_quantity) {
                $article->update([
                    'quantity' => (int) $article->detailedArticleQuantities()->sum('quantity'),
                ]);
            }
        }

        return response()->json(['success' => true]);
    }

    public function updateDetailedArticlePropertyValue(
        Request $request,
        InventoryDetailedQuantityArticle $inventoryDetailedQuantityArticle
    ) {
        $this->authorizeDetailedArticleTagAccess($inventoryDetailedQuantityArticle);

        $validated = $request->validate([
            'property_id' => ['required', 'integer', 'exists:inventory_article_properties,id'],
            'value' => ['nullable', 'max:255', new InventoryPropertyFileValue($request->integer('property_id'))],
        ]);

        $propertyId = $validated['property_id'];
        $value = $validated['value'] ?? null;

        // Ein Pflichtfeld lässt sich nicht leeren: dieselbe Regel wie beim Speichern des Formulars
        if (trim((string) $value) === '') {
            $article = InventoryArticle::withTrashed()->find($inventoryDetailedQuantityArticle->inventory_article_id);
            $required = app(InventoryCategorySchemaService::class)->requiredPropertyIds(
                $article?->inventory_category_id,
                $article?->inventory_sub_category_id,
                [$propertyId]
            );

            if ($required !== []) {
                throw ValidationException::withMessages([
                    'value' => [__('The required field “:name” is missing.', [
                        'name' => InventoryArticleProperties::query()->whereKey($propertyId)->value('name'),
                    ])],
                ]);
            }
        }

        InventoryPropertyValue::updateOrCreate(
            [
                'inventory_propertyable_type' => InventoryDetailedQuantityArticle::class,
                'inventory_propertyable_id' => $inventoryDetailedQuantityArticle->id,
                'inventory_article_property_id' => $propertyId,
            ],
            ['value' => $value ?? '']
        );

        return response()->json(['success' => true]);
    }

    /**
     * Liefert alle Nutzungsdaten für das UsageModal eines Artikels zeitraum
     */
    public function usageData(Request $request)
    {
        $validated = $request->validate([
            'article_id' => ['required', 'integer', 'exists:inventory_articles,id'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $articleId = (int) $validated['article_id'];
        $startDate = $validated['start_date'];
        $endDate = $validated['end_date'] ?? $startDate;

        // Cap the range: the planning service iterates day by day — an open
        // range like 0001-01-01..9999-12-31 would loop for millions of days.
        if (Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) > 366) {
            return response()->json(['error' => 'Date range must not exceed one year.'], 422);
        }
        // When editing an existing issue, exclude it from the availability math.
        $excludeIssueId = $request->integer('issue_id') ?: null;
        $excludeType = in_array($request->get('type'), ['intern', 'extern'], true) ? $request->get('type') : null;
        $details = $this->inventoryPlanningService->getDetailsForModalRange(
            $articleId,
            $startDate,
            $endDate,
            $excludeIssueId,
            $excludeType
        );
        return response()->json(['data' => $this->restrictIssueDetailsToViewableIssues($details)]);
    }

    /**
     * Die Nutzungsdaten speisen auch die Verfügbarkeitsanzeige der Ausgabe-Modale (Projekt-Tab), die
     * Personen ohne Inventardisposition öffnen. Mengen und Zeiträume bleiben für alle sichtbar, damit die
     * Verfügbarkeit stimmt; Inhalte einer Ausgabe (Ausleiher*in, Kontaktdaten, Projekt, Dateien, Notizen)
     * nur, wer sie laut MaterialIssuePolicy::view lesen darf.
     *
     * @param array<string, mixed> $details
     * @return array<string, mixed>
     */
    private function restrictIssueDetailsToViewableIssues(array $details): array
    {
        /** @var User $user */
        $user = $this->authManager->user();

        if ($user->can(\Artwork\Modules\Permission\Enums\PermissionEnum::INVENTORY_DISPOSITION->value)) {
            return $details;
        }

        $details['internal'] = collect($details['internal'] ?? [])
            ->map(fn (InternalIssue $issue): InternalIssue|array => $user->can('view', $issue)
                ? $issue
                : [
                    'id' => $issue->id,
                    'restricted' => true,
                    'name' => null,
                    'start_date' => $issue->start_date ? Carbon::parse($issue->start_date)->format('Y-m-d') : null,
                    'start_time' => $issue->start_time,
                    'end_date' => $issue->end_date ? Carbon::parse($issue->end_date)->format('Y-m-d') : null,
                    'end_time' => $issue->end_time,
                    'start_date_time' => $issue->start_date_time,
                    'end_date_time' => $issue->end_date_time,
                    'articles' => $this->restrictedIssueArticles($issue->articles),
                ])
            ->values()
            ->all();

        $details['external'] = collect($details['external'] ?? [])
            ->map(fn (ExternalIssue $issue): ExternalIssue|array => $user->can('view', $issue)
                ? $issue
                : [
                    'id' => $issue->id,
                    'restricted' => true,
                    'name' => null,
                    'issue_date' => $issue->issue_date?->format('Y-m-d'),
                    'return_date' => $issue->return_date?->format('Y-m-d'),
                    'issue_date_formatted' => $issue->issue_date_formatted,
                    'return_date_formatted' => $issue->return_date_formatted,
                    'articles' => $this->restrictedIssueArticles($issue->articles),
                ])
            ->values()
            ->all();

        return $details;
    }

    /**
     * @param \Illuminate\Support\Collection<int, InventoryArticle> $articles
     * @return array<int, array{id: int, name: string|null, pivot: array{quantity: int}}>
     */
    private function restrictedIssueArticles(\Illuminate\Support\Collection $articles): array
    {
        return $articles
            ->map(static fn (InventoryArticle $article): array => [
                'id' => $article->id,
                'name' => $article->name,
                'pivot' => ['quantity' => (int) ($article->pivot->quantity ?? 0)],
            ])
            ->values()
            ->all();
    }

    /**
     * JSON variant of `getDetailsForModal` (single date).
     *
     * B8: Used by the planning side-panel so cell/bar clicks no longer trigger
     * a full Inertia partial-reload. Returns the same payload shape as the
     * `detailsForModal` prop served by `index()`.
     */
    public function planningCellDetails(Request $request)
    {
        $validated = $request->validate([
            'article_id' => ['required', 'integer', 'exists:inventory_articles,id'],
            'date'       => ['required', 'date'],
        ]);

        return response()->json([
            'data' => $this->inventoryPlanningService->getDetailsForModal(
                (int) $validated['article_id'],
                $validated['date']
            ),
        ]);
    }

    /**
     * Tag-Freigaben ("eingeschränkte Tags") wurden bisher nur im ArticleDetailModal geprüft;
     * hier serverseitig nachgezogen. Admins passieren via Gate::before-Äquivalent (Rolle).
     */
    private function authorizeDetailedArticleTagAccess(InventoryDetailedQuantityArticle $detailedArticle): void
    {
        $article = InventoryArticle::query()->find($detailedArticle->inventory_article_id);

        if ($article !== null) {
            $this->authorizeTagAccess($article);
        }
    }

    private function authorizeTagAccess(InventoryArticle $inventoryArticle): void
    {
        /** @var \Artwork\Modules\User\Models\User $user */
        $user = $this->authManager->user();

        if ($user->hasRole(\Artwork\Modules\Role\Enums\RoleEnum::ARTWORK_ADMIN->value)) {
            return;
        }

        abort_unless(
            app(\Artwork\Modules\Inventory\Services\InventoryTagPermissionService::class)
                ->userCanEditArticle($user, $inventoryArticle),
            403,
            'Dieser Artikel ist über eingeschränkte Tags geschützt.'
        );
    }
}
