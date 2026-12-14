<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // highlight_color: Sobald mindestens ein Termintyp markiert ist, erscheinen nur noch Termine
        // markierter Typen farbig (Kalender und Exporte), alle anderen neutral grau.
        // use_as_budget_deadline: Der früheste Termin eines markierten Typs setzt den Stichtag des Projekts.
        Schema::table('event_types', function (Blueprint $table): void {
            $table->boolean('highlight_color')->default(false)->after('relevant_for_ticketing');
            $table->boolean('use_as_budget_deadline')->default(false)->after('highlight_color');
        });
    }

    public function down(): void
    {
        Schema::table('event_types', function (Blueprint $table): void {
            $table->dropColumn(['highlight_color', 'use_as_budget_deadline']);
        });
    }
};
