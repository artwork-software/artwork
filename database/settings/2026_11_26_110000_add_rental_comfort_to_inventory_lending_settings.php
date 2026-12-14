<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration {
    public function up(): void
    {
        $this->migrator->add('inventory_lending.identifier_auto_generate', false);
        $this->migrator->add('inventory_lending.rental_crm_email_property_id', null);
        $this->migrator->add('inventory_lending.rental_crm_phone_property_id', null);
    }

    public function down(): void
    {
        $this->migrator->delete('inventory_lending.identifier_auto_generate');
        $this->migrator->delete('inventory_lending.rental_crm_email_property_id');
        $this->migrator->delete('inventory_lending.rental_crm_phone_property_id');
    }
};
