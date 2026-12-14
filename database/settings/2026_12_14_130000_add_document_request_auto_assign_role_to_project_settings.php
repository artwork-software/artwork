<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Projektrolle, deren einzige Inhaber*in neue Dokumentenanfragen des Projekts automatisch erhält
        $this->migrator->add('project.document_request_auto_assign_role_id', null);
    }

    public function down(): void
    {
        $this->migrator->delete('project.document_request_auto_assign_role_id');
    }
};
