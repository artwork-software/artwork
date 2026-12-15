<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Inventory\Http\Requests\UpdateInventoryPricingSettingsRequest;
use Artwork\Modules\Inventory\Http\Requests\UpdateInventoryShopSettingsRequest;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;

class InventoryLendingSettingsController extends Controller
{
    public function __construct(private readonly InventoryLendingSettings $settings)
    {
    }

    public function updatePricing(UpdateInventoryPricingSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $this->settings->pricing_enabled = (bool) $validated['pricing_enabled'];
        $this->settings->price_mode = $validated['price_mode'];
        if (array_key_exists('statement_note', $validated)) {
            $this->settings->statement_note = trim((string) $validated['statement_note']);
        }
        // Eine Vorlage behält ihre ID, damit spätere Auswertungen sie wiedererkennen
        $this->settings->discount_templates = array_values(array_map(static fn (array $template): array => [
            'id' => ($template['id'] ?? null) ?: (string) Str::ulid(),
            'name' => $template['name'],
            'type' => $template['type'],
            'value' => round((float) $template['value'], 2),
        ], $validated['discount_templates']));
        $this->settings->save();

        return Redirect::back();
    }

    /**
     * Verleih-Arbeitsplatz ein- oder ausschalten. Ausgeschaltet verschwinden Seite, Verleih-Marke und
     * Bezahlt-Vermerk aus der Oberfläche; gespeicherte Angaben bleiben erhalten.
     */
    public function updateRental(\Illuminate\Http\Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'rental_desk_enabled' => ['required', 'boolean'],
            'rental_customer_reminders' => ['sometimes', 'boolean'],
            'rental_auto_cancel_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            // CRM-Felder für E-Mail, Telefon und Adresse der Funduskund*innen
            'rental_crm_email_property_id' => ['sometimes', 'nullable', 'integer', 'exists:crm_properties,id'],
            'rental_crm_phone_property_id' => ['sometimes', 'nullable', 'integer', 'exists:crm_properties,id'],
            'rental_crm_address_property_id' => ['sometimes', 'nullable', 'integer', 'exists:crm_properties,id'],
        ]);

        $this->settings->rental_desk_enabled = (bool) $validated['rental_desk_enabled'];
        $crmFields = ['rental_crm_email_property_id', 'rental_crm_phone_property_id', 'rental_crm_address_property_id'];
        foreach ($crmFields as $key) {
            if (array_key_exists($key, $validated)) {
                $this->settings->{$key} = $validated[$key] !== null ? (int) $validated[$key] : null;
            }
        }
        if (array_key_exists('rental_auto_cancel_days', $validated)) {
            $this->settings->rental_auto_cancel_days = (int) $validated['rental_auto_cancel_days'];
        }
        if (array_key_exists('rental_customer_reminders', $validated)) {
            $this->settings->rental_customer_reminders = (bool) $validated['rental_customer_reminders'];
        }
        $this->settings->save();

        return Redirect::back();
    }

    public function updateShop(UpdateInventoryShopSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $this->settings->shop_enabled = (bool) $validated['shop_enabled'];
        if (array_key_exists('shop_as_start_page', $validated)) {
            $this->settings->shop_as_start_page = (bool) $validated['shop_as_start_page'];
        }
        $this->settings->shop_title = (string) ($validated['shop_title'] ?? '');
        $this->settings->shop_intro_text = (string) ($validated['shop_intro_text'] ?? '');
        $this->settings->shop_primary_color = strtoupper($validated['shop_primary_color']);
        $this->settings->shop_secondary_color = strtoupper($validated['shop_secondary_color']);
        $this->settings->shop_font = $validated['shop_font'];
        if (array_key_exists('shop_request_note', $validated)) {
            $this->settings->shop_request_note = trim((string) $validated['shop_request_note']);
        }
        if (array_key_exists('shop_request_retention_days', $validated)) {
            $this->settings->shop_request_retention_days = (int) $validated['shop_request_retention_days'];
        }
        $this->settings->save();

        return Redirect::back();
    }
}
