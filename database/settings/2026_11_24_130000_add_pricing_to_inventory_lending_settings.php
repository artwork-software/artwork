<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration {
    public function up(): void
    {
        $this->migrator->add('inventory_lending.pricing_enabled', false);
        $this->migrator->add('inventory_lending.price_mode', 'flat');
        $this->migrator->add('inventory_lending.discount_templates', []);
    }

    public function down(): void
    {
        $this->migrator->delete('inventory_lending.pricing_enabled');
        $this->migrator->delete('inventory_lending.price_mode');
        $this->migrator->delete('inventory_lending.discount_templates');
    }
};
