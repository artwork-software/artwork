<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Es gibt immer genau einen Standardstatus: bei mehreren bleibt der erste der Reihenfolge,
     * ohne Standard wird der erste Status der Reihenfolge zum Standard.
     */
    public function up(): void
    {
        $keepId = DB::table('event_statuses')
            ->orderByDesc('default')
            ->orderBy('order')
            ->orderBy('id')
            ->value('id');

        if ($keepId === null) {
            return;
        }

        DB::table('event_statuses')->where('id', '!=', $keepId)->where('default', true)->update(['default' => false]);
        DB::table('event_statuses')->where('id', $keepId)->update(['default' => true]);
    }

    public function down(): void
    {
        // Datenbereinigung, nichts zurückzunehmen.
    }
};
