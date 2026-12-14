<?php

namespace Artwork\Modules\Inventory\Http\Requests;

use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Services\InventoryArticlePropertyService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateInventoryArticlePropertiesRequest extends FormRequest
{
    use InventoryPropertyDefinitionRules;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->property();

        // Der Name wird nur geprüft, wenn er sich ändert: doppelte Namen aus dem Altbestand sollen das
        // Bearbeiten der übrigen Felder nicht blockieren
        $nameChanged = mb_strtolower((string) $this->input('name')) !== mb_strtolower((string) $property->name);

        return [
            'id' => ['required', Rule::in([$property->id])],
            'name' => [
                'required',
                'string',
                'max:255',
                ...($nameChanged
                    ? [Rule::unique('inventory_article_properties', 'name')->ignore($property->id)]
                    : []),
            ],
            // Der bisherige Typ bleibt immer erlaubt, auch ein Systemtyp oder einer aus dem Altbestand
            'type' => [
                'required',
                'string',
                Rule::in([...InventoryArticleProperties::CREATABLE_TYPES, $property->type]),
            ],
            ...$this->definitionRules(),
            // Umbenannte Auswahlwerte: die Werte der Artikel ziehen mit
            'select_value_renames' => ['sometimes', 'array', 'max:200'],
            'select_value_renames.*.from' => ['required', 'string', 'distinct:strict'],
            'select_value_renames.*.to' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->ensureFlagsAreConsistent($validator),
            fn (Validator $validator) => $this->ensureTypeMayChange($validator),
            fn (Validator $validator) => $this->ensureRenamesMatch($validator),
        ];
    }

    /**
     * Umbenennungen, die zur alten und zur neuen Werteliste passen.
     *
     * @return array<int, array{from: string, to: string}>
     */
    public function renames(): array
    {
        if ($this->input('type') !== 'selection') {
            return [];
        }

        return collect($this->validated('select_value_renames', []))
            ->map(static fn (array $rename): array => ['from' => $rename['from'], 'to' => trim($rename['to'])])
            ->values()
            ->all();
    }

    /**
     * Mit vorhandenen Werten bleibt der Typ fest: ein Datum in einem Zahlenfeld wäre danach nur noch Text.
     */
    private function ensureTypeMayChange(Validator $validator): void
    {
        $property = $this->property();

        if ($validator->errors()->has('type') || $this->input('type') === $property->type) {
            return;
        }

        if (in_array($property->type, InventoryArticleProperties::SYSTEM_TYPES, true)) {
            $validator->errors()->add('type', __('The type of a system property cannot be changed.'));

            return;
        }

        if (app(InventoryArticlePropertyService::class)->hasValues($property)) {
            $validator->errors()->add(
                'type',
                __('The type cannot be changed because articles already have values for this property.')
            );
        }
    }

    private function ensureRenamesMatch(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty() || $this->input('type') !== 'selection') {
            return;
        }

        $before = array_map('strval', (array) ($this->property()->select_values ?? []));
        $after = array_map('strval', (array) $this->input('select_values', []));
        $renames = collect((array) $this->input('select_value_renames', []))
            ->map(static fn (array $rename): array => [
                'from' => (string) ($rename['from'] ?? ''),
                'to' => trim((string) ($rename['to'] ?? '')),
            ]);
        $targets = $renames->pluck('to');

        foreach ($renames as $rename) {
            $known = in_array($rename['from'], $before, true);
            $kept = in_array($rename['to'], $after, true);
            // Der alte Name darf nur in der Liste bleiben, wenn ein anderer Wert ihn übernimmt (Tausch):
            // sonst hinge das Umbenennen die Artikel eines Werts stillschweigend an einen anderen
            $vacated = !in_array($rename['from'], $after, true) || $targets->contains($rename['from']);

            if (!$known || !$kept || !$vacated) {
                $validator->errors()->add('select_values', __('The renamed selection values do not match the list.'));

                return;
            }
        }

        // Zwei Werte auf denselben Namen legte ihre Artikel unwiderruflich zusammen
        if ($targets->duplicates()->isNotEmpty()) {
            $validator->errors()->add('select_values', __('The renamed selection values do not match the list.'));
        }
    }

    private function property(): InventoryArticleProperties
    {
        return $this->route('inventoryArticleProperty');
    }
}
