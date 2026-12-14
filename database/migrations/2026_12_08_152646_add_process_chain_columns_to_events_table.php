<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Herkunft eines Termins aus einer Terminkette: Regel (Name bleibt auch nach dem Löschen der Regel erhalten),
     * Kennung der Kette und Position darin (0 = Ausgangstermin, ab 1 = Folgetermine).
     */
    public function up(): void
    {
        if (Schema::hasColumn('events', 'process_chain_id')) {
            return;
        }

        Schema::table('events', function (Blueprint $table): void {
            $table->foreignId('process_rule_id')->nullable()->constrained('process_rules')->nullOnDelete();
            $table->string('process_rule_name')->nullable();
            $table->uuid('process_chain_id')->nullable()->index();
            $table->unsignedSmallInteger('process_chain_position')->nullable();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('events', 'process_chain_id')) {
            return;
        }

        Schema::table('events', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('process_rule_id');
            $table->dropIndex(['process_chain_id']);
            $table->dropColumn(['process_rule_name', 'process_chain_id', 'process_chain_position']);
        });
    }
};
