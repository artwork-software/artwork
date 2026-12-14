<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('inventory_article_images', function (Blueprint $table): void {
            $table->timestamp('optimized_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_article_images', function (Blueprint $table): void {
            $table->dropIndex(['optimized_at']);
            $table->dropColumn('optimized_at');
        });
    }
};
