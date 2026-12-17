<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration {
    public function up(): void
    {
        // Zusätzliche Kontaktarten für Aufenthalte; leer = wie bisher nur Künstler*innen
        $this->migrator->add('general.artist_residency_contact_type_ids', []);
    }

    public function down(): void
    {
        $this->migrator->delete('general.artist_residency_contact_type_ids');
    }
};
