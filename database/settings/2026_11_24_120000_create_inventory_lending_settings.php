<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration {
    public function up(): void
    {
        $this->migrator->add('inventory_lending.identifier_types_enabled', []);
        $this->migrator->add('inventory_lending.identifier_default_content_mode', 'url');
        $this->migrator->add('inventory_lending.label_layout', []);
    }

    public function down(): void
    {
        $this->migrator->delete('inventory_lending.identifier_types_enabled');
        $this->migrator->delete('inventory_lending.identifier_default_content_mode');
        $this->migrator->delete('inventory_lending.label_layout');
    }
};
