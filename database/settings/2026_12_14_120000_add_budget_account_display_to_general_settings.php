<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Anzeige von Sachkonto und Kostenstelle im Budget: both (Nummer – Name), number oder name
        $this->migrator->add('general.budget_account_display', 'both');
    }

    public function down(): void
    {
        $this->migrator->delete('general.budget_account_display');
    }
};
