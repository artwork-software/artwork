<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dateigroesse je KI-Export, damit Kontingente je Person und insgesamt ohne Plattenzugriff
 * gerechnet werden koennen. Altbestand zaehlt mit 0 und verfaellt ohnehin nach wenigen Tagen.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('ai_exports', 'size_bytes')) {
            return;
        }

        Schema::table('ai_exports', function (Blueprint $table): void {
            $table->unsignedBigInteger('size_bytes')->default(0)->after('row_count');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('ai_exports', 'size_bytes')) {
            return;
        }

        Schema::table('ai_exports', function (Blueprint $table): void {
            $table->dropColumn('size_bytes');
        });
    }
};
