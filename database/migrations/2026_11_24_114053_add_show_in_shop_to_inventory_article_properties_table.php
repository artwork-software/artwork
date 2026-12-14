<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Eigenschaften, die in der Außensicht (öffentlicher Shop) gezeigt werden. Standard aus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_article_properties', function (Blueprint $table): void {
            $table->boolean('show_in_shop')->default(false)->after('show_in_list');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_article_properties', function (Blueprint $table): void {
            $table->dropColumn('show_in_shop');
        });
    }
};
