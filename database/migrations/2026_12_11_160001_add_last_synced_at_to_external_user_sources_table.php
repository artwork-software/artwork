<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Zeitpunkt des letzten vollständig durchgelaufenen Verzeichnis-Abgleichs je Quelle
     * (Anzeige „Letzter Abgleich“ in der externen Nutzerverwaltung).
     */
    public function up(): void
    {
        Schema::table('external_user_sources', function (Blueprint $table): void {
            $table->timestamp('last_synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('external_user_sources', function (Blueprint $table): void {
            $table->dropColumn('last_synced_at');
        });
    }
};
