<?php

namespace Artwork\Modules\Inventory\Console\Commands;

use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\Inventory\Notifications\RentalReturnReminderNotification;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

class SendRentalCustomerRemindersCommand extends Command
{
    protected $signature = 'inventory:send-rental-customer-reminders';

    private const OVERDUE_WINDOW_DAYS = 14;

    protected $description = 'Remind borrowers by e-mail one day before the return date and once when overdue';

    public function handle(InventoryLendingSettings $settings): int
    {
        if (!$settings->rental_desk_enabled || !$settings->rental_customer_reminders) {
            return self::SUCCESS;
        }

        $today = Carbon::today();
        $sent = 0;

        $issues = ExternalIssue::query()
            ->where('is_rental', true)
            // nur übergebene Verleihe: wer eine Reservierung nicht abgeholt hat, hat nichts zurückzugeben
            ->whereNotNull('handed_over_at')
            ->whereNotNull('external_email')
            ->where('external_email', '!=', '')
            ->whereNotNull('return_date')
            ->notReturned()
            ->where(function ($query) use ($today): void {
                $query
                    ->where(function ($due) use ($today): void {
                        $due->where('return_date', $today->copy()->addDay()->toDateString())
                            ->whereNull('customer_reminder_sent_at');
                    })
                    ->orWhere(function ($overdue) use ($today): void {
                        // nur frisch Überfälliges: beim ersten Lauf nach dem Einschalten gehen keine Mails
                        // zu Ausleihen raus, die schon lange überfällig sind
                        $overdue->where('return_date', '<', $today->toDateString())
                            ->where(
                                'return_date',
                                '>=',
                                $today->copy()->subDays(self::OVERDUE_WINDOW_DAYS)->toDateString()
                            )
                            ->whereNull('customer_overdue_notice_sent_at');
                    });
            })
            ->get();

        foreach ($issues as $issue) {
            $overdue = $issue->return_date->lt($today);

            // erst markieren: ein Fehler beim Versand soll nicht jeden Tag dieselbe Mail auslösen
            $issue->forceFill([
                $overdue ? 'customer_overdue_notice_sent_at' : 'customer_reminder_sent_at' => now(),
            ])->saveQuietly();

            rescue(static fn () => Notification::route('mail', $issue->external_email)
                ->notify(new RentalReturnReminderNotification($issue, $overdue)));
            $sent++;
        }

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
