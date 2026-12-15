<?php

namespace Artwork\Core\Console\Commands;

use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Freelancer\Models\Freelancer;
use Artwork\Modules\Holidays\Seeder\SwissCantoneSeeder;
use Artwork\Modules\ServiceProvider\Models\ServiceProvider;
use Artwork\Modules\Inventory\Models\InventoryArticleStatus;
use Artwork\Modules\ArtistResidency\Enums\TypOfRoom;
use Artwork\Modules\Notification\Services\NotificationSettingService;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Services\ProjectManagementBuilderService;
use Artwork\Modules\Sage100\Helpers\PermissionUpdater;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\Shift\Seeders\ConsolidateShiftsSeeder;
use Artwork\Modules\User\Enums\UserFilterTypes;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Services\UserService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;

class UpdateArtwork extends Command
{
    protected $signature = 'artwork:update';
    protected $description = 'Updates Artwork core data and modules';

    public function __construct(
        private readonly ProjectManagementBuilderService $projectManagementBuilderService,
        private readonly SwissCantoneSeeder $swissCantoneSeeder,
        private readonly ConsolidateShiftsSeeder $consolidateShiftsSeeder,
        private readonly PermissionUpdater $sagePermissionUpdater,
        private readonly UserService $userService,
    ) {
        parent::__construct();
    }

    public function handle(): void
    {
        $this->info('--- Starting Artwork Update ---');

        $this->updateProjectManagementBuilder();
        $this->updatePermissions();
        $this->addNewComponents();
        $this->updateShiftQualificationIcons();
        $this->updateNotificationSettings();
        $this->addProjectGroupColumn();
        $this->updateServiceProviderContacts();
        $this->addInventoryArticleStatus();
        $this->addInventoryArticleProperties();
        $this->addInventoryArticlePlanFilter();
        $this->setupPassport();
        $this->removeOldCalendarComponent();
        $this->migrateFilterToNewFilterStructure();
        $this->addOrderInInventoryStatus();
        $this->cleanupDuplicateRoomTypes();
        $this->addRoomTypes();
        $this->addSwissCantons();
        $this->createBasicProductBaskets();
        $this->initializeMissingAccountDefaults();
        $this->remapShiftEventProjectRelations();
        $this->updateSpecialComponentsSidebarEnabled();
        $this->migrateShiftsWorkers();
        $this->updateSagePermissions();
        $this->migrateToCrm();
        $this->syncCrmContacts();
        $this->cleanupFalseConflicts();
        $this->repairSageCollectiveBookings();
        $this->migrateChangesHistoryToActivityLog();
        $this->backfillShiftPlanRequestShifts();
        $this->backfillShiftWorkerAssignedBy();
        $this->generateInventoryArticleThumbnails();
        $this->optimizeInventoryArticleImages();
        $this->syncInventoryCategoryProperties();
        $this->movePublicFilesToPrivateDisk();
        $this->warnAboutSynchronousQueue();

        $this->info('--- Artwork Update Finished ---');
    }

    /**
     * Bei QUEUE_CONNECTION=sync werden Webhooks im Request-Zyklus zugestellt: kein Retry, kein Backoff,
     * und ein langsamer Empfänger blockiert die auslösende Aktion in der Oberfläche.
     */
    private function warnAboutSynchronousQueue(): void
    {
        if (config('queue.default') !== 'sync' || !Schema::hasTable('webhook_endpoints')) {
            return;
        }

        if (DB::table('webhook_endpoints')->where('is_active', true)->doesntExist()) {
            return;
        }

        $this->section('Queue Check');
        $this->warn(
            'QUEUE_CONNECTION is "sync" but active webhook endpoints exist. Webhooks will be delivered '
            . 'synchronously without retries. Set QUEUE_CONNECTION to a real driver (e.g. "database" or '
            . '"redis") and make sure a worker consumes the "webhooks" queue.'
        );
    }

    private function movePublicFilesToPrivateDisk(): void
    {
        $this->section('Move public files to private disk');

        // Ein unerwarteter Fehler darf das Update nicht abbrechen; bis zum nächsten Lauf greift der public-Fallback.
        try {
            $this->call('artwork:security:move-public-files');
        } catch (\Throwable $exception) {
            $this->warn(
                'Moving public files failed and will be retried on the next update: ' . $exception->getMessage()
            );
        }
    }

