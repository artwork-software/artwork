<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Berechtigungs-Gruppen: Rechte, die ein Team trägt. Mitglieder erben sie zusätzlich zu ihren eigenen Rechten.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('department_permission', function (Blueprint $table): void {
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->primary(['department_id', 'permission_id']);
            $table->index('permission_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('department_permission');
    }
};
