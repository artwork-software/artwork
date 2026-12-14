<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anfragen aus dem öffentlichen Shop. Eine Anfrage reserviert nichts; die Verwaltung baut daraus
 * eine externe Ausgabe oder lehnt sie ab.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_shop_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 50)->nullable();
            $table->string('organization')->nullable();
            $table->text('message')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status', 16)->default('open')->index();
            $table->foreignId('external_issue_id')->nullable()->constrained('external_issues')->nullOnDelete();
            $table->foreignId('handled_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_shop_requests');
    }
};
