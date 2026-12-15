<?php

namespace App\Console;

use Artwork\Core\Console\Commands\PurgeOauthTokensCommand;
use Artwork\Core\Console\Commands\CalculateDailyWorkingHoursOfUsers;
use Artwork\Core\Console\Commands\CleanupBiExportsCommand;
use Artwork\Core\Console\Commands\CleanupExportPdfsCommand;
use Artwork\Core\Console\Commands\CreateMoneySourceExpirationReminderNotificationsCommand;
use Artwork\Core\Console\Commands\DeleteExpiredNotificationsForAllCommand;
use Artwork\Core\Console\Commands\ImportHolidaysCommand;
use Artwork\Core\Console\Commands\ImportSage100ApiDataCommand;
use Artwork\Core\Console\Commands\NotifyCraftIfShiftDeadlineReached;
use Artwork\Core\Console\Commands\NotifyShiftPlanRequestDeadlineReached;
use Artwork\Core\Console\Commands\RemoveDatabaseNotificationsCommand;
use Artwork\Core\Console\Commands\RemoveExpiredInvitationsCommand;
use Artwork\Core\Console\Commands\RemoveTemporaryRoomsCommand;
use Artwork\Core\Console\Commands\SendDeadlineNotificationsCommand;
use Artwork\Core\Console\Commands\SendExternalIssueReturnDueNotificationsCommand;
use Artwork\Core\Console\Commands\TrackShiftKpisCommand;
use Artwork\Core\Console\Commands\MarkPayableOvertimeCommand;
use Artwork\Core\Console\Commands\PurgeTrashCommand;
use Artwork\Modules\Crm\Console\Commands\CleanupCrmImportFilesCommand;
use Artwork\Modules\Inventory\Console\Commands\PruneInventoryShopRequestsCommand;
use Artwork\Modules\Inventory\Console\Commands\CancelUnclaimedRentalReservationsCommand;
use Artwork\Modules\Inventory\Console\Commands\SendRentalCustomerRemindersCommand;
use Artwork\Core\Console\Commands\SendNotificationsEmailSummariesCommand;
use Artwork\Core\Console\Commands\SendScheduledNotificationsCommand;
use Artwork\Modules\ExternalAccess\Console\Commands\CleanupExpiredLoginTokensCommand;
use Artwork\Modules\ExternalAccess\Console\Commands\SendExternalAccessExpiryRemindersCommand;
use Artwork\Modules\ExternalUserManagement\Console\Commands\SyncExternalUsersCommand;
use Artwork\Modules\SageApiSettings\Services\SageApiSettingsService;
use Artwork\Modules\Ticketing\Jobs\SyncTicketingCustomersJob;
use Artwork\Modules\Ticketing\Services\TicketingConnectionService;
use Illuminate\Console\Application as Artisan;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionException;
use Spatie\Backup\Commands\BackupCommand;
use Spatie\Backup\Commands\CleanupCommand;
use SplFileInfo;
use Symfony\Component\Finder\Finder;

