<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Modules\Inventory\Enums\InventoryIdentifierContentModeEnum;
use Artwork\Modules\Inventory\Enums\InventoryIdentifierTypeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInventoryIdentifierSettingsRequest extends FormRequest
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
        $implementedTypes = array_map(
            fn (InventoryIdentifierTypeEnum $type): string => $type->value,
            InventoryIdentifierTypeEnum::implemented()
        );

        return [
            'identifier_types_enabled' => ['present', 'array'],
            'identifier_types_enabled.*' => ['string', 'distinct', Rule::in($implementedTypes)],
            'identifier_default_content_mode' => ['required', Rule::enum(InventoryIdentifierContentModeEnum::class)],
            'identifier_auto_generate' => ['sometimes', 'boolean'],
            'label_layout' => ['required', 'array'],
            'label_layout.mode' => ['required', Rule::in(['sheet', 'single'])],
            'label_layout.label_width_mm' => ['required', 'numeric', 'min:10', 'max:210'],
            'label_layout.label_height_mm' => ['required', 'numeric', 'min:8', 'max:297'],
            'label_layout.columns' => ['required', 'integer', 'min:1', 'max:20'],
            'label_layout.rows' => ['required', 'integer', 'min:1', 'max:40'],
            'label_layout.page_margin_top_mm' => ['required', 'numeric', 'min:0', 'max:100'],
            'label_layout.page_margin_left_mm' => ['required', 'numeric', 'min:0', 'max:100'],
            'label_layout.gap_x_mm' => ['required', 'numeric', 'min:0', 'max:50'],
            'label_layout.gap_y_mm' => ['required', 'numeric', 'min:0', 'max:50'],
            'label_layout.show_name' => ['required', 'boolean'],
            'label_layout.show_inventory_number' => ['required', 'boolean'],
        ];
    }

    /**
     * Der Bogen muss auf eine A4-Seite passen, sonst druckt die letzte Spalte oder Zeile ins Leere.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (\Illuminate\Validation\Validator $validator): void {
                $layout = $this->input('label_layout');

                if ($validator->errors()->isNotEmpty() || ($layout['mode'] ?? null) !== 'sheet') {
                    return;
                }

                $width = $layout['page_margin_left_mm'] + $layout['columns'] * $layout['label_width_mm']
                    + ($layout['columns'] - 1) * $layout['gap_x_mm'];
                $height = $layout['page_margin_top_mm'] + $layout['rows'] * $layout['label_height_mm']
                    + ($layout['rows'] - 1) * $layout['gap_y_mm'];

                if ($width > 210 || $height > 297) {
                    $validator->errors()->add(
                        'label_layout',
                        __('The labels do not fit on an A4 sheet with these dimensions.')
                    );
                }
            },
        ];
    }
}
