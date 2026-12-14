<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Es gibt immer genau einen Standard-Tab: bei mehreren bleibt der erste der Reihenfolge,
     * ohne Standard wird der erste Tab der Reihenfolge zum Standard. Das entspricht dem Tab,
     * den Projekte bisher schon zuerst geöffnet haben.
     */
    public function up(): void
    {
        $keepId = DB::table('project_tabs')
            ->orderByDesc('default')
            ->orderBy('order')
            ->orderBy('id')
            ->value('id');

        if ($keepId === null) {
            return;
        }

        DB::table('project_tabs')->where('id', '!=', $keepId)->where('default', true)->update(['default' => false]);
        DB::table('project_tabs')->where('id', $keepId)->update(['default' => true]);
    }

    public function down(): void
    {
        // Datenbereinigung, nichts zurückzunehmen.
    }
};
