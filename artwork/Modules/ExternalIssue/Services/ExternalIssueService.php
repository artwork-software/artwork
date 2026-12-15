<?php

namespace Artwork\Modules\ExternalIssue\Services;

use Artwork\Core\FileHandling\StoredFilePath;
use Artwork\Core\FileHandling\Naming\StoredFileName;
use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\ExternalIssue\Models\ExternalIssueFile;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleStatus;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Notifications\RentalReturnReminderNotification;
use Artwork\Modules\Inventory\Services\InventoryArticleService;
use Artwork\Modules\Inventory\Services\InventoryPriceCalculator;
use Artwork\Modules\Inventory\Services\InventoryShopCatalogService;
use Artwork\Modules\Inventory\Services\InventoryShopRequestService;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\Notification\Enums\NotificationEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\AuthManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

class ExternalIssueService
{

    public function __construct(
        protected readonly InventoryArticleService $articleService,
        protected readonly AuthManager $auth,
        private readonly InventoryLendingSettings $lendingSettings,
        private readonly InventoryPriceCalculator $priceCalculator,
        private readonly InventoryShopRequestService $shopRequestService,
        private readonly RentalCustomerService $rentalCustomerService,
        private readonly InventoryShopCatalogService $shopCatalogService,
    ) {
    }

    public function store(array $data, array $files = []): ExternalIssue
    {
        $data['material_value'] = $data['material_value'] ?? 0;
        $this->assertReleasedForRental($data);

        // ein Verleih, der heute oder früher beginnt, wird an der Kasse direkt übergeben; ein späterer ist reserviert
        if ($this->countsAsRental($data) && !empty($data['issue_date'])) {
            $data['handed_over_at'] = Carbon::parse($data['issue_date'])->startOfDay()->lte(Carbon::today())
                ? now()
                : null;
        }

        $this->assertPiecesAreFree(
            $data['articles'] ?? [],
            $data['issue_date'] ?? null,
            $data['return_date'] ?? null
        );

        $issue = DB::transaction(function () use ($data, $files): ExternalIssue {
            $issue = ExternalIssue::create($this->withIssuePricing($data));

            if (!empty($files)) {
                $this->handleFiles($issue, $files);
            }

            if (!empty($data['articles'])) {
                $this->syncArticles($issue, $data['articles']);
            }

            if (isset($data['special_items'])) {
                $issue->specialItems()->delete();
                foreach ($data['special_items'] as $item) {
                    $issue->specialItems()->create($item);
                }
            }

            $this->syncCharges($issue, $data);

            $this->convertShopRequest(
                $data['shop_request_id'] ?? null,
                $issue,
                (bool) ($data['notify_shop_requester'] ?? false)
            );

            return $issue;
        });

        $issue->load('articles');

        $this->logActivity($issue, 'created', 'External issue created', [
            'translation_key' => 'External issue created',
            'issue_type' => 'external',
            'issue_name' => $issue->name,
            'external_name' => $issue->external_name,
            'articles' => $issue->articles->map(fn($a) => [
                'id' => $a->id,
                'name' => $a->name,
                'quantity' => $a->pivot->quantity,
            ])->toArray(),
        ]);

        return $issue->fresh(['files', 'articles']);
    }

