<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sage_assigned_data', 'sage_not_assigned_data'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                // Soll ("debit") oder Haben ("credit"), erkannt über die Kontenpflege
                $table->string('booking_type', 10)->default('debit')->after('kto_soll');
                // Das in der Kontenpflege gefundene Konto; null, wenn keines oder beide Konten dort stehen
                $table->string('booking_account')->nullable()->after('booking_type');
                // Teil einer in Sage aufgeteilten Rechnung (mehrere Zeilen mit derselben Sage-ID)
                $table->boolean('part_of_collective_booking')->default(false)->after('is_collective_booking');

                if ($tableName === 'sage_assigned_data') {
                    // Kopie einer Buchung in der Budgettabelle einer Projektgruppe
                    $table->boolean('is_group_copy')->default(false)->after('part_of_collective_booking');
                }

                if (!Schema::hasIndex($tableName, ['sage_id'])) {
                    $table->index('sage_id', $tableName . '_sage_id_index');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['sage_assigned_data', 'sage_not_assigned_data'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (Schema::hasIndex($tableName, $tableName . '_sage_id_index')) {
                    $table->dropIndex($tableName . '_sage_id_index');
                }
                $table->dropColumn(['booking_type', 'booking_account', 'part_of_collective_booking']);

                if ($tableName === 'sage_assigned_data') {
                    $table->dropColumn('is_group_copy');
                }
            });
        }
    }
};