    private function syncInventoryCategoryProperties(): void
    {
        $this->section('Inventory Category Properties');
        // Idempotent: trägt Artikeln nur die Felder nach, die ihnen laut Kategorie-Schema fehlen.
        // Ein unerwarteter Fehler darf das Update nicht abbrechen; der nächste Lauf holt den Abgleich nach.
        try {
            $this->call('artwork:inventory:sync-category-properties');
        } catch (\Throwable $exception) {
            $this->warn(
                'Syncing inventory category properties failed and will be retried on the next update: '
                . $exception->getMessage()
            );
        }
    }

    private function generateInventoryArticleThumbnails(): void
    {
        $this->section('Inventory Article Image Thumbnails');
        // Der Altbestand wird pro Umgebung nur einmal verarbeitet; neue Uploads nutzen Queue-Jobs.
        $this->call('artwork:generate-inventory-article-thumbnails', ['--once' => true]);
    }

    private function optimizeInventoryArticleImages(): void
    {
        $this->section('Inventory Article Image Optimization');
        // Startet den Hintergrundlauf für noch nicht optimierte Bilder; ohne offene Bilder passiert nichts.
        // Ein unerwarteter Fehler darf das Update nicht abbrechen; der nächste Lauf startet ihn erneut.
        try {
            $this->call('artwork:inventory:optimize-article-images');
        } catch (\Throwable $exception) {
            $this->warn(
                'Starting the inventory article image optimization failed and will be retried on the next update: '
                . $exception->getMessage()
            );
        }
    }

    private function backfillShiftPlanRequestShifts(): void
    {
        $this->section('Shift Plan Request Backfill');
        // Einmaliger Reparatur-Lauf für Anfragen, die unter dem alten Auswahl-Bug erstellt wurden.
        // --once stellt sicher, dass der Lauf nur einmal pro Umgebung erfolgt (nicht bei jedem Deploy).
        $this->call('shift-plan-requests:backfill', ['--once' => true]);
    }

    private function backfillShiftWorkerAssignedBy(): void
    {
        $this->section('Shift Worker Assigned-By Backfill');
        // Trägt Zuweisende aus dem Schichtverlauf nach, damit Konflikthinweise nicht
        // ersatzweise den Festschreibenden als einteilende Person nennen.
        $this->call('artwork:shift-workers:backfill-assigned-by', ['--once' => true]);
    }

    private function migrateChangesHistoryToActivityLog(): void
    {
        $this->section('Changes History → Activity Log');
        $this->call('changes:migrate-to-activity-log');
    }

    private function updateProjectManagementBuilder(): void
    {
        $this->section('Project Management Builder');
        if ($this->projectManagementBuilderService->getProjectManagementBuilder()->isEmpty()) {
            $this->call('db:seed', ['--class' => 'ProjectManagementBuilderSeed' , '--force' => true]);
            $this->info('Seed executed');
        } else {
            $this->info('Already seeded');
        }
    }

    private function updatePermissions(): void
    {
        $this->section('Permissions');
        $this->call('artwork:update-permissions');
        // Rechte-Katalog: Stufenleiter-Implikationen und Rollenbilder-Presets (idempotent)
        $this->call('db:seed', ['--class' => 'PermissionPresetSeeder', '--force' => true]);
        $this->call('artwork:permissions:apply-implications');
    }

    private function addNewComponents(): void
    {
        $this->section('New Components');
        $this->call('artwork:add-new-components');
        $this->call('artwork:add-bi-event-type-tags');
        $this->call('artwork:add-bi-export-presets');
        $this->call('artwork:add-bi-audience-categories');
    }

    private function updateShiftQualificationIcons(): void
    {
        $this->section('Shift Qualification Icons');
        $this->call('db:seed', ['--class' => 'ShiftQualificationIconsSeeder', '--force' => true]);
    }

