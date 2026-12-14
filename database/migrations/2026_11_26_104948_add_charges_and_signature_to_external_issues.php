<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Freie Positionen einer Ausleihe (Reinigung, Verspätung, Schaden) und die Unterschrift der
 * ausleihenden Person am Bildschirm.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_issue_charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('external_issue_id')->constrained('external_issues')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('amount', 10, 2);
            $table->timestamps();
        });

        Schema::table('external_issues', function (Blueprint $table): void {
            $table->string('signature_path')->nullable()->after('customer_overdue_notice_sent_at');
            $table->string('signed_name')->nullable()->after('signature_path');
            $table->dateTime('signed_at')->nullable()->after('signed_name');
        });
    }

    public function down(): void
    {
        Schema::table('external_issues', function (Blueprint $table): void {
            $table->dropColumn(['signature_path', 'signed_name', 'signed_at']);
        });
        Schema::dropIfExists('external_issue_charges');
    }
};
