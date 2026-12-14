<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Betrag, der beim Bezahlt-Vermerk galt. Der Tagesabschluss rechnet damit, damit spätere Änderungen an
 * der Ausleihe (frühere Rückgabe, anderer Preis) vergangene Tage nicht verändern.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_issues', function (Blueprint $table): void {
            $table->decimal('paid_amount', 10, 2)->nullable()->after('payment_method');
        });
    }

    public function down(): void
    {
        Schema::table('external_issues', function (Blueprint $table): void {
            $table->dropColumn('paid_amount');
        });
    }
};
