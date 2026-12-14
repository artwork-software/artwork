<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ansicht eines Artikelbilds (Vorderseite, Rückseite, Seite, Detail) für eine feste Reihenfolge im Shop.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_article_images', function (Blueprint $table): void {
            $table->string('role', 20)->nullable()->after('is_main_image');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_article_images', function (Blueprint $table): void {
            $table->dropColumn('role');
        });
    }
};
