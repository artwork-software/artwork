<?php

namespace Artwork\Modules\Inventory\Services;

use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\Inventory\Enums\InventoryShopRequestStatusEnum;
use Artwork\Modules\Inventory\Jobs\NotifyDispositionOfShopRequestJob;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Notifications\InventoryShopRequestAcceptedNotification;
use Artwork\Modules\Inventory\Notifications\InventoryShopRequestDeclinedNotification;
use Artwork\Modules\Inventory\Notifications\InventoryShopRequestReceivedNotification;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\Notification\Enums\NotificationEnum;
use Artwork\Modules\Notification\Services\NotificationService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Str;

class InventoryShopRequestService
{
    public function __construct(
        private readonly InventoryShopCatalogService $catalogService,
        private readonly InventoryPriceCalculator $priceCalculator,
        private readonly InventoryLendingSettings $settings,
    ) {
    }

    /** So viele Anfragen nimmt der Shop an einem Tag insgesamt an. */
    public const DAILY_LIMIT = 150;

    /** So viele Anfragen (und Bestätigungsmails) gehen an einem Tag höchstens an dieselbe E-Mail-Adresse. */
    public const DAILY_LIMIT_PER_EMAIL = 3;

    /**
     * Tagesgrenzen gegen eine Flut anonymer Anfragen: insgesamt und je E-Mail-Adresse. Die Grenze je Adresse
     * verhindert auch, dass das Formular Bestätigungsmails an fremde Postfächer in Serie verschickt.
     */
    public function dailyLimitReached(?string $email): bool
    {
        $since = now()->startOfDay();

        if (InventoryShopRequest::query()->where('created_at', '>=', $since)->count() >= self::DAILY_LIMIT) {
            return true;
        }

        return filled($email) && InventoryShopRequest::query()
            ->where('created_at', '>=', $since)
            ->where('email', $email)
            ->count() >= self::DAILY_LIMIT_PER_EMAIL;
    }

    /**
     * Legt eine Anfrage an. Artikel, die (inzwischen) nicht im Shop sichtbar sind, werden übergangen.
     *
     * @param array<string, mixed> $data
     * @param array<int, array{id: int|string, quantity: int|string}> $items
     */
    public function create(array $data, array $items): ?InventoryShopRequest
    {
        $quantities = collect($items)->mapWithKeys(
            static fn (array $item): array => [(int) $item['id'] => max(1, (int) $item['quantity'])]
        );
        $requestedPieces = collect($items)->mapWithKeys(
            static fn (array $item): array => [(int) $item['id'] => ExternalIssue::pieceIds($item['pieces'] ?? null)]
        );
        // nur Stücke, die zum jeweiligen Artikel gehören
        $pieceOwners = InventoryDetailedQuantityArticle::query()
            ->whereIn('id', $requestedPieces->flatten()->all())
            ->pluck('inventory_article_id', 'id');
        $articles = $this->catalogService->visibleArticlesQuery()
            ->with('properties')
            ->whereIn('id', $quantities->keys())
            ->get();

        if ($articles->isEmpty()) {
            return null;
        }

        $request = DB::transaction(function () use (
            $data,
            $articles,
            $quantities,
            $requestedPieces,
            $pieceOwners
        ): InventoryShopRequest {
            $request = InventoryShopRequest::create([
                // Link, über den die Person den Stand ihrer Anfrage sieht
                'public_token' => Str::random(48),
                'name' => $data['name'],
                'email' => ($data['email'] ?? null) ?: null,
                'phone' => $data['phone'] ?? null,
                'organization' => $data['organization'] ?? null,
                'message' => $data['message'] ?? null,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
            ]);

            foreach ($articles as $article) {
                $pricing = $this->settings->pricing_enabled ? $this->priceCalculator->forArticle($article) : null;

                $pieces = array_values(array_filter(
                    $requestedPieces[$article->id] ?? [],
                    static fn (int $id): bool => (int) $pieceOwners->get($id) === $article->id
                ));

                $request->items()->create([
                    'inventory_article_id' => $article->id,
                    // wer drei Stücke gescannt hat, fragt mindestens drei an
                    'quantity' => max($quantities[$article->id], count($pieces)),
                    'detailed_article_ids' => $pieces !== [] ? $pieces : null,
                    'unit_price' => $pricing && $pricing['has_price'] ? $pricing['effective'] : null,
                ]);
            }

            return $request;
        });

        // Die Anfrage ist gespeichert: ein Fehler beim Benachrichtigen darf sie nicht scheitern lassen.
        // Beides läuft über die Warteschlange, das Absenden wartet nicht darauf.
        rescue(static fn () => NotifyDispositionOfShopRequestJob::dispatch($request));
        rescue(fn () => $this->mailRequester($request, new InventoryShopRequestReceivedNotification($request)));

        return $request;
    }

