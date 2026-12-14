<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration {
    public function up(): void
    {
        $this->migrator->add('inventory_lending.shop_request_note', '');
    }

    public function down(): void
    {
        $this->migrator->delete('inventory_lending.shop_request_note');
    }
};