    /**
     * @param bool $keepRentalValues Positionen behalten Preis, Rabatt und Einzelstücke, die der Aufrufer nicht
     *     mitschickt (App: sie kennt die Angaben der Kasse nicht und würde sie sonst beim Speichern löschen)
     */
    public function update(
        ExternalIssue $issue,
        array $data,
        array $files = [],
        bool $keepRentalValues = false
    ): ExternalIssue {
        // Capture old state (cast to strings for reliable comparison)
        $trackedFields = [
            'name', 'external_name', 'external_address', 'external_email', 'external_phone',
            'issue_date', 'return_date', 'material_value', 'return_remarks', 'project_id',
        ];
        $oldAttributes = $this->normalizeAttributes($issue->only($trackedFields));
        $oldArticles = $issue->articles->map(fn($a) => [
            'id' => $a->id,
            'name' => $a->name,
            'quantity' => $a->pivot->quantity,
        ])->toArray();

        // Verändert sich das Rückgabedatum, muss die Rückgabe-Erinnerung neu
        // scharf gestellt werden (Command filtert auf whereNull) und eine offene
        // "noch nicht zurück"-Meldung zum alten Termin verfällt.
        if (array_key_exists('return_date', $data)) {
            $newReturnDate = $data['return_date'] !== null
                ? Carbon::parse($data['return_date'])->toDateString()
                : null;
            if ($newReturnDate !== $issue->return_date?->toDateString()) {
                $data['return_notification_sent_at'] = null;
                // auch die Erinnerungen an die ausleihende Person gelten für den neuen Termin wieder
                $data['customer_reminder_sent_at'] = null;
                $data['customer_overdue_notice_sent_at'] = null;
                if ($issue->return_status === ExternalIssue::RETURN_STATUS_NOT_RETURNED) {
                    $data['return_status'] = null;
                }
            }
        }

        if (array_key_exists('material_value', $data) && $data['material_value'] === null) {
            unset($data['material_value']);
        }
        $this->assertReleasedForRental($data, $issue);

        if (!$issue->isReturned()) {
            $this->assertPiecesAreFree(
                $data['articles'] ?? [],
                $data['issue_date'] ?? $issue->issue_date,
                $data['return_date'] ?? $issue->return_date,
                $issue->id
            );
        }

        DB::transaction(function () use ($issue, $data, $files, $keepRentalValues): void {
            $issue->update($this->withIssuePricing($data));

            if (!empty($files)) {
                $this->handleFiles($issue, $files);
            }

            // Clear cached articles relation before sync to avoid stale data
            $issue->unsetRelation('articles');

            // An explicitly sent empty array must clear the assignment,
            // otherwise the last article can never be removed.
            if (array_key_exists('articles', $data)) {
                $this->syncArticles($issue, $data['articles'] ?? [], $keepRentalValues);
            }

            $this->syncCharges($issue, $data);

            if (isset($data['special_items'])) {
                $issue->specialItems()->delete();
                $issue->update([
                    'special_items_done' => $data['special_items_done'] ?? false,
                ]);
                foreach ($data['special_items'] as $item) {
                    $issue->specialItems()->create($item);
                }
            }
        });

        $issue->load('articles');
        $newAttributes = $this->normalizeAttributes($issue->only($trackedFields));
        $newArticles = $issue->articles->map(fn($a) => [
            'id' => $a->id,
            'name' => $a->name,
            'quantity' => $a->pivot->quantity,
        ])->toArray();

        // Only include actually changed fields
        [$changedOld, $changedNew] = $this->diffAttributes($oldAttributes, $newAttributes);

        $this->logActivity($issue, 'updated', 'External issue updated', [
            'translation_key' => 'External issue updated',
            'issue_type' => 'external',
            'issue_name' => $issue->name,
            'external_name' => $issue->external_name,
            'old' => $changedOld,
            'attributes' => $changedNew,
            'old_articles' => $oldArticles,
            'new_articles' => $newArticles,
        ]);

        return $issue->fresh(['files', 'articles']);
    }

    /**
     * Zählen die Formulardaten als Verleih? Die Marke wirkt nur mit eingeschaltetem Verleih-Arbeitsplatz.
     *
     * @param array<string, mixed> $data
     */
    private function countsAsRental(array $data, ?ExternalIssue $issue = null): bool
    {
        if (!$this->lendingSettings->rental_desk_enabled) {
            return false;
        }

        return array_key_exists('is_rental', $data) ? (bool) $data['is_rental'] : (bool) $issue?->is_rental;
    }

    /**
     * Ein Verleih nimmt nur Artikel auf, die für den Verleih freigegeben sind. Positionen, die ein
     * bestehender Verleih schon hat, bleiben erlaubt: sonst ließe er sich nach einer geänderten Freigabe
     * nicht mehr bearbeiten.
     *
     * @param array<string, mixed> $data
     * @throws ValidationException
     */
    private function assertReleasedForRental(array $data, ?ExternalIssue $issue = null): void
    {
        if (!$this->countsAsRental($data, $issue) || empty($data['articles'])) {
            return;
        }

        $ids = collect($data['articles'])->pluck('id')->filter()->map(static fn ($id): int => (int) $id);
        if ($issue !== null) {
            $ids = $ids->diff($issue->articles()->pluck('inventory_articles.id'));
        }
        if ($ids->isEmpty()) {
            return;
        }

        $blocked = InventoryArticle::query()
            ->whereIn('inventory_articles.id', $ids->all())
            ->whereNotIn(
                'inventory_articles.id',
                InventoryArticle::query()->releasedForRental()->select('inventory_articles.id')
            )
            ->pluck('name');

        if ($blocked->isNotEmpty()) {
            throw ValidationException::withMessages([
                'articles' => __('Not released for rental: :names', ['names' => $blocked->implode(', ')]),
            ]);
        }
    }

    /**
     * Übergabe eines Verleihs an die ausleihende Person eintragen oder zurücknehmen.
     */
    public function setHandedOver(ExternalIssue $issue, bool $handedOver): ExternalIssue
    {
        $issue->update(['handed_over_at' => $handedOver ? ($issue->handed_over_at ?? now()) : null]);

        $this->logActivity(
            $issue,
            'updated',
            $handedOver ? 'Rental handed over' : 'Rental handover withdrawn',
            ['translation_key' => $handedOver ? 'Rental handed over' : 'Rental handover withdrawn']
        );

        return $issue;
    }

