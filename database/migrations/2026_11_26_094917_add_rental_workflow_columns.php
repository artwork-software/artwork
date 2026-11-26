<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Verleih-Ablauf: Einzelstücke an Positionen, Kund*in aus dem CRM, Erinnerungen an Ausleihende,
 * Status-Link einer Shop-Anfrage und Schnellfilter im Shop.
 */
return new class extends Migration
{
    public function up(): void
    {
        // welche Einzelstücke eine Position umfasst (IDs der Stücke), soweit sie gescannt wurden
        Schema::table('issuable_inventory_article', function (Blueprint $table): void {
            $table->json('detailed_article_ids')->nullable();
        });
        Schema::table('inventory_shop_request_items', function (Blueprint $table): void {
            $table->json('detailed_article_ids')->nullable()->after('unit_price');
        });

        // Link, über den Anfragende den Stand ihrer Anfrage sehen (ohne Konto)
        Schema::table('inventory_shop_requests', function (Blueprint $table): void {
            $table->string('public_token', 64)->nullable()->unique()->after('id');
        });

        Schema::table('external_issues', function (Blueprint $table): void {
            $table->foreignId('crm_contact_id')->nullable()->after('external_phone')
                ->constrained('crm_contacts')->nullOnDelete();
            $table->dateTime('customer_reminder_sent_at')->nullable()->after('payment_method');
            $table->dateTime('customer_overdue_notice_sent_at')->nullable()->after('customer_reminder_sent_at');
        });

        // Eigenschaft als Schnellwahl über den Ergebnissen des Shops (z. B. Konfektionsgröße)
        Schema::table('inventory_article_properties', function (Blueprint $table): void {
            $table->boolean('shop_quick_filter')->default(false)->after('show_in_shop');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_article_properties', function (Blueprint $table): void {
            $table->dropColumn('shop_quick_filter');
        });
        Schema::table('external_issues', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('crm_contact_id');
            $table->dropColumn(['customer_reminder_sent_at', 'customer_overdue_notice_sent_at']);
        });
        Schema::table('inventory_shop_requests', function (Blueprint $table): void {
            $table->dropUnique(['public_token']);
            $table->dropColumn('public_token');
        });
        Schema::table('inventory_shop_request_items', function (Blueprint $table): void {
            $table->dropColumn('detailed_article_ids');
        });
        Schema::table('issuable_inventory_article', function (Blueprint $table): void {
            $table->dropColumn('detailed_article_ids');
        });
    }
};
