<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schalter „Originale behalten“ für Artikelbilder (Inventar-Einstellungen). Standard an: Bilder bleiben,
 * wie sie hochgeladen wurden, bis das Haus das Verkleinern ausdrücklich einschaltet.
 */
return new class extends Migration {
    public function up(): void
    {
        $exists = DB::table('settings')
            ->where('group', 'general')
            ->where('name', 'inventory_article_image_keep_original')
            ->exists();

        if (!$exists) {
            DB::table('settings')->insert([
                'group' => 'general',
                'name' => 'inventory_article_image_keep_original',
                'locked' => false,
                'payload' => 'true',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')
            ->where('group', 'general')
            ->where('name', 'inventory_article_image_keep_original')
            ->delete();
    }
};
