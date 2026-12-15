<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Verleih: Zeitpunkt der Übergabe an die ausleihende Person. Ohne ihn ist ein Verleih nur reserviert.
 * Bestehende Verleihe, deren Ausgabedatum erreicht ist, gelten als ausgegeben.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('external_issues', function (Blueprint $table): void {
            $table->timestamp('handed_over_at')->nullable();
        });

        DB::table('external_issues')
            ->where('is_rental', true)
            ->where('issue_date', '<=', now()->toDateString())
            ->update(['handed_over_at' => DB::raw('COALESCE(created_at, NOW())')]);
    }

    public function down(): void
    {
        Schema::table('external_issues', function (Blueprint $table): void {
            $table->dropColumn('handed_over_at');
        });
    }
};