    /**
     * Reservierung absagen: der Verleih wird gelöscht, die Artikel sind wieder frei. Stammt er aus einer
     * Shop-Anfrage, gilt diese als abgelehnt, auf Wunsch mit Nachricht an die anfragende Person.
     */
    public function cancelReservation(ExternalIssue $issue, ?string $reason = null, bool $notifyRequester = false): void
    {
        DB::transaction(function () use ($issue, $reason, $notifyRequester): void {
            $shopRequest = InventoryShopRequest::query()->where('external_issue_id', $issue->id)->first();

            if ($shopRequest) {
                $user = $this->auth->user();
                $shopRequest->forceFill(['external_issue_id' => null])->save();
                $this->shopRequestService->decline(
                    $shopRequest,
                    $user instanceof User ? $user : null,
                    $reason,
                    $notifyRequester
                );
            }

            $this->delete($issue);
        });
    }

    /**
     * Ausleihende Person von Hand an die überfällige Rückgabe erinnern. Der Zeitpunkt wird festgehalten,
     * damit an der Kasse sichtbar ist, wann zuletzt erinnert wurde.
     */
    public function sendOverdueReminder(ExternalIssue $issue): ExternalIssue
    {
        $issue->forceFill(['customer_overdue_notice_sent_at' => now()])->saveQuietly();

        Notification::route('mail', $issue->external_email)
            ->notify(new RentalReturnReminderNotification($issue, true));

        $this->logActivity($issue, 'updated', 'Overdue reminder sent', ['translation_key' => 'Overdue reminder sent']);

        return $issue;
    }

    /**
     * Verspätungsgebühr als freie Position an einen überfälligen Verleih hängen.
     */
    public function addLateFee(ExternalIssue $issue, float $amount): ExternalIssue
    {
        $days = max(1, (int) $issue->return_date->startOfDay()->diffInDays(now()->startOfDay()));

        $issue->charges()->create([
            'name' => __('Late fee (:days days)', ['days' => $days]),
            'amount' => round($amount, 2),
        ]);
        $issue->unsetRelation('charges');

        $this->logActivity($issue, 'updated', 'Late fee added', [
            'translation_key' => 'Late fee added',
            'attributes' => ['amount' => round($amount, 2), 'days' => $days],
        ]);

        return $issue->load('charges');
    }

    public function markSpecialItemsDone(ExternalIssue $issue): ExternalIssue
    {
        $issue->update(['special_items_done' => true]);

        return $issue;
    }

    public function delete(ExternalIssue $issue): void
    {
        $issueName = $issue->name;
        $externalName = $issue->external_name;

        $this->logActivity($issue, 'deleted', 'External issue deleted', [
            'translation_key' => 'External issue deleted',
            'issue_type' => 'external',
            'issue_name' => $issueName,
            'external_name' => $externalName,
        ]);

        foreach ($issue->files as $file) {
            $this->deleteStoredFile($file->file_path);
            $file->delete();
        }

        foreach ($issue->articles as $article) {
            $issue->articles()->detach($article);
        }

        foreach ($issue->specialItems as $item) {
            $item->delete();
        }

        // Unterschrift der ausleihenden Person (personenbezogen) mit der Ausgabe löschen
        if ($issue->signature_path) {
            Storage::disk('local')->delete($issue->signature_path);
        }

        $issue->delete();
    }

    protected function handleFiles(ExternalIssue $issue, array $files): void
    {
        foreach ($files as $file) {
            $path = $file->storeAs(
                'external_material_issues',
                StoredFileName::forUpload($file),
                'local'
            );
            ExternalIssueFile::create([
                'external_issue_id' => $issue->id,
                'file_path' => $path,
                'original_name' => $file->getClientOriginalName(),
            ]);
        }
    }

    protected function syncArticles(ExternalIssue $issue, array $articles, bool $keepRentalValues = false): void
    {
        if ($keepRentalValues) {
            $articles = $this->withStoredRentalValues($issue, $articles);
        }

        $pieceIds = $this->validPieceIds($articles);
        // Artikel für den Preisvorschlag einmal laden statt je Position
        $priced = $this->lendingSettings->pricing_enabled
            ? InventoryArticle::withTrashed()
                ->with('properties')
                ->whereIn('id', array_column($articles, 'id'))
                ->get()
                ->keyBy('id')
            : collect();
        $syncData = collect($articles)->mapWithKeys(fn($a) => [
            $a['id'] => ['quantity' => $a['quantity']]
                + $this->positionPricing($a, $priced->get((int) $a['id']))
                + ['detailed_article_ids' => isset($pieceIds[(int) $a['id']])
                    ? json_encode($pieceIds[(int) $a['id']])
                    : null],
        ])->toArray();

        $issue->articles()->sync($syncData);

        foreach ($articles as $article) {
            $articleFounded = $issue->articles->firstWhere('id', $article['id']);
            // Soft-deleted articles pass the exists rule but are not in the
            // loaded relation — skip them instead of crashing.
            if ($articleFounded !== null) {
                $this->articleService->checkAndNotifyOverbooking($articleFounded);
            }
        }
    }

