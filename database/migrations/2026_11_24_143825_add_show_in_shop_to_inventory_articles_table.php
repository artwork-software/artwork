<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Einzelne Artikel aus dem öffentlichen Shop nehmen (in Reparatur, nie im Verleih), obwohl ihre
 * Kategorie freigegeben ist. Standard an: die Freigabe der Kategorie gilt wie bisher.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_articles', function (Blueprint $table): void {
            $table->boolean('show_in_shop')->default(true)->after('price_override');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_articles', function (Blueprint $table): void {
            $table->dropColumn('show_in_shop');
        });
    }
};
