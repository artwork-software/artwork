<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Der Schalter „Originale behalten“ entfällt: Artikelbilder werden immer optimiert. Umgebungen, die ihn
 * schon angelegt hatten, verlieren die Einstellungszeile.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::table('settings')
            ->where('group', 'general')
            ->where('name', 'inventory_article_image_keep_original')
            ->delete();
    }

    public function down(): void
    {
    }
};
