<?php

namespace Artwork\Modules\Inventory\Notifications;

use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\GeneralSettings\Services\InstanceFormatter;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Zusage an die Person, die im öffentlichen Shop angefragt hat: aus der Anfrage ist eine Ausgabe entstanden.
 * Die Mail nennt, was die Ausgabe tatsächlich enthält (die Verwaltung kann die Anfrage angepasst haben).
 */
class InventoryShopRequestAcceptedNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use BuildsShopRequestMail;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public readonly InventoryShopRequest $shopRequest,
        public readonly ExternalIssue $issue,
    ) {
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
        $subject = __('Your request to :shop has been accepted', ['shop' => $shopTitle]);
        $settings = app(InventoryLendingSettings::class);
        $formatter = app(InstanceFormatter::class);
        $issue = $this->issue->loadMissing('articles');
        $start = $issue->issue_date ? $formatter->date($issue->issue_date) : '';
        $end = $issue->return_date ? $formatter->date($issue->return_date) : '';
        $total = $settings->pricing_enabled ? ($issue->pricing['total'] ?? null) : null;

        return $this->baseMessage($subject)->markdown('emails.inventory-shop-request-accepted', [
            'pageTitle' => $shopTitle,
            'subject' => $subject,
            'greeting' => $this->greeting($this->shopRequest),
            'period' => $start === $end || $end === '' ? $start : $start . ' – ' . $end,
            'items' => $issue->articles->map(static fn ($article): array => [
                'name' => (string) $article->name,
                'quantity' => (int) $article->getRelationValue('pivot')->quantity,
            ])->values()->all(),
            'total' => $total !== null && (float) $total > 0 ? $formatter->currency($total) : null,
            'note' => $settings->shop_request_note,
            'shopUrl' => route('shop.index'),
            'statusUrl' => $this->statusUrl($this->shopRequest),
        ]);
    }
}
