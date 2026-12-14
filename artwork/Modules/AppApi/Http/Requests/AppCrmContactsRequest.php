<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Modules\Crm\Models\CrmContactType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The contact list of one active type: a search term, the web list's property filters, and the page. */
class AppCrmContactsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type_id' => [
                'required',
                'integer',
                Rule::exists('crm_contact_types', 'id')->where('is_active', true)->whereNull('deleted_at'),
            ],
            'q' => ['nullable', 'string', 'max:100'],
            'filters' => ['nullable', 'json'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function contactType(): CrmContactType
    {
        return CrmContactType::query()->findOrFail($this->integer('type_id'));
    }

    public function search(): string
    {
        return trim((string) $this->input('q', ''));
    }

    /**
     * Same shape the web list sends: a JSON object {propertyId: value | list of values}.
     *
     * @return array<int|string, mixed>
     */
    public function filters(): array
    {
        $filters = json_decode((string) $this->input('filters', ''), true);

        if (!is_array($filters)) {
            return [];
        }

        // Nur einfache Werte oder flache Listen davon: Verschachteltes ließe die Abfrage scheitern
        return array_filter(array_map(
            static fn (mixed $value): mixed => is_array($value)
                ? array_values(array_filter($value, is_scalar(...)))
                : (is_scalar($value) ? $value : null),
            $filters
        ), static fn (mixed $value): bool => $value !== null);
    }
}
