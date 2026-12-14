<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Termintypen werden sortierbar. Bestehende Typen behalten ihre bisherige Reihenfolge (nach ID).
     */
    public function up(): void
    {
        Schema::table('event_types', function (Blueprint $table): void {
            $table->unsignedInteger('position')->default(0);
        });

        $position = 0;
        foreach (DB::table('event_types')->orderBy('id')->pluck('id') as $id) {
            DB::table('event_types')->where('id', $id)->update(['position' => ++$position]);
        }
    }

    public function down(): void
    {
        Schema::table('event_types', function (Blueprint $table): void {
            $table->dropColumn('position');
        });
    }
};
