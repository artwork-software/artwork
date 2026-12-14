<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration {
    public function up(): void
    {
        $this->migrator->add('inventory_lending.shop_request_retention_days', 365);
    }

    public function down(): void
    {
        $this->migrator->delete('inventory_lending.shop_request_retention_days');
    }
};
