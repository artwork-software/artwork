<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration {
    public function up(): void
    {
        $this->migrator->add('inventory_lending.rental_crm_address_property_id', null);
    }

    public function down(): void
    {
        $this->migrator->delete('inventory_lending.rental_crm_address_property_id');
    }
};
