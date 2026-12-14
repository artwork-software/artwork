<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration {
    public function up(): void
    {
        $this->migrator->add('inventory_lending.shop_enabled', false);
        $this->migrator->add('inventory_lending.shop_primary_color', '#222831');
        $this->migrator->add('inventory_lending.shop_secondary_color', '#276293');
        $this->migrator->add('inventory_lending.shop_font', 'default');
        $this->migrator->add('inventory_lending.shop_title', '');
        $this->migrator->add('inventory_lending.shop_intro_text', '');
    }

    public function down(): void
    {
        $this->migrator->delete('inventory_lending.shop_enabled');
        $this->migrator->delete('inventory_lending.shop_primary_color');
        $this->migrator->delete('inventory_lending.shop_secondary_color');
        $this->migrator->delete('inventory_lending.shop_font');
        $this->migrator->delete('inventory_lending.shop_title');
        $this->migrator->delete('inventory_lending.shop_intro_text');
    }
};