    /**
     * Lehnt eine Anfrage ab. Die anfragende Person erfährt davon nur, wenn es ausdrücklich gewünscht ist.
     */
    public function decline(
        InventoryShopRequest $request,
        ?User $user,
        ?string $reason = null,
        bool $notifyRequester = false
    ): void {
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        $request->update([
            'status' => InventoryShopRequestStatusEnum::Declined,
            'decline_reason' => $reason,
            'handled_by_id' => $user?->id,
            'handled_at' => now(),
        ]);

        if ($notifyRequester) {
            rescue(fn () => $this->mailRequester($request, new InventoryShopRequestDeclinedNotification($request)));
        }
    }

    /**
     * Löscht bearbeitete Anfragen samt Kontaktdaten nach Ablauf der Aufbewahrungsfrist.
     * Offene Anfragen bleiben, eine Frist von 0 Tagen schaltet das Löschen ab.
     */
    public function pruneHandled(): int
    {
        $days = $this->settings->shop_request_retention_days;

        if ($days <= 0) {
            return 0;
        }

        // offene Anfragen, deren Zeitraum seit der Frist vorbei ist, erledigen sich von selbst
        $stale = InventoryShopRequest::query()
            ->open()
            ->where('end_date', '<', now()->subDays($days)->toDateString())
            ->delete();

        return $stale + InventoryShopRequest::query()
            ->where('status', '!=', InventoryShopRequestStatusEnum::Open)
            ->where('handled_at', '<', now()->subDays($days))
            ->delete();
    }

    /**
     * Mail in der Sprache, in der die Anfrage gestellt bzw. bearbeitet wird: ein Queue-Worker hätte sonst seine eigene.
     */
    private function mailRequester(
        InventoryShopRequest $request,
        Notification $notification
    ): void {
        // ohne E-Mail-Adresse (Anfrage vor Ort) gibt es nichts zu senden
        if (!$request->email) {
            return;
        }

        // ohne Anzeigenamen: der Name kommt ungeprüft aus dem öffentlichen Formular
        NotificationFacade::route('mail', $request->email)
            ->notify($notification->locale(app()->getLocale()));
    }

    public function markConverted(
        InventoryShopRequest $request,
        ExternalIssue $issue,
        ?User $user,
        bool $notifyRequester = false
    ): void {
        $request->update([
            'status' => InventoryShopRequestStatusEnum::Converted,
            'external_issue_id' => $issue->id,
            'handled_by_id' => $user?->id,
            'handled_at' => now(),
        ]);

        if ($notifyRequester) {
            rescue(fn () => $this->mailRequester(
                $request,
                new InventoryShopRequestAcceptedNotification($request, $issue)
            ));
        }
    }

    /**
     * Holt eine versehentlich abgelehnte Anfrage zurück in die offenen Anfragen.
     */
    public function reopen(InventoryShopRequest $request): void
    {
        $request->update([
            'status' => InventoryShopRequestStatusEnum::Open,
            'decline_reason' => null,
            'handled_by_id' => null,
            'handled_at' => null,
        ]);
    }

    /**
     * Wer Material disponieren darf (und Admins), erfährt von der neuen Anfrage.
     */
    public function notifyDisposition(InventoryShopRequest $request): void
    {
        $notificationService = app(NotificationService::class);
        $itemCount = $request->items()->count();

        foreach ($this->dispositionUsers() as $user) {
            $title = __('notification.inventory_shop_request.title', ['name' => $request->name], $user->language);

            $notificationService->setTitle($title);
            $notificationService->setDescription([
                1 => [
                    'type' => 'string',
                    'title' => __('notification.inventory_shop_request.description', [
                        'name' => $request->name,
                        'count' => $itemCount,
                    ], $user->language),
                    'href' => null,
                ],
                2 => [
                    'type' => 'link',
                    'title' => __('notification.inventory_shop_request.link', [], $user->language),
                    'href' => route('extern-issue-of-material.index', ['shop_requests' => 1]),
                ],
            ]);
            $notificationService->setIcon('blue');
            $notificationService->setPriority(2);
            $notificationService->setNotificationConstEnum(NotificationEnum::NOTIFICATION_INVENTORY_SHOP_REQUEST);
            $notificationService->setBroadcastMessage([
                'id' => Str::uuid()->toString(),
                'type' => 'success',
                'message' => $title,
            ]);
            $notificationService->setNotificationTo($user);
            $notificationService->setModelId($request->id);
            $notificationService->createNotification();
            $notificationService->clearNotificationData();
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function dispositionUsers(): Collection
    {
        return User::permission(PermissionEnum::INVENTORY_DISPOSITION->value)->active()->get()
            ->merge(User::role(RoleEnum::ARTWORK_ADMIN->value)->active()->get())
            ->unique('id')
            ->values();
    }
}
