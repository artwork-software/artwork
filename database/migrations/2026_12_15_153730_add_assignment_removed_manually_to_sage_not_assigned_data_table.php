<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Merkt sich, dass jemand die Zuordnung einer Buchung von Hand aufgehoben hat. Solche Buchungen ordnet
     * weder der Import noch der Bestandslauf wieder automatisch zu.
     */
    public function up(): void
    {
        Schema::table('sage_not_assigned_data', function (Blueprint $table): void {
            $table->boolean('assignment_removed_manually')->default(false)->after('part_of_collective_booking');
        });
    }

    public function down(): void
    {
        Schema::table('sage_not_assigned_data', function (Blueprint $table): void {
            $table->dropColumn('assignment_removed_manually');
        });
    }
};
