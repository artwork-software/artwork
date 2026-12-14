<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Preise je Antwort einer Eigenschaft mit festen Antworten (Auswahlbox, Checkbox):
 * Liste aus { value, type: amount|percent, amount }.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_article_properties', function (Blueprint $table): void {
            $table->json('value_prices')->nullable()->after('select_values');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_article_properties', function (Blueprint $table): void {
            $table->dropColumn('value_prices');
        });
    }
};
