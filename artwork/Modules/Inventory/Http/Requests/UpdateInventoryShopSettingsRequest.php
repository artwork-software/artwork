<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInventoryShopSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'shop_enabled' => ['required', 'boolean'],
            'shop_as_start_page' => ['sometimes', 'boolean'],
            'shop_title' => ['nullable', 'string', 'max:100'],
            'shop_intro_text' => ['nullable', 'string', 'max:1000'],
            // Nur sechsstellige Hex-Farben: der Wert landet als CSS-Variable in der öffentlichen Seite
            'shop_primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'shop_secondary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // 0 = bearbeitete Anfragen nie automatisch löschen
            'shop_request_retention_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
            // Hinweise des Hauses zur Anfrage (Abholung, Kaution …): Warenkorb und Mails
            'shop_request_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'shop_font' => ['required', Rule::in(array_keys(InventoryLendingSettings::SHOP_FONTS))],
        ];
    }
}
