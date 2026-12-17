<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Die Anzeige von Sachkonto und Kostenstelle wählt jede Person selbst (users.budget_account_display)
        $this->migrator->deleteIfExists('general.budget_account_display');
    }

    public function down(): void
    {
        $this->migrator->add('general.budget_account_display', 'both');
    }
};
