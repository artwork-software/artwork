<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Von Hand gesetzter Verleihpreis eines Artikels; null = Preis aus den Eigenschaften.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_articles', function (Blueprint $table): void {
            $table->decimal('price_override', 10, 2)->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_articles', function (Blueprint $table): void {
            $table->dropColumn('price_override');
        });
    }
};