    private function updateNotificationSettings(): void
    {
        $this->section('Notification Settings');

        // Gruppe/Texte aus dem Enum nachziehen (Sammelmail liest group_type), dann nur fehlende
        // Einstellungen ergänzen (auch für neue Typen) – Nutzerwahl wird nie überschrieben
        app(NotificationSettingService::class)->syncTypeMetadata();
        $created = app(NotificationSettingService::class)->ensureDefaultsForAllUsers();
        $this->info(sprintf('%d notification setting(s) added', $created));
    }

    private function addProjectGroupColumn(): void
    {
        $this->section('Project Group Column');
        $this->call('db:seed', ['--class' => 'UpdateOrCreateProjectRelevantColumn', '--force' => true]);
    }

    private function updateServiceProviderContacts(): void
    {
        $this->section('Service Provider Contacts');
        $this->call('artwork:update-service-provider-contacts');
    }

    /**
     * Inventar-Status nur bei leerer Tabelle (Erstinstallation) anlegen. Der Seeder arbeitet mit
     * updateOrCreate über den Namen: bei jedem Update ausgeführt, setzte er Reihenfolge, Farbe und
     * default-Flag zurück und legte einen umbenannten Status (z. B. „Einsatzbereit“) als
     * Phantom-Status neu an.
     */
    private function addInventoryArticleStatus(): void
    {
        $this->section('Inventory Article Status');

        if (InventoryArticleStatus::query()->exists()) {
            $this->info('Inventory article statuses already exist, skipping seeder.');

            return;
        }

        $this->call('db:seed', ['--class' => 'InventoryArticleStatusSeeder', '--force' => true]);
    }

    private function addInventoryArticleProperties(): void
    {
        $this->section('Inventory Article Properties');
        $this->call('db:seed', ['--class' => 'InventoryArticlePropertiesSeeder', '--force' => true]);
    }

    private function addInventoryArticlePlanFilter(): void
    {
        $this->section('Inventory Article Plan Filter');
        User::doesntHave('inventoryArticlePlanFilter')->each(function (User $user): void {
            $user->inventoryArticlePlanFilter()->create([
                'start_date' => now(),
                'end_date' => now()->addMonth(),
            ]);
        });
    }

    private function setupPassport(): void
    {
        $this->section('Passport Setup');

        if (!is_readable(Passport::keyPath('oauth-public.key'))) {
            $this->call('passport:keys', ['--force' => true]);
        }

        if (DB::table('oauth_clients')->count() === 0) {
            $provider = config('auth.providers.users') ? 'users' : null;

            $this->call('passport:client', [
                '--personal' => true,
                '--name' => config('app.name') . ' Personal Access Client'
            ]);

            $this->call('passport:client', [
                '--password' => true,
                '--name' => config('app.name') . ' Password Grant Client',
                '--provider' => $provider,
            ]);
        }
    }

    private function removeOldCalendarComponent(): void
    {
        $this->section('Calendar Component Removal');

        $calendar = Component::where('type', ProjectTabComponentEnum::CALENDAR->value)->first();
        if (!$calendar) {
            $this->info('No calendar component found.');
            return;
        }

        $calendar->users()->detach();
        $calendar->departments()->detach();
        $calendar->sidebarTabComponent()?->delete();
        $calendar->tabComponent()?->delete();
        $calendar->projectValue()?->delete();
        $calendar->componentInDisclosures()?->delete();
        $calendar->componentInPrintLayouts()?->delete();
        $calendar->delete();

        $this->info('Old calendar component has been removed.');
    }

    private function section(string $title): void
    {
        $this->info(str_repeat('-', 60));
        $this->info("[$title]");
    }

