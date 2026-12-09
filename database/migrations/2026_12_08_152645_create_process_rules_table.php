<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Regeln des Prozessbaukastens: ein Auslöser, Bedingungen (WENN) und Aktionen (DANN) als JSON.
     */
    public function up(): void
    {
        if (Schema::hasTable('process_rules')) {
            return;
        }

        Schema::create('process_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('trigger', 100);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->json('conditions');
            $table->json('actions');
            $table->json('options')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'trigger', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('process_rules');
    }
};
