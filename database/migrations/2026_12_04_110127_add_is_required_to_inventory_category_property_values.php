<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('inventory_category_property_values', function (Blueprint $table): void {
            $table->boolean('is_required')->default(false)->after('position');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_category_property_values', function (Blueprint $table): void {
            $table->dropColumn('is_required');
        });
    }
};
