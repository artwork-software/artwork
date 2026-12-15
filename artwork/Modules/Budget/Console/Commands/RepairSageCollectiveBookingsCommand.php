<?php

namespace Artwork\Modules\Budget\Console\Commands;

use Artwork\Modules\Budget\Services\SageCollectiveBookingRepairService;
use Illuminate\Console\Command;

/**
 * Bringt vorhandene Sage-Buchungen auf den aktuellen Stand (siehe Service): löst Sammelbuchungen älterer
 * Importe in ihre Einzelbuchungen auf und bestimmt Soll/Haben über die Kontenpflege neu. Mehrfach ausführbar.
 */
class RepairSageCollectiveBookingsCommand extends Command
{
    protected $signature = 'artwork:repair-sage-collective-bookings
        {--dry-run : Only report what would be changed, change nothing}';

    protected $description = 'Dissolves legacy Sage collective bookings and refreshes debit/credit of all bookings';

    public function handle(SageCollectiveBookingRepairService $repairService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $report = $repairService->repair($dryRun);

        foreach ($report['failed'] as $failed) {
            $this->warn(sprintf('Sage ID %s could not be repaired: %s', $failed['sage_id'], $failed['reason']));
        }

        $this->info(sprintf(
            '%s%d collective booking(s) dissolved, %d group copies marked, %d booking type(s) updated, '
            . '%d booking(s) assigned, %d failed.',
            $dryRun ? 'Dry run: ' : '',
            $report['dissolved'],
            $report['group_copies'],
            $report['booking_types'],
            $report['assigned'],
            count($report['failed'])
        ));

        return self::SUCCESS;
    }
}