    private function migrateFilterToNewFilterStructure(): void
    {
        $this->section('Filter Migration');

        User::with(['calendar_filter', 'shift_calendar_filter'])->chunk(100, function ($users): void {
            foreach ($users as $user) {
                // Calendar + Planning Filter aus calendar_filter oder Fallback
                if ($user->calendar_filter) {
                    $this->migrateUserFilter($user, 'calendar_filter', 'calendar_filter', $this->calendarFields());
                    $this->migrateUserFilter($user, 'calendar_filter', 'planning_filter', $this->calendarFields());
                    $user->calendar_filter->delete();
                } else {
                    $this->setFallbackFilter($user, ['calendar_filter', 'planning_filter']);
                }

                // Shift Filter aus shift_calendar_filter oder Fallback
                if ($user->shift_calendar_filter) {
                    $this->migrateUserFilter($user, 'shift_calendar_filter', 'shift_filter', [
                        'start_date', 'end_date', 'event_types', 'rooms'
                    ], [
                        'craft_ids' => $user->show_crafts,
                    ]);
                    $user->shift_calendar_filter->delete();
                } else {
                    $this->setFallbackFilter($user, ['shift_filter']);
                }
            }
        });
    }

    /**
     * Die Status selbst legt addInventoryArticleStatus() nur bei leerer Tabelle an. Hier wird
     * lediglich sichergestellt, dass genau ein Status das default-Flag trägt – frühere Updates
     * haben über den Seeder (updateOrCreate per Name) einen zweiten Standard-Status angelegt.
     */
    private function addOrderInInventoryStatus(): void
    {
        $this->section('Add Order in Inventory Status');
        $this->ensureSingleDefaultInventoryStatus();
    }

    /**
     * Genau ein Status trägt das default-Flag (er bestimmt die verfügbare Menge). Frühere Updates
     * konnten einen zweiten anlegen; dann gewinnt der älteste. Fehlt er, wird „Einsatzbereit“
     * (bzw. der erste Status) Standard.
     */
    private function ensureSingleDefaultInventoryStatus(): void
    {
        $defaults = InventoryArticleStatus::query()->where('default', true)->orderBy('id')->get();

        if ($defaults->isEmpty()) {
            $fallback = InventoryArticleStatus::query()->where('name', 'Einsatzbereit')->first()
                ?? InventoryArticleStatus::query()->orderBy('order')->orderBy('id')->first();
            $fallback?->forceFill(['default' => true])->save();

            return;
        }

        $defaults->slice(1)->each(
            static fn (InventoryArticleStatus $status) => $status->forceFill(['default' => false])->save()
        );
    }

    /**
     * Migriert einen Filter mit optionalen Extra-Werten.
     */
    private function migrateUserFilter(
        User $user,
        string $relation,
        string $filterType,
        array $fields,
        array $extra = []
    ): void {
        $filter = $user->$relation;

        if (!$filter) {
            return;
        }

        // Nur erstellen, wenn noch nicht vorhanden
        if ($user->userFilters()->where('filter_type', $filterType)->exists()) {
            return;
        }

        $data = collect($fields)->mapWithKeys(fn($field) => [
            $this->convertFieldName($field) =>
                $filter->$field ?? (
                    $field === 'start_date' ? now() : (
                        $field === 'end_date' ? now()->addMonth() : null
                    )
                ),
        ])->merge($extra)->toArray();

        $user->userFilters()->create(array_merge(['filter_type' => $filterType], $data));
    }

    /**
     * Fallback bei fehlenden alten Filtern.
     */
    private function setFallbackFilter(User $user, array $types): void
    {
        foreach ($types as $type) {
            $user->userFilters()->firstOrCreate(
                ['filter_type' => $type],
                [
                    'start_date' => now(),
                    'end_date' => now()->addMonth(),
                ]
            );
        }
    }

    /**
     * Mappt Calendar-Filter-Felder.
     * @return array<string>
     */
    private function calendarFields(): array
    {
        return [
            'start_date', 'end_date', 'event_types', 'rooms',
            'areas', 'room_attributes', 'room_categories', 'event_properties',
        ];
    }

    /**
     * Wandelt interne Felder zu DB-Feldern um.
     */
    private function convertFieldName(string $field): string
    {
        return match ($field) {
            'event_types' => 'event_type_ids',
            'rooms' => 'room_ids',
            'areas' => 'area_ids',
            'room_attributes' => 'room_attribute_ids',
            'room_categories' => 'room_category_ids',
            'event_properties' => 'event_property_ids',
            default => $field,
        };
    }
    /**
     * Wandelt interne Felder zu DB-Feldern um.
     */
    private function cleanupDuplicateRoomTypes(): void
    {
        $this->section('Cleanup Duplicate Room Types');
        $this->call('artwork:cleanup-duplicate-room-types');
    }