    /**
     * Freie Positionen ersetzen, wenn das Formular sie mitschickt (auch als leere Liste). Ohne das Feld
     * bleiben sie, wie sie sind.
     *
     * @param array<string, mixed> $data
     */
    private function syncCharges(ExternalIssue $issue, array $data): void
    {
        // ein Formular mit Dateien schickt leere Listen nicht mit: `charges_present` zeigt, dass es die
        // Positionen kennt und eine fehlende Liste "keine" bedeutet
        $known = array_key_exists('charges', $data) || !empty($data['charges_present']);

        if (!$this->lendingSettings->pricing_enabled || !$known) {
            return;
        }

        $issue->charges()->delete();

        foreach ((array) ($data['charges'] ?? []) as $charge) {
            $issue->charges()->create([
                'name' => trim((string) $charge['name']),
                'amount' => round((float) $charge['amount'], 2),
            ]);
        }

        $issue->unsetRelation('charges');
    }

    /**
     * Ergänzt Positionen um die gespeicherten Angaben der Kasse (Preis, Rabatt, Einzelstücke), soweit der
     * Aufrufer sie nicht selbst mitschickt.
     *
     * @param array<int, array<string, mixed>> $articles
     * @return array<int, array<string, mixed>>
     */
    private function withStoredRentalValues(ExternalIssue $issue, array $articles): array
    {
        $stored = DB::table('issuable_inventory_article')
            ->where('issuable_type', $issue->getMorphClass())
            ->where('issuable_id', $issue->id)
            ->get()
            ->keyBy('inventory_article_id');

        return array_map(static function (array $article) use ($stored): array {
            $row = $stored->get((int) $article['id']);

            if ($row === null) {
                return $article;
            }

            return $article + [
                'unit_price' => $row->unit_price,
                'discount' => $row->discount_value !== null ? [
                    'name' => $row->discount_name,
                    'type' => $row->discount_type,
                    'value' => $row->discount_value,
                ] : null,
                'detailed_article_ids' => ExternalIssue::pieceIds($row->detailed_article_ids),
            ];
        }, $articles);
    }

    /**
     * Ein Einzelstück kann im selben Zeitraum nur in einer Ausleihe stecken. Geprüft wird gegen alle
     * anderen Ausgaben, die noch nicht zurück sind; überfällige gelten bis heute als belegt.
     *
     * @param array<int, array<string, mixed>> $articles
     * @throws ValidationException
     */
    private function assertPiecesAreFree(
        array $articles,
        mixed $issueDate,
        mixed $returnDate,
        ?int $exceptIssueId = null
    ): void {
        $pieces = array_merge([], ...array_values($this->validPieceIds($articles)));

        if ($pieces === [] || $issueDate === null || $returnDate === null) {
            return;
        }

        $start = Carbon::parse($issueDate)->toDateString();
        $end = Carbon::parse($returnDate)->toDateString();
        $today = Carbon::today()->toDateString();

        $rows = DB::table('issuable_inventory_article')
            ->where('issuable_type', (new ExternalIssue())->getMorphClass())
            ->whereIn('inventory_article_id', array_map('intval', array_column($articles, 'id')))
            ->whereNotNull('detailed_article_ids')
            ->when(
                $exceptIssueId !== null,
                static fn ($query) => $query->where('issuable_id', '!=', $exceptIssueId)
            )
            ->get(['issuable_id', 'detailed_article_ids']);

        if ($rows->isEmpty()) {
            return;
        }

        $others = ExternalIssue::query()
            ->whereIn('id', $rows->pluck('issuable_id')->unique())
            ->whereDate('issue_date', '<=', $end)
            ->get()
            // was noch nicht zurück ist, bleibt mindestens bis heute belegt
            ->filter(static fn (ExternalIssue $other): bool => !$other->isReturned()
                && max($other->return_date?->toDateString() ?? $today, $today) >= $start)
            ->keyBy('id');

        foreach ($rows as $row) {
            $other = $others->get($row->issuable_id);

            $taken = ExternalIssue::pieceIds($row->detailed_article_ids);

            if ($other !== null && array_intersect($pieces, $taken) !== []) {
                throw ValidationException::withMessages([
                    'articles' => __(
                        'A scanned piece is already part of another issue in this period: :name (no. :number).',
                        ['name' => $other->name, 'number' => $other->id]
                    ),
                ]);
            }
        }
    }

