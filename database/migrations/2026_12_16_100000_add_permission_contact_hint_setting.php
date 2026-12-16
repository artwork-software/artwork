<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ansprechweg bei fehlenden Rechten (Tooleinstellungen > Kommunikation & Rechtliches). Leer heißt:
 * Ablehnungsmeldungen verweisen allgemein auf Personen mit Admin-Rechten.
 */
return new class extends Migration {
    public function up(): void
    {
        $exists = DB::table('settings')
            ->where('group', 'general')
            ->where('name', 'permission_contact_hint')
            ->exists();

        if (!$exists) {
            DB::table('settings')->insert([
                'group' => 'general',
                'name' => 'permission_contact_hint',
                'locked' => false,
                'payload' => json_encode(''),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')
            ->where('group', 'general')
            ->where('name', 'permission_contact_hint')
            ->delete();
    }
};