    private function addRoomTypes(): void
    {
        $this->section('Adding Room Types');

        if (\Artwork\Modules\Accommodation\Models\AccommodationRoomType::exists()) {
            $this->info('Room types already exist, skipping.');
            return;
        }

        $roomTypes = TypOfRoom::cases();

        foreach ($roomTypes as $roomType) {
            \Artwork\Modules\Accommodation\Models\AccommodationRoomType::create([
                'name' => $roomType->value,
            ]);
        }
    }

    private function addSwissCantons(): void
    {
        $this->section('Seeding swiss cantons');

        $this->swissCantoneSeeder->seed();
    }

    private function migrateShiftsWorkers(): void
    {
        $this->section('Consolidating shifts workers');
        $this->consolidateShiftsSeeder->seed();
    }

    private function createBasicProductBaskets(): void
    {
        $this->section('Creating Basic Product Baskets');

        $users = User::all();

        foreach ($users as $user) {
            $user->productBasket()->updateOrCreate([
                'name' => 'Standard',
            ], [
                'name' => 'Standard',
            ]);
        }
    }

    /**
     * Per SSO/LDAP angelegte Konten bekamen früher weder Kalendereinstellungen noch
     * Zeitraumfilter oder Benachrichtigungseinstellungen (Projekt-Kalendertab → 500,
     * keine Mails). Fehlendes wird hier nachgezogen; Vorhandenes bleibt unverändert.
     */
    private function initializeMissingAccountDefaults(): void
    {
        $this->section('Initializing missing account defaults');

        $users = User::query()
            ->whereDoesntHave('calendar_settings')
            ->orWhereDoesntHave('userFilters', function ($query): void {
                $query->where('filter_type', UserFilterTypes::CALENDAR_FILTER->value);
            })
            ->get();

        foreach ($users as $user) {
            $this->userService->initializeAccountDefaults($user);
        }

        $this->info(sprintf('%d account(s) completed', $users->count()));
    }

    private function remapShiftEventProjectRelations(): void
    {
        $this->section('Remapping Shift Event Project Relations');

        $shifts = Shift::with(['event', 'event.project'])->whereNull('room_id')->whereNotNull('event_id')->get();

        /** @var Shift $shift */
        foreach ($shifts as $shift) {
            // get project id form event and save it in shift->project_id, set event_id to null
            if ($shift->event && $shift->event->project) {
                $shift->update([
                    'project_id' => $shift->event->project->id,
                    'room_id' => $shift->event->room_id,
                    'event_id' => null,
                ]);
                $this->info("Shift ID {$shift->id} remapped to Project ID {$shift->project_id}");
            }

            // remove all users assigned to shift event
            $shift->serviceProvider()->detach();
            $shift->users()->detach();
            $shift->freelancer()->detach();

            // detach qualifications from shift event
            $shift->shiftsQualifications()->delete();
        }
    }

    private function updateSpecialComponentsSidebarEnabled(): void
    {
        $this->section('Update Special Components Sidebar Enabled');

        // Liste der Komponenten, die in der Sidebar erlaubt sein sollen
        $sidebarEnabledTypes = [
            ProjectTabComponentEnum::PROJECT_STATUS,
            ProjectTabComponentEnum::PROJECT_GROUP,
            ProjectTabComponentEnum::PROJECT_TEAM,
            ProjectTabComponentEnum::PROJECT_ATTRIBUTES,
            ProjectTabComponentEnum::RELEVANT_DATES_FOR_SHIFT_PLANNING,
            ProjectTabComponentEnum::SHIFT_CONTACT_PERSONS,
            ProjectTabComponentEnum::GENERAL_SHIFT_INFORMATION,
            ProjectTabComponentEnum::PROJECT_BUDGET_DEADLINE,
            ProjectTabComponentEnum::PROJECT_TITLE,
            ProjectTabComponentEnum::BUDGET_INFORMATIONS,
            ProjectTabComponentEnum::GROUP_PROJECT_DISPLAY,
            ProjectTabComponentEnum::ARTIST_NAME_DISPLAY,
        ];

        foreach ($sidebarEnabledTypes as $type) {
            $updated = Component::where('type', $type->value)
                ->where('special', true)
                ->update(['sidebar_enabled' => true]);

            if ($updated > 0) {
                $this->info("✓ {$type->value} - sidebar_enabled set to true");
            }
        }

        $this->info('Special components sidebar settings updated');
    }