    /**
     * Einzelstücke je Position: nur Stücke, die wirklich zum Artikel der Position gehören.
     *
     * @param array<int, array<string, mixed>> $articles
     * @return array<int, array<int, int>> Artikel-ID => IDs der Stücke
     */
    private function validPieceIds(array $articles): array
    {
        $requested = [];
        foreach ($articles as $article) {
            $ids = ExternalIssue::pieceIds($article['detailed_article_ids'] ?? null);
            if ($ids !== []) {
                $requested[(int) $article['id']] = $ids;
            }
        }

        if ($requested === []) {
            return [];
        }

        $owners = InventoryDetailedQuantityArticle::query()
            ->whereIn('id', array_merge(...array_values($requested)))
            ->pluck('inventory_article_id', 'id');

        $valid = [];
        foreach ($requested as $articleId => $ids) {
            $own = array_values(array_filter($ids, static fn (int $id): bool => (int) $owners->get($id) === $articleId));
            if ($own !== []) {
                $valid[$articleId] = $own;
            }
        }

        return $valid;
    }

    /**
     * Entsteht die Ausgabe aus einer offenen Shop-Anfrage, gilt diese damit als erledigt.
     */
    private function convertShopRequest(mixed $shopRequestId, ExternalIssue $issue, bool $notifyRequester): void
    {
        if (!$shopRequestId) {
            return;
        }

        // Shop-Anfragen bearbeitet nur, wer sie auch sehen darf (Recht "Verleih" oder Materialdisposition): sonst
        // könnte jede Person mit Schreibrecht in einem Projekt fremde Anfragen erledigen und Zusagen verschicken
        if (!Gate::allows('work-rental-desk')) {
            return;
        }

        $shopRequest = InventoryShopRequest::query()->open()->find((int) $shopRequestId);

        if ($shopRequest) {
            $user = $this->auth->user();
            // eine Ausleihe aus dem Shop gehört an die Kasse des Verleihs
            if ($this->lendingSettings->rental_desk_enabled && !$issue->is_rental) {
                $issue->update(['is_rental' => true]);
            }

            $this->shopRequestService->markConverted(
                $shopRequest,
                $issue,
                $user instanceof User ? $user : null,
                $notifyRequester
            );
        }
    }

    /**
     * Preisfelder einer Position. Der Preisvorschlag kommt immer vom Server (aktueller Preis des
     * Artikels), damit die Abweichungswarnung nicht vom Formular abhängt.
     *
     * @param array<string, mixed> $position
     * @param InventoryArticle|null $article der Artikel der Position mit geladenen Eigenschaften
     * @return array<string, mixed>
     */
    private function positionPricing(array $position, ?InventoryArticle $article): array
    {
        if (!$this->lendingSettings->pricing_enabled) {
            return [];
        }

        $unitPrice = $position['unit_price'] ?? null;
        $suggested = $article ? $this->priceCalculator->forArticle($article) : null;

        return [
            'unit_price' => $unitPrice === null || $unitPrice === '' ? null : round((float) $unitPrice, 2),
            'suggested_unit_price' => $suggested && $suggested['has_price'] ? $suggested['effective'] : null,
        ] + $this->discountColumns($position['discount'] ?? null);
    }

    /**
     * @param array<string, mixed>|null $discount
     * @return array{discount_name: string|null, discount_type: string|null, discount_value: float|null}
     */
    private function discountColumns(?array $discount): array
    {
        $value = $discount['value'] ?? null;

        if ($value === null || $value === '' || (float) $value <= 0) {
            return ['discount_name' => null, 'discount_type' => null, 'discount_value' => null];
        }

        $type = ($discount['type'] ?? 'percent') === 'amount' ? 'amount' : 'percent';

        return [
            'discount_name' => isset($discount['name']) ? (string) $discount['name'] : null,
            'discount_type' => $type,
            'discount_value' => round($type === 'percent' ? min(100.0, (float) $value) : (float) $value, 2),
        ];
    }

