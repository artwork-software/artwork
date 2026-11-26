<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Spalten, über die Shop und Kasse suchen: der Tagesabschluss über das Zahlungsdatum, die Tagesgrenze
     * der Shop-Anfragen über das Anlagedatum und der Filter "nur Verfügbares" über den letzten Stand von
     * Ausgaben und Artikeln.
     *
     * @var array<string, string>
     */
    private const INDEXES = [
        'external_issues' => 'paid_at',
        'inventory_shop_requests' => 'created_at',
    ];

    /** @var array<int, string> */
    private const UPDATED_AT_TABLES = [
        'external_issues',
        'internal_issues',
        'inventory_articles',
        'inventory_detailed_quantity_articles',
        'inventory_categories',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $column) {
            Schema::table($table, static function (Blueprint $blueprint) use ($column): void {
                $blueprint->index($column);
            });
        }

        foreach (self::UPDATED_AT_TABLES as $table) {
            Schema::table($table, static function (Blueprint $blueprint): void {
                $blueprint->index('updated_at');
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $column) {
            Schema::table($table, static function (Blueprint $blueprint) use ($column): void {
                $blueprint->dropIndex([$column]);
            });
        }

        foreach (self::UPDATED_AT_TABLES as $table) {
            Schema::table($table, static function (Blueprint $blueprint): void {
                $blueprint->dropIndex(['updated_at']);
            });
        }
    }
};
