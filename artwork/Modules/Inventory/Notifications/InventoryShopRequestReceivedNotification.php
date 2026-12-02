<?php

namespace Artwork\Modules\Inventory\Notifications;

use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Models\InventoryShopRequestItem;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Eingangsbestätigung an die Person, die im öffentlichen Shop angefragt hat (nur Mail: sie hat kein Konto).
 * Die Adresse ist unbestätigt und die Mail geht ohne Zutun des Hauses hinaus: Sie enthält deshalb keinen Text
 * aus dem Formular (auch nicht den Namen), sondern nur Zeitraum, Artikel aus dem Katalog und den Statuslink.
 */
class InventoryShopRequestReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use BuildsShopRequestMail;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly InventoryShopRequest $shopRequest)
    {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $shopTitle = $this->shopTitle();
        $subject = __('Your request to :shop', ['shop' => $shopTitle]);

        return $this->baseMessage($subject)->markdown('emails.inventory-shop-request-received', [
            'pageTitle' => $shopTitle,
            'subject' => $subject,
            'greeting' => __('Hello,'),
            'period' => $this->periodLabel($this->shopRequest),
            'items' => $this->shopRequest->items()->with('article')->get()
                ->filter(static fn (InventoryShopRequestItem $item): bool => $item->article !== null)
                ->map(static fn (InventoryShopRequestItem $item): array => [
                    'name' => (string) $item->article->name,
                    'quantity' => $item->quantity,
                ])->values()->all(),
            'note' => app(InventoryLendingSettings::class)->shop_request_note,
            'shopUrl' => route('shop.index'),
            'statusUrl' => $this->statusUrl($this->shopRequest),
        ]);
    }
}
