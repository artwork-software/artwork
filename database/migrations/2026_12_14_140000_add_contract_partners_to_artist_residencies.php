<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Vertragspartner*innen (CRM-Kontakte) der Künstler*innenaufenthalte eines Projekts: je
     * Vertragspartner*in eine eigene Tabelle im Reiter und eine eigene Seite im Per-Diem-Export.
     */
    public function up(): void
    {
        Schema::create('artist_residency_contract_partners', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crm_contact_id')->constrained('crm_contacts')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'crm_contact_id'], 'residency_contract_partner_unique');
        });

        Schema::table('artist_residencies', function (Blueprint $table): void {
            $table->foreignId('contract_partner_crm_contact_id')
                ->nullable()
                ->after('accommodation_crm_contact_id')
                ->constrained('crm_contacts')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('artist_residencies', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('contract_partner_crm_contact_id');
        });

        Schema::dropIfExists('artist_residency_contract_partners');
    }
};
