<?php

namespace Artwork\Modules\Budget\Console\Commands;

use Artwork\Modules\Budget\Services\SageCollectiveBookingRepairService;
use Illuminate\Console\Command;

/**
 * Führt Sage-Sammelbuchungen wieder mit ihren Einzelbuchungen zusammen (siehe Service). Mehrfach ausführbar:
 * intakte Sammelbuchungen bleiben unberührt.
 */
class RepairSageCollectiveBookingsCommand extends Command
{
    protected $signature = 'artwork:repair-sage-collective-bookings
        {--dry-run : Only report what would be repaired, change nothing}';

    protected $description = 'Reconnects Sage collective bookings with their single bookings';

    public function handle(SageCollectiveBookingRepairService $repairService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $report = $repairService->repair($dryRun);

        foreach (['repaired', 'skipped'] as $result) {
            foreach ($report[$result] as $booking) {
                $this->line(sprintf(
                    '%s: Sage ID %s, KTO %s/%s, KTR %s (%s)',
                    $result === 'repaired' ? ($dryRun ? 'Would repair' : 'Repaired') : 'Skipped',
                    $booking['sage_id'],
                    $booking['kto_soll'],
                    $booking['kto_haben'],
                    $booking['kst_traeger'],
                    $booking['reason']
                ));
            }
        }

        $this->info(sprintf(
            '%d collective booking(s) checked, %d %s, %d skipped.',
            $report['checked'],
            count($report['repaired']),
            $dryRun ? 'would be repaired' : 'repaired',
            count($report['skipped'])
        ));

        return self::SUCCESS;
    }
}
