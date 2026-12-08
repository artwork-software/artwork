<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Einrückung vom linken Seitenrand im Drucklayout (Millimeter, zusätzlich zum Grundabstand).
     * 0 = Darstellung wie bisher.
     */
    public function up(): void
    {
        if (Schema::hasColumn('project_print_layouts', 'page_margin_left_mm')) {
            return;
        }

        Schema::table('project_print_layouts', function (Blueprint $table): void {
            $table->unsignedSmallInteger('page_margin_left_mm')->default(0)->after('columns_body');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('project_print_layouts', 'page_margin_left_mm')) {
            return;
        }

        Schema::table('project_print_layouts', function (Blueprint $table): void {
            $table->dropColumn('page_margin_left_mm');
        });
    }
};
