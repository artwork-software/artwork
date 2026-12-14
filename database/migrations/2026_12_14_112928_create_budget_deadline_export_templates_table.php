<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vorlagen des Budget-Exports nach Stichtag: Variante, Spalten in Export-Reihenfolge und Zeitraum.
 * Geteilt für alle mit Zugriff auf den Export.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_deadline_export_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_detailed')->default(false);
            $table->json('columns');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_deadline_export_templates');
    }
};
