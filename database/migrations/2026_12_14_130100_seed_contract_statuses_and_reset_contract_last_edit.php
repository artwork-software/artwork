<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Vorbelegte Statuswerte für Verträge und Dokumentenanfragen. Das Vertragsfeld „Stichtag“
     * (contracts.deadline_date) heißt jetzt „Letzte Bearbeitung“ und wird beim Hochladen einer Datei
     * gesetzt; die bisherigen Stichtage hatten eine andere Bedeutung und werden einmalig geleert.
     */
    public function up(): void
    {
        $now = now();
        foreach (['Gedruckt', 'Final', 'Unterschrieben'] as $name) {
            DB::table('contract_statuses')->insertOrIgnore([
                'name' => $name,
                'color' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('contracts')->whereNotNull('deadline_date')->update(['deadline_date' => null]);
    }

    public function down(): void
    {
        // Geleerte Stichtage lassen sich nicht wiederherstellen
    }
};
