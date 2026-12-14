<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Anfragen vor Ort an der Kasse brauchen keine E-Mail-Adresse: die Person steht daneben.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_shop_requests', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('inventory_shop_requests')->whereNull('email')->update(['email' => '']);

        Schema::table('inventory_shop_requests', function (Blueprint $table): void {
            $table->string('email')->nullable(false)->change();
        });
    }
};
