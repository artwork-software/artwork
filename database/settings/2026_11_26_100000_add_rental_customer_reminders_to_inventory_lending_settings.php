<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration {
    public function up(): void
    {
        $this->migrator->add('inventory_lending.rental_customer_reminders', true);
    }

    public function down(): void
    {
        $this->migrator->delete('inventory_lending.rental_customer_reminders');
    }
};
