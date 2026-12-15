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
use Artwork\Modules\Inventory\Support\ShopSender;
use Artwork\Modules\Notification\Enums\NotificationEnum;
use Artwork\Modules\Notification\Services\NotificationService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class InventoryShopRequestService
{
    public function __construct(
        private readonly InventoryShopCatalogService $catalogService,
        private readonly InventoryPriceCalculator $priceCalculator,
        private readonly InventoryLendingSettings $settings,
    ) {
    }

    /**
     * Notbremse über alle Absender: Ist sie erreicht, nimmt der Shop an diesem Tag nur noch die erste Anfrage
     * je Absender (IP) an. Wenige Fremde können so nicht alle übrigen Kund:innen aussperren.
     */
    public const DAILY_LIMIT = 150;

    /** Feste Obergrenze des Tages, die erst sehr viele verschiedene Absender erreichen. */
    public const DAILY_HARD_LIMIT = 1000;

    /** So viele Anfragen nimmt der Shop binnen 24 Stunden von einem Absender (IP) an. */
    public const DAILY_LIMIT_PER_IP = 30;

    /** So viele Anfragen nimmt der Shop binnen 24 Stunden je E-Mail-Adresse und Absender (IP) an. */
    public const DAILY_LIMIT_PER_EMAIL = 3;

    /**
     * So viele Eingangsbestätigungen gehen binnen 24 Stunden höchstens an dasselbe Postfach, gleich von welchem
     * Absender. Gezählt wird die vereinheitlichte Adresse (siehe normalizedEmail()).
     */
    public const DAILY_RECEIPTS_PER_EMAIL = 3;

    /** So viele Eingangsbestätigungen löst ein Absender (IP) binnen 24 Stunden höchstens aus. */
    public const DAILY_RECEIPTS_PER_IP = 10;

    /**
     * So viele Eingangsbestätigungen verschickt der Shop binnen 24 Stunden insgesamt. Darüber gilt die Anfrage
     * weiter, nur die Mail entfällt: die Bestätigungsseite zeigt den Link zum Stand.
     */
    public const DAILY_RECEIPTS_TOTAL = 300;

    private const LIMIT_WINDOW_SECONDS = 86400;

    /**
     * So viele Tage nach der Bearbeitung (offene Anfragen: nach dem Ende des Zeitraums) zeigt der Statuslink
     * die Anfrage noch. Das gilt auch, wenn das Haus bearbeitete Anfragen unbegrenzt aufbewahrt.
     */
    public const STATUS_LINK_DAYS = 90;

    /**
     * Ob der Statuslink die Anfrage noch zeigt.
     */
    public function statusLinkExpired(InventoryShopRequest $request): bool
    {
        $since = $request->handled_at ?? $request->end_date?->copy()->endOfDay();

        return $since !== null && $since->lt(now()->subDays(self::STATUS_LINK_DAYS));
    }

    /**
     * Grenzen gegen eine Flut anonymer Anfragen. Zuerst zählt der einzelne Absender (IP sowie Adresse und IP),
     * die Grenze über alle Absender ist nur eine Notbremse: Wer heute noch nicht angefragt hat, kommt auch
     * dann durch. Erst die feste Obergrenze weist alle ab.
     */
    public function dailyLimitReached(?string $email, ?string $senderIp = null): bool
    {
        $sentToday = InventoryShopRequest::query()->where('created_at', '>=', now()->startOfDay())->count();

        if ($sentToday >= self::DAILY_HARD_LIMIT) {
            return true;
        }

        if (blank($senderIp)) {
            return $sentToday >= self::DAILY_LIMIT;
        }

        $sentFromIp = RateLimiter::attempts($this->senderKey($senderIp));

        if ($sentFromIp >= self::DAILY_LIMIT_PER_IP || ($sentToday >= self::DAILY_LIMIT && $sentFromIp > 0)) {
            return true;
        }

        return filled($email)
            && RateLimiter::attempts($this->senderEmailKey($email, $senderIp)) >= self::DAILY_LIMIT_PER_EMAIL;
    }

    /**
     * Vereinheitlichte Adresse für die Zählung je Postfach: Kleinschreibung, ohne "+Zusatz" und bei Gmail ohne
     * Punkte. Sonst kämen über name+1@, name+2@ … beliebig viele Bestätigungen im selben Postfach an.
     */
    public static function normalizedEmail(string $email): string
    {
        $email = mb_strtolower(trim($email));
        $at = mb_strrpos($email, '@');

        if ($at === false) {
            return $email;
        }

        $local = explode('+', mb_substr($email, 0, $at), 2)[0];
        $domain = mb_substr($email, $at + 1);

        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $local . '@' . $domain;
    }

    /**
     * Eingangsbestätigung an die anfragende Person, solange weder ihr Postfach noch der Absender seine
     * Tagesgrenze erreicht hat. Die Anfrage selbst gilt auch ohne Mail; die Bestätigungsseite zeigt den Link.
     *
     * @return bool ob eine Bestätigung verschickt wird
     */
    public function sendReceipt(InventoryShopRequest $request, ?string $senderIp = null): bool
    {
        if (!$request->email) {
            return false;
        }

        $mailboxKey = 'shop-receipt-mailbox:' . sha1(self::normalizedEmail($request->email));
        $senderKey = 'shop-receipt-sender:' . sha1(ShopSender::key($senderIp));
        $totalKey = 'shop-receipt-total';

        if (
            RateLimiter::tooManyAttempts($totalKey, self::DAILY_RECEIPTS_TOTAL)
            || RateLimiter::tooManyAttempts($mailboxKey, self::DAILY_RECEIPTS_PER_EMAIL)
            || (filled($senderIp) && RateLimiter::tooManyAttempts($senderKey, self::DAILY_RECEIPTS_PER_IP))
        ) {
            return false;
        }

        RateLimiter::hit($totalKey, self::LIMIT_WINDOW_SECONDS);
        RateLimiter::hit($mailboxKey, self::LIMIT_WINDOW_SECONDS);
        if (filled($senderIp)) {
            RateLimiter::hit($senderKey, self::LIMIT_WINDOW_SECONDS);
        }

        // Die Anfrage ist gespeichert: ein Fehler beim Benachrichtigen darf sie nicht scheitern lassen
        return rescue(
            fn (): bool => $this->mailRequester($request, new InventoryShopRequestReceivedNotification($request)),
            false
        );
    }

    private function senderKey(string $senderIp): string
    {
        return 'shop-request-sender:' . sha1(ShopSender::key($senderIp));
    }

    private function senderEmailKey(string $email, string $senderIp): string
    {
        return 'shop-request-sender-email:' . sha1(self::normalizedEmail($email) . '|' . ShopSender::key($senderIp));
    }

    /**
     * Legt eine Anfrage an. Artikel, die (inzwischen) nicht im Shop sichtbar sind, werden übergangen.
     *
     * @param array<string, mixed> $data
     * @param array<int, array{id: int|string, quantity: int|string}> $items
     */
    public function create(array $data, array $items, ?string $senderIp = null): ?InventoryShopRequest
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

        if (filled($senderIp)) {
            RateLimiter::hit($this->senderKey($senderIp), self::LIMIT_WINDOW_SECONDS);
            if (filled($request->email)) {
                RateLimiter::hit($this->senderEmailKey($request->email, $senderIp), self::LIMIT_WINDOW_SECONDS);
            }
        }

        // Die Anfrage ist gespeichert: ein Fehler beim Benachrichtigen darf sie nicht scheitern lassen.
        // Das läuft über die Warteschlange, das Absenden wartet nicht darauf. Die Eingangsbestätigung an die
        // anfragende Person verschickt sendReceipt().
        rescue(static fn () => NotifyDispositionOfShopRequestJob::dispatch($request));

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
            // nur dann zeigt auch der Statuslink den Grund
            'decline_reason_shared' => $notifyRequester,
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
    ): bool {
        // ohne E-Mail-Adresse (Anfrage vor Ort) gibt es nichts zu senden
        if (!$request->email) {
            return false;
        }

        // ohne Anzeigenamen: der Name kommt ungeprüft aus dem öffentlichen Formular
        NotificationFacade::route('mail', $request->email)
            ->notify($notification->locale(app()->getLocale()));

        return true;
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
            // auch wer nur den Verleih bearbeitet; das Recht fehlt, bis artwork:update-permissions gelaufen ist
            ->merge(rescue(
                static fn () => User::permission(PermissionEnum::INVENTORY_RENTAL->value)->active()->get(),
                collect(),
                false
            ))
            ->merge(User::role(RoleEnum::ARTWORK_ADMIN->value)->active()->get())
            ->unique('id')
            ->values();
    }
}
