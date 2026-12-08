<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Erscheinungsbild des Drucklayouts (Farbe, Schrift, Stil der Blöcke, Seite). NULL = Standard.
     */
    public function up(): void
    {
        if (Schema::hasColumn('project_print_layouts', 'appearance')) {
            return;
        }

        Schema::table('project_print_layouts', function (Blueprint $table): void {
            $table->json('appearance')->nullable()->after('page_margin_left_mm');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('project_print_layouts', 'appearance')) {
            return;
        }

        Schema::table('project_print_layouts', function (Blueprint $table): void {
            $table->dropColumn('appearance');
        });
    }
};
