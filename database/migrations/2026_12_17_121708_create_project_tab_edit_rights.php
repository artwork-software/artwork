<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bearbeiten-Rechte für Projekt-Reiter (Personen und Teams) und die Option an der Komponente, dass die dort
 * genannten Bearbeiter:innen auch ohne Schreibrecht im Projekt schreiben dürfen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_tab_editing_users', function (Blueprint $table): void {
            $table->foreignId('project_tab_id')->constrained('project_tabs')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['project_tab_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('project_tab_editing_departments', function (Blueprint $table): void {
            $table->foreignId('project_tab_id')->constrained('project_tabs')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->primary(['project_tab_id', 'department_id']);
            $table->index('department_id', 'project_tab_editing_departments_department_index');
        });

        Schema::table('components', function (Blueprint $table): void {
            $table->boolean('edit_without_project_write')->default(false)->after('permission_type');
        });
    }

    public function down(): void
    {
        Schema::table('components', function (Blueprint $table): void {
            $table->dropColumn('edit_without_project_write');
        });
        Schema::dropIfExists('project_tab_editing_departments');
        Schema::dropIfExists('project_tab_editing_users');
    }
};
