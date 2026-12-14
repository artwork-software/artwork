<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Merkt, dass der Zustand bei der Rückgabe schon in den Bestand gebucht wurde. Eine zurückgenommene und
 * erneut bestätigte Rückgabe bucht dadurch kein zweites Mal um.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('external_issues', function (Blueprint $table): void {
            $table->timestamp('return_conditions_applied_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('external_issues', function (Blueprint $table): void {
            $table->dropColumn('return_conditions_applied_at');
        });
    }
};