    private function updateSagePermissions(): void
    {
        $this->section('Sage Permissions Split');

        $this->sagePermissionUpdater->seed();
    }

    private function migrateToCrm(): void
    {
        $this->section('CRM Migration');

        if (CrmContactType::where('is_system', true)->exists()) {
            $this->info('CRM migration already performed, skipping.');
            return;
        }

        $this->call('artwork:migrate-to-crm');
    }

    /**
     * Löst Sammelbuchungen älterer Importe in ihre Einzelbuchungen auf und bestimmt Soll/Haben der
     * Sage-Buchungen über die Kontenpflege. Ein Fehler darf das Update nicht abbrechen; der Lauf kann
     * beliebig oft wiederholt werden.
     */
    private function repairSageCollectiveBookings(): void
    {
        if (!Schema::hasTable('sage_assigned_data') || !Schema::hasTable('sage_not_assigned_data')) {
            return;
        }

        $this->section('Repair Sage collective bookings');

        try {
            $this->call('artwork:repair-sage-collective-bookings');
        } catch (\Throwable $exception) {
            $this->warn('Repairing Sage collective bookings failed: ' . $exception->getMessage());
        }
    }

    private function cleanupFalseConflicts(): void
    {
        $this->section('Cleanup False Conflicts');
        $this->call('artwork:cleanup-false-conflicts');
    }

    /**
     * Backfill crm_contact_id on entities and create missing CRM contacts.
     */
    private function syncCrmContacts(): void
    {
        $this->section('CRM Contact Sync');

        $entityClasses = [
            Freelancer::class,
            ServiceProvider::class,
            User::class,
        ];

        foreach ($entityClasses as $class) {
            $table = (new $class())->getTable();

            $morphClass = (new $class())->getMorphClass();

            // Bulk-update: backfill crm_contact_id where non-deleted CRM contact exists via entity_type/entity_id
            $updated = DB::table($table)
                ->whereNull('crm_contact_id')
                ->whereExists(function ($query) use ($table, $morphClass): void {
                    $query->select(DB::raw(1))
                        ->from('crm_contacts')
                        ->where('crm_contacts.entity_type', $morphClass)
                        ->whereNull('crm_contacts.deleted_at')
                        ->whereColumn('crm_contacts.entity_id', "$table.id");
                })
                ->update([
                    'crm_contact_id' => DB::raw(
                        '(SELECT crm_contacts.id FROM crm_contacts ' .
                        'WHERE crm_contacts.entity_type = ' . DB::getPdo()->quote($morphClass) .
                        " AND crm_contacts.entity_id = $table.id" .
                        ' AND crm_contacts.deleted_at IS NULL LIMIT 1)'
                    ),
                ]);

            if ($updated > 0) {
                $this->info("Backfilled $updated $table crm_contact_id(s).");
            }

            // Create CRM contacts for entities that have none at all
            $missing = $class::whereNull('crm_contact_id')
                ->whereNotExists(function ($query) use ($table, $morphClass): void {
                    $query->select(DB::raw(1))
                        ->from('crm_contacts')
                        ->where('crm_contacts.entity_type', $morphClass)
                        ->whereNull('crm_contacts.deleted_at')
                        ->whereColumn('crm_contacts.entity_id', "$table.id");
                })
                // Platzhalter „Deleted user“ ist keine echte Person und gehört nicht ins CRM
                ->when($class === User::class, fn ($query) => $query->excludeDeletedPlaceholder())
                ->get();

            foreach ($missing as $entity) {
                $entity->createCrmContact();
            }

            if ($missing->count() > 0) {
                $this->info("Created {$missing->count()} CRM contact(s) for $table.");
            }

            if ($updated === 0 && $missing->isEmpty()) {
                $this->info("$table: all synced.");
            }
        }
    }
}