    /**
     * Preisart und Rabatt der ganzen Ausgabe als Spaltenwerte.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function withIssuePricing(array $data): array
    {
        // Kund*in aus dem CRM (gewählt oder neu als Funduskund*in angelegt)
        $data = $this->rentalCustomerService->withContact($data);

        // Verleih-Marke nur mit eingeschaltetem Verleih-Arbeitsplatz: sonst bleibt alles, wie es war
        if (!$this->lendingSettings->rental_desk_enabled) {
            unset($data['is_rental']);
        }

        if (!$this->lendingSettings->pricing_enabled) {
            unset($data['price_mode'], $data['discount']);

            return $data;
        }

        if (array_key_exists('discount', $data)) {
            $data = array_merge($data, $this->discountColumns($data['discount']));
            unset($data['discount']);
        }

        return $data;
    }

    public function deleteFile(ExternalIssueFile $file): void
    {
        $this->deleteStoredFile($file->file_path);
        $file->delete();
    }

    /**
     * "public" nur für Altbestand vor dem Move-Command.
     */
    private function deleteStoredFile(?string $path): void
    {
        $path = StoredFilePath::normalise($path);

        if ($path === null) {
            return;
        }

        foreach (['local', 'public'] as $disk) {
            Storage::disk($disk)->delete($path);
        }
    }

    /**
     * Rückgabe bestätigen (aus Benachrichtigung oder Übersicht) — setzt Status,
     * Empfänger und protokolliert die Bestätigung inkl. Freitext-Beschreibung.
     */
    /**
     * Zustand der zurückgegebenen Stücke festhalten. Ein Einzelstück bekommt den Status direkt; bei Artikeln
     * ohne Einzelstücke wandert die ausgegebene Menge vom Status "einsatzbereit" in den gewählten Status.
     * Wer nicht einsatzbereit ist, zählt damit nicht mehr als verfügbar (auch im Shop).
     *
     * @param array<int, array{article_id: int|string, detailed_article_id?: int|string|null, status_id: int|string}> $conditions
     */
    public function applyReturnConditions(ExternalIssue $issue, array $conditions): void
    {
        if ($conditions === []) {
            return;
        }

        $issue->loadMissing('articles');
        $recordedPieces = $issue->article_pieces;
        $defaultStatusId = InventoryArticleStatus::defaultStatusId();
        $done = [];

        DB::transaction(function () use ($issue, $conditions, $recordedPieces, $defaultStatusId, &$done): void {
            foreach ($conditions as $condition) {
                $article = $issue->articles->firstWhere('id', (int) $condition['article_id']);
                $statusId = (int) $condition['status_id'];
                $pieceId = (int) ($condition['detailed_article_id'] ?? 0);
                $key = $pieceId > 0 ? 'piece-' . $pieceId : 'article-' . (int) $condition['article_id'];

                // jede Position und jedes Stück höchstens einmal je Rückgabe
                if ($article === null || isset($done[$key])) {
                    continue;
                }
                $done[$key] = true;

                if ($pieceId > 0) {
                    // nur Stücke, die an dieser Ausleihe festgehalten sind: wer die Rückgabe eingibt, soll
                    // nicht den Status beliebiger anderer Stücke des Artikels ändern können
                    if (in_array($pieceId, array_column($recordedPieces[$article->id] ?? [], 'id'), true)) {
                        InventoryDetailedQuantityArticle::query()
                            ->whereKey($pieceId)
                            ->where('inventory_article_id', $article->id)
                            ->update(['inventory_article_status_id' => $statusId]);
                    }
                    continue;
                }

                if ($article->is_detailed_quantity || $defaultStatusId === null || $statusId === $defaultStatusId) {
                    continue;
                }

                // Zeile sperren: zwei gleichzeitige Rückgaben desselben Artikels rechnen nacheinander
                $readyValue = $this->statusValue($article, $defaultStatusId, true);

                if ($readyValue === null) {
                    continue;
                }

                $moved = min((int) $article->getRelationValue('pivot')->quantity, $readyValue);

                if ($moved <= 0) {
                    continue;
                }

                // Zeitstempel des Artikels fortschreiben: gemerkte Verfügbarkeiten (Shop) gelten dann nicht weiter
                $article->touch();
                $targetValue = $this->statusValue($article, $statusId, true);
                $article->statusValues()->updateExistingPivot($defaultStatusId, ['value' => $readyValue - $moved]);
                $targetValue !== null
                    ? $article->statusValues()->updateExistingPivot($statusId, ['value' => $targetValue + $moved])
                    : $article->statusValues()->attach($statusId, ['value' => $moved]);
            }
        });
    }

    /**
     * Menge eines Artikels in einem Status; null, wenn der Artikel den Status nicht führt.
     */
    private function statusValue(InventoryArticle $article, int $statusId, bool $lock = false): ?int
    {
        $value = DB::table('inventory_article_status_values')
            ->where('inventory_article_id', $article->id)
            ->where('inventory_article_status_id', $statusId)
            ->when($lock, static fn ($query) => $query->lockForUpdate())
            ->value('value');

        return $value === null ? null : (int) $value;
    }

