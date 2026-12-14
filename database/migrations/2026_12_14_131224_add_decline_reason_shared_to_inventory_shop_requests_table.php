<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Merkt, ob die anfragende Person über die Ablehnung samt Grund informiert wurde. Nur dann zeigt auch
 * der Statuslink den Grund; sonst bleibt er eine interne Notiz.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('inventory_shop_requests', function (Blueprint $table): void {
            $table->boolean('decline_reason_shared')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('inventory_shop_requests', function (Blueprint $table): void {
            $table->dropColumn('decline_reason_shared');
        });
    }
};
