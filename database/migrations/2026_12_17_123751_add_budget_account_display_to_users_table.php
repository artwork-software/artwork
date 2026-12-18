<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Persönliche Anzeige von Sachkonto und Kostenstelle in der Budgettabelle:
     * both (Nummer – Name), number oder name. Löst die instanzweite Einstellung
     * general.budget_account_display ab; deren Wert wird als Startwert übernommen.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('budget_account_display', 10)->default('both')->after('shift_period_on_start_date_change');
        });

        if (!Schema::hasTable('settings')) {
            return;
        }

        $payload = DB::table('settings')
            ->where('group', 'general')
            ->where('name', 'budget_account_display')
            ->value('payload');
        $instanceWideMode = is_string($payload) ? json_decode($payload, true) : null;

        if (in_array($instanceWideMode, ['number', 'name'], true)) {
            DB::table('users')->update(['budget_account_display' => $instanceWideMode]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('budget_account_display');
        });
    }
};
