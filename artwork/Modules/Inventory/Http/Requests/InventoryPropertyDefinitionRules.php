<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Gemeinsame Regeln für das Anlegen und Ändern einer Artikeleigenschaft.
 */
trait InventoryPropertyDefinitionRules
{
    /** Die Felder der Definition, die in der Eigenschaft gespeichert werden */
    public const array DEFINITION_FIELDS = [
        'name',
        'tooltip_text',
        'type',
        'is_filterable',
        'show_in_list',
        'is_required',
        'select_values',
        'across_articles',
        'individual_value',
        'show_in_shop',
        'shop_quick_filter',
        'value_prices',
    ];

    /**
     * Bereinigt die Eingabe vor der Prüfung: Namen und Auswahlwerte ohne Leerraum am Rand, leere
     * Auswahlwerte fallen weg. Nur Auswahlfelder führen eine Werteliste, und nach Dateien lässt sich
     * nicht filtern.
     */
    protected function prepareForValidation(): void
    {
        $input = [];

        if (is_string($this->input('name'))) {
            $input['name'] = trim($this->input('name'));
        }

        if ($this->input('type') === 'selection') {
            if (is_array($this->input('select_values'))) {
                $input['select_values'] = collect($this->input('select_values'))
                    ->map(static fn (mixed $value): mixed => is_string($value) ? trim($value) : $value)
                    ->reject(static fn (mixed $value): bool => $value === '' || $value === null)
                    ->values()
                    ->all();
            }
        } elseif ($this->has('type')) {
            $input['select_values'] = null;
        }

        if ($this->input('type') === 'file' && $this->has('is_filterable')) {
            $input['is_filterable'] = false;
        }

        // Verleihpreise gibt es nur je Antwort einer Auswahl und für eine angehakte Checkbox
        if ($this->has('value_prices') && !in_array($this->input('type'), ['selection', 'checkbox'], true)) {
            $input['value_prices'] = null;
        }

        $this->merge($input);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function definitionRules(): array
    {
        return [
            'tooltip_text' => ['nullable', 'string', 'max:255'],
            'is_filterable' => ['required', 'boolean'],
            'show_in_list' => ['required', 'boolean'],
            'is_required' => ['required', 'boolean'],
            'across_articles' => ['required', 'boolean'],
            'individual_value' => ['required', 'boolean'],
            'select_values' => ['nullable', 'array', 'max:200', 'required_if:type,selection'],
            'select_values.*' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            // Eigenschaft in der Außensicht (öffentlicher Shop) zeigen
            'show_in_shop' => ['sometimes', 'boolean'],
            'shop_quick_filter' => ['sometimes', 'boolean'],
            // Preise je Antwort (Auswahl) bzw. für "angehakt" (Checkbox)
            'value_prices' => ['sometimes', 'nullable', 'array', 'max:200'],
            'value_prices.*.value' => ['required', 'string', 'max:255'],
            'value_prices.*.type' => ['required', Rule::in(['amount', 'percent'])],
            'value_prices.*.amount' => ['required', 'numeric', 'min:-999999.99', 'max:999999.99'],
        ];
    }

    /**
     * Ein Wert kann nicht zugleich für alle Einzelstücke gelten und je Einzelstück eigen sein.
     */
    protected function ensureFlagsAreConsistent(Validator $validator): void
    {
        if ($this->boolean('across_articles') && $this->boolean('individual_value')) {
            $validator->errors()->add(
                'individual_value',
                __('A property cannot be cross-article and an individual value at the same time.')
            );
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => __('A property with this name already exists.'),
            'select_values.required_if' => __('A selection needs at least one value.'),
            'select_values.*.distinct' => __('Each selection value may only occur once.'),
        ];
    }
}
