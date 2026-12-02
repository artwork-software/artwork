<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('calendar.overnight_events_on_start_day_only', false);
        $this->migrator->add('calendar.overnight_events_until', '04:00');
    }

    public function down(): void
    {
        $this->migrator->delete('calendar.overnight_events_on_start_day_only');
        $this->migrator->delete('calendar.overnight_events_until');
    }
};
