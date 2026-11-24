<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Modules\Inventory\Enums\InventoryPriceAdjustmentTypeEnum;
use Artwork\Modules\Inventory\Enums\InventoryPriceModeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInventoryPricingSettingsRequest extends FormRequest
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
            'pricing_enabled' => ['required', 'boolean'],
            'price_mode' => ['required', Rule::enum(InventoryPriceModeEnum::class)],
            // Satz unter der Summe der Abrechnung, z. B. zur Umsatzsteuer oder zur Zahlungsweise
            'statement_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'discount_templates' => ['present', 'array', 'max:50'],
            'discount_templates.*.id' => ['nullable', 'string', 'max:64'],
            'discount_templates.*.name' => ['required', 'string', 'max:100', 'distinct'],
            'discount_templates.*.type' => ['required', Rule::enum(InventoryPriceAdjustmentTypeEnum::class)],
            'discount_templates.*.value' => ['required', 'numeric', 'gt:0', 'max:999999.99'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (\Illuminate\Validation\Validator $validator): void {
                foreach ((array) $this->input('discount_templates', []) as $index => $template) {
                    if (($template['type'] ?? null) === 'percent' && (float) ($template['value'] ?? 0) > 100) {
                        $validator->errors()->add(
                            "discount_templates.$index.value",
                            __('A percentage discount cannot exceed 100.')
                        );
                    }
                }
            },
        ];
    }
}
