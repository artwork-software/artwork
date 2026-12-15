<?php

namespace Artwork\Modules\Inventory\Console\Commands;

use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\ExternalIssue\Services\ExternalIssueService;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class CancelUnclaimedRentalReservationsCommand extends Command
{
    protected $signature = 'inventory:cancel-unclaimed-rental-reservations';

    protected $description = 'Cancel rental reservations that were not picked up within the configured number of days';

    public function handle(InventoryLendingSettings $settings, ExternalIssueService $externalIssueService): int
    {
        $days = $settings->rental_auto_cancel_days;

        if (!$settings->rental_desk_enabled || $days < 1) {
            return self::SUCCESS;
        }

        $cancelled = 0;

        ExternalIssue::query()
            ->where('is_rental', true)
            ->whereNull('handed_over_at')
            // bezahlte Reservierungen bleiben stehen: hier muss ein Mensch entscheiden, was mit dem Geld passiert
            ->whereNull('paid_at')
            ->whereNotNull('issue_date')
            ->whereDate('issue_date', '<=', Carbon::today()->subDays($days)->toDateString())
            ->notReturned()
            ->get()
            ->each(function (ExternalIssue $issue) use ($externalIssueService, $days, &$cancelled): void {
                // eine Reservierung mit Fehler darf die übrigen nicht aufhalten
                rescue(function () use ($issue, $externalIssueService, $days, &$cancelled): void {
                    $externalIssueService->cancelReservation(
                        $issue,
                        __('The reservation was not picked up within :days days.', ['days' => $days])
                    );
                    $cancelled++;
                });
            });

        $this->info("Cancelled {$cancelled} reservation(s).");

        return self::SUCCESS;
    }
}
