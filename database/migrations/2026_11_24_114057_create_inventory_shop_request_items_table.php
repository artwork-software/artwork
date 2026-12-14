<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Artikel einer Shop-Anfrage mit Menge und dem Preis, der beim Absenden angezeigt wurde.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_shop_request_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_shop_request_id')
                ->constrained('inventory_shop_requests')
                ->cascadeOnDelete();
            $table->foreignId('inventory_article_id')->constrained('inventory_articles')->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 10, 2)->nullable();
            $table->timestamps();

            $table->unique(['inventory_shop_request_id', 'inventory_article_id'], 'shop_request_items_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_shop_request_items');
    }
};
