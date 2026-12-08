<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('calendar.highlight_event_conflicts', true);
    }

    public function down(): void
    {
        $this->migrator->delete('calendar.highlight_event_conflicts');
    }
};