    /**
     * Engpässe, wenn die Rückgabe auf ein späteres Datum verschoben wird: Artikel, die im zusätzlichen
     * Zeitraum nicht in der ausgegebenen Menge frei sind (diese Ausgabe selbst zählt nicht mit).
     *
     * @return array<int, array{article_id: int, name: string, quantity: int, available: int}>
     */
    public function extensionConflicts(ExternalIssue $issue, string $newReturnDate): array
    {
        $currentReturn = $issue->return_date?->toDateString();

        if ($currentReturn === null || $newReturnDate <= $currentReturn) {
            return [];
        }

        $from = $issue->return_date->copy()->addDay()->toDateString();
        $conflicts = [];

        // Status, Einzelstücke und die Ausgaben des zusätzlichen Zeitraums für alle Positionen gemeinsam laden
        $articles = $issue->articles()
            ->with([
                'statusValues',
                'detailedArticleQuantities:id,inventory_article_id,inventory_article_status_id,quantity',
            ])
            ->get();
        $this->shopCatalogService->preloadStock($articles, $from, $newReturnDate);

        foreach ($articles as $article) {
            $quantity = (int) $article->getRelationValue('pivot')->quantity;
            $available = (int) $article->getAvailableStock($from, $newReturnDate, $issue->id, 'extern')['available'];

            if ($available < $quantity) {
                $conflicts[] = [
                    'article_id' => $article->id,
                    'name' => (string) $article->name,
                    'quantity' => $quantity,
                    'available' => $available,
                ];
            }
        }

        return $conflicts;
    }

    /**
     * Rückgabe mit Zustand je Position: bucht den Zustand höchstens einmal je Ausleihe in den Bestand und
     * bestätigt dann die Rückgabe. Die Ausleihe wird dafür gesperrt: zwei gleichzeitige Bestätigungen, eine
     * wiederholte Bestätigung oder eine zurückgenommene und erneut bestätigte Rückgabe buchen nicht doppelt.
     *
     * @param array<int, array<string, mixed>> $conditions wie in applyReturnConditions()
     */
    public function confirmReturnWithConditions(
        ExternalIssue $issue,
        array $conditions,
        ?string $remarks,
        bool $remarksProvided = false
    ): ExternalIssue {
        return DB::transaction(function () use ($issue, $conditions, $remarks, $remarksProvided): ExternalIssue {
            $locked = ExternalIssue::query()->whereKey($issue->getKey())->lockForUpdate()->firstOrFail();

            if (
                $conditions !== []
                && $locked->return_conditions_applied_at === null
                && $locked->return_status !== ExternalIssue::RETURN_STATUS_RETURNED
            ) {
                $this->applyReturnConditions($locked, $conditions);
                $locked->forceFill(['return_conditions_applied_at' => now()])->saveQuietly();
            }

            return $this->confirmReturn($locked, $remarks, $remarksProvided);
        });
    }

    public function confirmReturn(ExternalIssue $issue, ?string $remarks, bool $remarksProvided = false): ExternalIssue
    {
        $oldStatus = $issue->return_status;
        $oldRemarks = $issue->return_remarks;

        $updateData = [
            'return_status' => ExternalIssue::RETURN_STATUS_RETURNED,
        ];

        // Ein geleertes Textfeld kommt durch ConvertEmptyStringsToNull als null
        // an — war das Feld im Request, muss null die alte Bemerkung löschen.
        // Bestätigungen ohne Bemerkungsfeld (Notification-Button) lassen sie stehen.
        if ($remarks !== null || $remarksProvided) {
            $updateData['return_remarks'] = $remarks;
        }

        // Keep the original receiver when the action is triggered again.
        if ($issue->received_by_id === null) {
            $updateData['received_by_id'] = $this->auth->user()?->id;
        }

        // Early return frees the reserved quantity: cap the planned return
        // date to today so availability calculations stop counting it – but never
        // before the issue date (would create a reversed period).
        $oldReturnDate = $issue->return_date?->toDateString();
        $earliestReturn = now()->startOfDay();
        if ($issue->issue_date !== null && $earliestReturn->lt($issue->issue_date)) {
            $earliestReturn = $issue->issue_date->copy()->startOfDay();
        }
        if ($issue->return_date !== null && $earliestReturn->lt($issue->return_date)) {
            $updateData['return_date'] = $earliestReturn->toDateString();
        }

        $issue->update($updateData);

        $this->logActivity($issue, 'return_confirmed', 'External issue return confirmed', [
            'translation_key' => 'External issue return confirmed',
            'issue_type' => 'external',
            'issue_name' => $issue->name,
            'external_name' => $issue->external_name,
            'return_remarks' => $remarks,
            'old' => [
                'return_status' => $oldStatus,
                'return_remarks' => $oldRemarks,
                // vorgezogene Rückgabe überschreibt das geplante Datum – im Verlauf festhalten
                'return_date' => $oldReturnDate,
            ],
            'attributes' => [
                'return_status' => ExternalIssue::RETURN_STATUS_RETURNED,
                'return_remarks' => $issue->return_remarks,
                'return_date' => $issue->return_date?->toDateString(),
            ],
        ]);

        $this->resolveReturnDueNotifications($issue, ExternalIssue::RETURN_STATUS_RETURNED);

        return $issue;
    }

