<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Verleih: Ausgaben, die zum Verleih zählen (Kasse des Fundus), und ein Bezahlt-Vermerk mit Zahlungsart.
 * Bezahlt wird außerhalb von artwork; hier steht nur, dass und wie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_issues', function (Blueprint $table): void {
            $table->boolean('is_rental')->default(false)->after('name');
            $table->dateTime('paid_at')->nullable()->after('is_rental');
            $table->string('payment_method', 20)->nullable()->after('paid_at');
            $table->index(['is_rental', 'return_date'], 'external_issues_rental_return_index');
        });
    }

    public function down(): void
    {
        Schema::table('external_issues', function (Blueprint $table): void {
            $table->dropIndex('external_issues_rental_return_index');
            $table->dropColumn(['is_rental', 'paid_at', 'payment_method']);
        });
    }
};