class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('model:prune')->daily();
        // Explicit prune for Prunable models outside app/Models (auto-discovery only scans app/Models).
        $schedule->command('model:prune', [
            '--model' => [
                \Artwork\Modules\Budget\Models\SageBookingLog::class,
                \Artwork\Core\Api\Models\ApiLog::class,
                \Artwork\Modules\Webhook\Models\WebhookDelivery::class,
            ],
        ])->daily();
        // Sperre wie bei der Sammelmail: ein langer Lauf darf nicht doppelt starten (sonst Doppelmeldungen)
        $schedule->command(SendScheduledNotificationsCommand::class)->everyTenMinutes()
            ->withoutOverlapping(30)
            ->onOneServer();
        $schedule->command(SendDeadlineNotificationsCommand::class)->dailyAt('09:00');
        $schedule->command(SendExternalIssueReturnDueNotificationsCommand::class)->dailyAt('08:00')->runInBackground();
        $schedule->command(RemoveTemporaryRoomsCommand::class)->dailyAt('08:00')->runInBackground();
        $schedule->command(NotifyCraftIfShiftDeadlineReached::class)->dailyAt('07:00')->runInBackground();
        $schedule->command(NotifyShiftPlanRequestDeadlineReached::class)->dailyAt('07:15')->runInBackground();
        $schedule->command(DeleteExpiredNotificationsForAllCommand::class)->everyFiveMinutes()->runInBackground();
        // Zusammenfassungen: täglich um 9 Uhr, Wochentage je Häufigkeit (NotificationFrequencyEnum::isDueOn)
        $schedule->command(SendNotificationsEmailSummariesCommand::class)->dailyAt('9:00')
            // Sperre nur 2 h statt 24 h: ein abgebrochener Lauf darf den nächsten Tag nicht blockieren
            ->withoutOverlapping(120)
            ->onOneServer();
        // BI-Exportdateien bleiben für Re-Downloads liegen und werden nach 24 h entfernt
        $schedule->command(CleanupBiExportsCommand::class)->dailyAt('03:30')->runInBackground();
        $schedule->command(CleanupExportPdfsCommand::class)->dailyAt('03:40')->runInBackground();
        // Papierkorb: nach 30 Tagen endgültig löschen (so kündigt es die Papierkorb-Seite an) —
        // über dieselben Wege wie "Endgültig löschen", nicht per Modell-Pruning
        $schedule->command(PurgeTrashCommand::class)->dailyAt('03:15')->withoutOverlapping(120)->runInBackground();
        $schedule->command(CalculateDailyWorkingHoursOfUsers::class)
            ->dailyAt('23:59')
            // kurze Sperre: ein abgebrochener Lauf darf den Lauf am Folgetag nicht blockieren
            ->withoutOverlapping(120)
            ->onOneServer()
            ->runInBackground();
        // DP-18: spielzeitbezogene Kennzahlen nach der Arbeitszeitberechnung tracken (Tag ist dann abgeschlossen)
        $schedule->command(TrackShiftKpisCommand::class)->dailyAt('00:30')->runInBackground();
        // DP-18 Stufe 2: überfällige Überstunden als auszuzahlend markieren
        $schedule->command(MarkPayableOvertimeCommand::class)->dailyAt('00:45')->runInBackground();
        $schedule->command(ImportHolidaysCommand::class)->yearly()->runInBackground();
        // KI-Session-Tokens leben 15 Minuten und erzeugen bei aktiver Nutzung viele Zeilen in
        // oauth_access_tokens; ohne Purge bleiben abgelaufene und widerrufene Tokens dort liegen.
        // Eigener Befehl statt passport:purge: verlängerte Tokens (PASSPORT_EXTENDED_TOKENS) bleiben bis zur Deadline.
        $schedule->command(PurgeOauthTokensCommand::class)->dailyAt('02:30')->runInBackground();
        // KI-Chatverläufe nach der Aufbewahrungsfrist des Hauses (0 = unbegrenzt)
        $schedule->command('ai:purge-transcripts')->dailyAt('02:45')->runInBackground();

        // Bestaetigungsfrist einer KI-Aktion sind 10 Minuten (config ai.action_ttl_minutes);
        // stuendlich reicht, weil abgelaufene Aktionen ohnehin bei jeder Pruefung durchfallen.
        $schedule->command('ai:expire-actions')->hourly()->runInBackground();
        // core-ai-event-stats-exports: abgelaufene PDF-Exporte der KI-Bar
        $schedule->command('ai:purge-exports')->dailyAt('03:10')->runInBackground();
        $schedule->command(CreateMoneySourceExpirationReminderNotificationsCommand::class)
            ->dailyAt('01:00')
            ->runInBackground();
        $schedule->command(RemoveExpiredInvitationsCommand::class)->dailyAt('01:00')->runInBackground();
        $schedule->command(CleanupCrmImportFilesCommand::class)->dailyAt('02:00')->runInBackground();
        $schedule->command(PruneInventoryShopRequestsCommand::class)->dailyAt('02:15')->runInBackground();
        $schedule->command(SendRentalCustomerRemindersCommand::class)->dailyAt('08:30')->runInBackground();
        $schedule->command(CancelUnclaimedRentalReservationsCommand::class)->dailyAt('06:30')->runInBackground();
        $schedule->command(RemoveDatabaseNotificationsCommand::class)
            ->dailyAt('01:00')
            ->runInBackground();
        $schedule->command(CleanupExpiredLoginTokensCommand::class)
            ->dailyAt('03:00')
            ->runInBackground();
        $schedule->command(SendExternalAccessExpiryRemindersCommand::class)
            ->dailyAt('07:30')
            ->runInBackground();

        // ShiftRule validation - alle 5 Minuten für die nächsten 14 Tage
        $schedule->command('shift-rules:validate --days=14')
            ->everyFiveMinutes()
            // kurze Sperre: ein abgebrochener Lauf (Deploy, Neustart) blockiert sonst 24 Stunden lang
            ->withoutOverlapping(15)
            ->runInBackground();

        if (config('backup.enabled')) {
            $schedule->command(BackupCommand::class)->dailyAt('01:00')->runInBackground();
            $schedule->command(CleanupCommand::class)->dailyAt('00:30')->runInBackground();
        }

        if (config('services.sage.enabled')) {
            $sageApiSettingsService = app(SageApiSettingsService::class);
            $sageApiSettings = $sageApiSettingsService->getFirst();
            if (!is_null($sageApiSettings) && $sageApiSettings->enabled) {
                $schedule->command(ImportSage100ApiDataCommand::class)
                    ->dailyAt($sageApiSettings->fetchTime ?? '08:00')
                    ->runInBackground();
            }
        }
        $schedule->command(SyncExternalUsersCommand::class)
            ->everyThirtyMinutes()
            ->withoutOverlapping(180)
            ->onOneServer()
            ->runInBackground();
        $schedule->job(new SyncTicketingCustomersJob())
            ->dailyAt('02:30')
            ->when(static fn (): bool => app(TicketingConnectionService::class)->isActive())
            ->onOneServer();
    }

    /**
     * @throws ReflectionException
     */
    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');
        $this->load(dirname(__DIR__, 2) . '/artwork/Core/Console/Commands', true);
        $this->load(dirname(__DIR__, 2) . '/artwork/Modules/Shift/Console/Commands', true);
        $this->load(dirname(__DIR__, 2) . '/artwork/Modules/Workflow/Console/Commands', true);
        $this->load(dirname(__DIR__, 2) . '/artwork/Modules/Crm/Console/Commands', true);
        $this->load(dirname(__DIR__, 2) . '/artwork/Modules/Budget/Console/Commands', true);
        $this->load(dirname(__DIR__, 2) . '/artwork/Modules/Change/Console/Commands', true);
        $this->load(dirname(__DIR__, 2) . '/artwork/Modules/ExternalAccess/Console/Commands', true);
        $this->load(dirname(__DIR__, 2) . '/artwork/Modules/ExternalUserManagement/Console/Commands', true);
        $this->load(dirname(__DIR__, 2) . '/artwork/Modules/Inventory/Console/Commands', true);
        $this->load(dirname(__DIR__, 2) . '/artwork/Modules/Webhook/Console/Commands', true);
        $this->load(dirname(__DIR__, 2) . '/artwork/Modules/AiAssistant/Console/Commands', true);

        require base_path('routes/console.php');
    }

    /**
     * @throws ReflectionException
     */
    protected function load($paths, bool $fromArtworkCore = false): void
    {
        $paths = array_unique(Arr::wrap($paths));

        $paths = array_filter($paths, function ($path) {
            return is_dir($path);
        });

        if (empty($paths)) {
            return;
        }

        if (!$fromArtworkCore) {
            $namespace = $this->app->getNamespace();
        } else {
            $namespace = 'Artwork\\';
        }

        foreach (Finder::create()->in($paths)->files() as $file) {
            $command = $this->commandClassFromFile($file, $namespace, $fromArtworkCore);

            if (
                is_subclass_of($command, Command::class) &&
                !(new ReflectionClass($command))->isAbstract()
            ) {
                Artisan::starting(function ($artisan) use ($command): void {
                    $artisan->resolve($command);
                });
            }
        }
    }

    protected function commandClassFromFile(SplFileInfo $file, string $namespace, bool $fromArtworkCore = false): string
    {
        if (!$fromArtworkCore) {
            return $namespace . str_replace(
                ['/', '.php'],
                ['\\', ''],
                Str::after($file->getRealPath(), realpath(app_path()) . DIRECTORY_SEPARATOR)
            );
        }

        return str_replace(
            'artwork\\',
            '',
            $namespace . str_replace(
                ['/', '.php'],
                ['\\', ''],
                Str::after(
                    $file->getRealPath(),
                    str_replace('app/', '', realpath(app_path()) . DIRECTORY_SEPARATOR)
                )
            )
        );
    }
}
