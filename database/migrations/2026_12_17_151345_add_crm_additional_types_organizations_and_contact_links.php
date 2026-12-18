<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kontakttypen, deren Kontakte Organisationen sind (Schule, Verein, Förderer …)
        Schema::table('crm_contact_types', function (Blueprint $table): void {
            $table->boolean('is_organization')->default(false)->after('is_system');
        });

        // Weitere Kontakttypen eines Kontakts neben dem Haupttyp (crm_contacts.crm_contact_type_id)
        Schema::create('crm_contact_additional_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('crm_contact_id')->constrained('crm_contacts')->cascadeOnDelete();
            $table->foreignId('crm_contact_type_id')->constrained('crm_contact_types')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['crm_contact_id', 'crm_contact_type_id'], 'crm_contact_additional_types_unique');
        });

        // Benannte Verknüpfung eines Kontakts mit einer Organisation ("Schulrektorin" an "Schule X")
        Schema::create('crm_contact_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('crm_contact_id')->constrained('crm_contacts')->cascadeOnDelete();
            $table->foreignId('organization_crm_contact_id')->constrained('crm_contacts')->cascadeOnDelete();
            $table->string('label')->nullable();
            $table->timestamps();

            $table->index(['organization_crm_contact_id', 'crm_contact_id'], 'crm_contact_links_org_contact_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_contact_links');
        Schema::dropIfExists('crm_contact_additional_types');

        Schema::table('crm_contact_types', function (Blueprint $table): void {
            $table->dropColumn('is_organization');
        });
    }
};
