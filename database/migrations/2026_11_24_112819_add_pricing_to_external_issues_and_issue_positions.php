<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Verleihpreise an der externen Ausgabe: Preisart und Rabatt für die ganze Ausgabe, je Position
 * Einzelpreis, Preisvorschlag zum Zeitpunkt des Speicherns und Rabatt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_issues', function (Blueprint $table): void {
            $table->string('price_mode', 16)->nullable()->after('material_value');
            $table->string('discount_name')->nullable()->after('price_mode');
            $table->string('discount_type', 16)->nullable()->after('discount_name');
            $table->decimal('discount_value', 10, 2)->nullable()->after('discount_type');
        });

        Schema::table('issuable_inventory_article', function (Blueprint $table): void {
            $table->decimal('unit_price', 10, 2)->nullable()->after('quantity');
            $table->decimal('suggested_unit_price', 10, 2)->nullable()->after('unit_price');
            $table->string('discount_name')->nullable()->after('suggested_unit_price');
            $table->string('discount_type', 16)->nullable()->after('discount_name');
            $table->decimal('discount_value', 10, 2)->nullable()->after('discount_type');
        });
    }

    public function down(): void
    {
        Schema::table('issuable_inventory_article', function (Blueprint $table): void {
            $table->dropColumn([
                'unit_price', 'suggested_unit_price', 'discount_name', 'discount_type', 'discount_value',
            ]);
        });

        Schema::table('external_issues', function (Blueprint $table): void {
            $table->dropColumn(['price_mode', 'discount_name', 'discount_type', 'discount_value']);
        });
    }
};
