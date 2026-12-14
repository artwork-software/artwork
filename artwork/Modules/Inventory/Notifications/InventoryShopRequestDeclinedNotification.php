<?php

namespace Artwork\Modules\Inventory\Notifications;

use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Absage an die Person, die im öffentlichen Shop angefragt hat, auf Wunsch mit Begründung.
 */
class InventoryShopRequestDeclinedNotification extends Notification implements ShouldQueue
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
        $subject = __('Your request to :shop could not be accepted', ['shop' => $shopTitle]);

        return $this->baseMessage($subject)->markdown('emails.inventory-shop-request-declined', [
            'pageTitle' => $shopTitle,
            'subject' => $subject,
            'greeting' => $this->greeting($this->shopRequest),
            'period' => $this->periodLabel($this->shopRequest),
            'reason' => $this->shopRequest->decline_reason,
            'shopUrl' => route('shop.index'),
            'statusUrl' => $this->statusUrl($this->shopRequest),
        ]);
    }
}
