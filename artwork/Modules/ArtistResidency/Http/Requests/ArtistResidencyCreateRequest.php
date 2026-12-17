<?php

namespace Artwork\Modules\ArtistResidency\Http\Requests;

use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\ArtistResidency\Services\ArtistResidencyContactTypeService;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Rules\SafeCrmLinkValue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ArtistResidencyCreateRequest extends FormRequest
{
    /**
     * Schreibrecht im Routen-Projekt vor der Validierung (403 statt 422).
     */
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project && ($this->user()?->can('update', $project) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'breakfast_deduction_per_day' => $this->input('breakfast_deduction_per_day') ?? 0,
            'breakfast_count' => $this->input('breakfast_count') ?? 0,
            'additional_daily_allowance' => $this->input('additional_daily_allowance') ?? 0,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'nullable|string|max:255',
            'first_name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'phone_number' => 'nullable|string|max:50',
            'position' => 'nullable|string|max:255',
            'artist_id' => 'nullable|integer|exists:artists,id',
            'artist_crm_contact_id' => [
                'nullable',
                'integer',
                // Künstler*innen und die in den Einstellungen freigeschalteten Kontaktarten
                Rule::exists('crm_contacts', 'id')->whereIn(
                    'crm_contact_type_id',
                    app(ArtistResidencyContactTypeService::class)->allowedTypeIds()
                ),
            ],
            'crm_property_values' => 'nullable|array',
            'crm_property_values.*' => ['nullable', 'string', new SafeCrmLinkValue()],
            'accommodation_id' => 'nullable|integer|exists:accommodations,id',
            'accommodation_crm_contact_id' => [
                'nullable',
                'integer',
                CrmContact::existsOfTypeRule(CrmSystemContactTypeEnum::ACCOMMODATION),
            ],
            'project_id' => 'required|integer|exists:projects,id',
            'contract_partner_crm_contact_id' => 'nullable|integer|exists:crm_contacts,id',
            'arrival_date' => 'nullable|date',
            'arrival_time' => 'nullable|date_format:H:i',
            'departure_date' => 'nullable|date|after_or_equal:arrival_date',
            'departure_time' => 'nullable|date_format:H:i',
            'type_of_room' => 'nullable|integer|exists:accommodation_room_types,id',
            'cost_per_night' => 'required|numeric|min:0',
            'daily_allowance' => 'required|numeric|min:0',
            'additional_daily_allowance' => 'nullable|numeric|min:0|multiple_of:0.5',
            'description' => 'nullable|string|max:65535',
            'breakfast_count' => 'nullable|integer|min:0',
            'breakfast_deduction_per_day' => 'nullable|numeric|min:0',
            'days' => 'required|integer|min:0',
            'do_not_save_artist' => 'nullable|boolean',
            'sync_crm_changes' => 'nullable|boolean',
        ];
    }
}
