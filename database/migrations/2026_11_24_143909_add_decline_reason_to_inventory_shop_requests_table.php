<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Begründung einer Ablehnung: steht in der Mail an die anfragende Person und im Archiv.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_shop_requests', function (Blueprint $table): void {
            $table->text('decline_reason')->nullable()->after('status');
            $table->index(['status', 'handled_at'], 'shop_requests_status_handled_index');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_shop_requests', function (Blueprint $table): void {
            $table->dropIndex('shop_requests_status_handled_index');
            $table->dropColumn('decline_reason');
        });
    }
};
