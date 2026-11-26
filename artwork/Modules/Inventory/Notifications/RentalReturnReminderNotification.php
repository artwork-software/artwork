<?php

namespace Artwork\Modules\Inventory\Notifications;

use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\GeneralSettings\Services\InstanceFormatter;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Erinnerung an die ausleihende Person: einen Tag vor dem Rückgabetermin oder nach dessen Ablauf.
 */
class RentalReturnReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use BuildsShopRequestMail;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public readonly ExternalIssue $issue,
        public readonly bool $overdue,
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
        $returnDate = $this->issue->return_date ? app(InstanceFormatter::class)->date($this->issue->return_date) : '';
        $subject = $this->overdue
            ? __('Your rental from :shop is overdue', ['shop' => $shopTitle])
            : __('Your rental from :shop is due back on :date', ['shop' => $shopTitle, 'date' => $returnDate]);

        return $this->baseMessage($subject)->markdown('emails.rental-return-reminder', [
            'pageTitle' => $shopTitle,
            'subject' => $subject,
            'overdue' => $this->overdue,
            'returnDate' => $returnDate,
            'items' => $this->issue->loadMissing('articles')->articles->map(static fn ($article): array => [
                'name' => (string) $article->name,
                'quantity' => (int) $article->getRelationValue('pivot')->quantity,
            ])->values()->all(),
            // der Shop kann aus sein, während der Verleih läuft: dann führt der Kopf der Mail zur Startseite
            'shopUrl' => app(InventoryLendingSettings::class)->shop_enabled ? route('shop.index') : url('/'),
        ]);
    }
}
