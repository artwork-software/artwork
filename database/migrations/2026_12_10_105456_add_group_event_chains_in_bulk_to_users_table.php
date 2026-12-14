<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Terminketten gruppieren ist ein eigener Schalter neben der Sortierung der Massen-Termine.
     * Bisher war es die Sortierung 4; diese Nutzer:innen behalten die Gruppierung.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('group_event_chains_in_bulk')->default(false)->after('bulk_sort_id');
        });

        DB::table('users')->where('bulk_sort_id', 4)->update([
            'group_event_chains_in_bulk' => true,
            'bulk_sort_id' => 0,
        ]);
    }

    public function down(): void
    {
        DB::table('users')->where('group_event_chains_in_bulk', true)->where('bulk_sort_id', 0)
            ->update(['bulk_sort_id' => 4]);

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('group_event_chains_in_bulk');
        });
    }
};