    /**
     * Rückmeldung "noch nicht zurück" — Material bleibt offen, die Bestätigung
     * kann später über Benachrichtigung oder Übersicht nachgeholt werden.
     */
    public function declineReturn(ExternalIssue $issue): ExternalIssue
    {
        $oldStatus = $issue->return_status;

        $issue->update(['return_status' => ExternalIssue::RETURN_STATUS_NOT_RETURNED]);

        $this->logActivity($issue, 'return_declined', 'External issue reported as not returned', [
            'translation_key' => 'External issue reported as not returned',
            'issue_type' => 'external',
            'issue_name' => $issue->name,
            'external_name' => $issue->external_name,
            'old' => ['return_status' => $oldStatus],
            'attributes' => ['return_status' => ExternalIssue::RETURN_STATUS_NOT_RETURNED],
        ]);

        $this->resolveReturnDueNotifications($issue, ExternalIssue::RETURN_STATUS_NOT_RETURNED);

        return $issue;
    }

    /**
     * Setzt offene Rückgabe-Erinnerungen aller Empfänger auf den Rückmeldestatus.
     * Nach "noch nicht zurück" bleibt der Bestätigen-Button erhalten, damit die
     * Rückgabe später direkt aus der Benachrichtigung gemeldet werden kann.
     */
    protected function resolveReturnDueNotifications(ExternalIssue $issue, string $status): void
    {
        // Erinnerungen gehen ausschließlich an issuedBy (siehe Command) — ohne
        // Empfänger existiert nichts zum Auflösen.
        if ($issue->issued_by_id === null) {
            return;
        }

        $handledBy = $this->auth->user();

        // Erst über den Index (notifiable_type, notifiable_id) einschränken —
        // die JSON-Pfad-Filter allein wären ein Full-Table-Scan über notifications.
        $notifications = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $issue->issued_by_id)
            ->where('data->type', NotificationEnum::NOTIFICATION_EXTERNAL_ISSUE_RETURN_DUE->value)
            ->where('data->modelId', (string) $issue->id)
            ->get();

        foreach ($notifications as $notification) {
            $data = json_decode($notification->data, true);
            $data['handledStatus'] = $status === ExternalIssue::RETURN_STATUS_RETURNED
                ? 'material_returned'
                : 'material_not_returned';
            $data['handledBy'] = $handledBy
                ? ['id' => $handledBy->id, 'name' => $handledBy->full_name]
                : null;
            $data['handledAt'] = now()->translatedFormat('d.m.Y H:i');
            $data['buttons'] = $status === ExternalIssue::RETURN_STATUS_RETURNED
                ? []
                : ['material_issue_return_confirm'];

            DB::table('notifications')
                ->where('id', $notification->id)
                ->update(['data' => json_encode($data)]);
        }
    }

    public function logActivity(ExternalIssue $issue, string $event, string $description, array $properties = []): void
    {
        activity('material_issue')
            ->performedOn($issue)
            ->causedBy($this->auth->user())
            ->event($event)
            ->tap(function (Activity $activity) use ($properties): void {
                $activity->properties = $activity->properties->merge($properties);
            })
            ->log($description);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    protected function diffAttributes(array $old, array $new): array
    {
        $changedOld = [];
        $changedNew = [];

        foreach ($new as $key => $newVal) {
            $oldVal = $old[$key] ?? null;
            if ((string) ($oldVal ?? '') !== (string) ($newVal ?? '')) {
                $changedOld[$key] = $oldVal;
                $changedNew[$key] = $newVal;
            }
        }

        return [$changedOld, $changedNew];
    }

    protected function normalizeAttributes(array $attributes): array
    {
        return array_map(function ($value) {
            if ($value instanceof \Illuminate\Support\Carbon || $value instanceof \DateTimeInterface) {
                return $value->format('d.m.Y');
            }
            // Normalize time strings HH:mm:ss → HH:mm
            if (is_string($value) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $value)) {
                return substr($value, 0, 5);
            }
            // Normalize date strings YYYY-MM-DD → DD.MM.YYYY
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return date('d.m.Y', strtotime($value));
            }
            return $value;
        }, $attributes);
    }
}
