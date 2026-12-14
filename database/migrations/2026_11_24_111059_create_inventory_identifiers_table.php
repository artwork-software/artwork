<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kennungen von Artikeln und Einzelstücken (Data Matrix, QR-Code, Barcode, RFID). Ein Wert ist
 * instanzweit eindeutig, damit ein Scan immer genau ein Stück findet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_identifiers', function (Blueprint $table): void {
            $table->id();
            $table->morphs('identifiable');
            $table->string('type', 32);
            $table->string('value', 255)->unique();
            $table->string('content_mode', 16)->default('plain');
            $table->boolean('is_generated')->default(true);
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_identifiers');
    }
};
