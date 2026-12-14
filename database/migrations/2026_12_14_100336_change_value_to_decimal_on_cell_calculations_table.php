<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kalkulationsposten waren ganzzahlig gespeichert, Nachkommastellen gingen beim Speichern verloren
     * (2000,50 wurde zu 2001). Bestehende Werte bleiben unverändert erhalten.
     */
    public function up(): void
    {
        Schema::table('cell_calculations', function (Blueprint $table): void {
            $table->decimal('value', 15, 2)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('cell_calculations', function (Blueprint $table): void {
            $table->bigInteger('value')->nullable()->default(null)->change();
        });
    }
};
