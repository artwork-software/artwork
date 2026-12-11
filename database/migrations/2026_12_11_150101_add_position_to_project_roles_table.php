<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Projektrollen werden sortierbar. Bestehende Rollen behalten ihre bisherige Reihenfolge (nach ID).
     */
    public function up(): void
    {
        Schema::table('project_roles', function (Blueprint $table): void {
            $table->unsignedInteger('position')->default(0);
        });

        $position = 0;
        foreach (DB::table('project_roles')->orderBy('id')->pluck('id') as $id) {
            DB::table('project_roles')->where('id', $id)->update(['position' => ++$position]);
        }
    }

    public function down(): void
    {
        Schema::table('project_roles', function (Blueprint $table): void {
            $table->dropColumn('position');
        });
    }
};
