<?php

namespace Artwork\Modules\Inventory\Services;

use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\Inventory\Enums\InventoryShopRequestStatusEnum;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\Notification\Enums\NotificationEnum;
use Artwork\Modules\Notification\Services\NotificationService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
        $articles = $this->catalogService->visibleArticlesQuery()
            ->with('properties')
            ->whereIn('id', $quantities->keys())
            ->get();

        if ($articles->isEmpty()) {
            return null;
        }

        $request = DB::transaction(function () use ($data, $articles, $quantities): InventoryShopRequest {
            $request = InventoryShopRequest::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'organization' => $data['organization'] ?? null,
                'message' => $data['message'] ?? null,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
            ]);

            foreach ($articles as $article) {
                $pricing = $this->settings->pricing_enabled ? $this->priceCalculator->forArticle($article) : null;

                $request->items()->create([
                    'inventory_article_id' => $article->id,
                    'quantity' => $quantities[$article->id],
                    'unit_price' => $pricing && $pricing['has_price'] ? $pricing['effective'] : null,
                ]);
            }

            return $request;
        });

        // Die Anfrage ist gespeichert: ein Fehler beim Benachrichtigen darf sie nicht scheitern lassen
        rescue(fn () => $this->notifyDisposition($request));

        return $request;
    }

    public function decline(InventoryShopRequest $request, ?User $user): void
    {
        $request->update([
            'status' => InventoryShopRequestStatusEnum::Declined,
            'handled_by_id' => $user?->id,
            'handled_at' => now(),
        ]);
    }

    public function markConverted(InventoryShopRequest $request, ExternalIssue $issue, ?User $user): void
    {
        $request->update([
            'status' => InventoryShopRequestStatusEnum::Converted,
            'external_issue_id' => $issue->id,
            'handled_by_id' => $user?->id,
            'handled_at' => now(),
        ]);
    }

    /**
     * Wer Material disponieren darf (und Admins), erfährt von der neuen Anfrage.
     */
    private function notifyDisposition(InventoryShopRequest $request): void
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
