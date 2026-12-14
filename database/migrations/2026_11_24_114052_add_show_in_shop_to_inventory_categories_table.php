<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kategorien, deren Artikel im öffentlichen Shop erscheinen. Standard aus: nichts wird ungewollt öffentlich.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_categories', function (Blueprint $table): void {
            $table->boolean('show_in_shop')->default(false)->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_categories', function (Blueprint $table): void {
            $table->dropColumn('show_in_shop');
        });
    }
};
