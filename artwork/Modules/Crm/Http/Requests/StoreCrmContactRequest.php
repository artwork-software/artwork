<?php

namespace Artwork\Modules\Crm\Http\Requests;

use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Services\CrmPropertyGroupService;
use Artwork\Modules\Crm\Support\CrmPropertyValueValidator;

/** A new contact in a type contacts may be created in; required fields count among those the user may edit. */
class StoreCrmContactRequest extends CrmContactRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'crm_contact_type_id' => ['required', 'integer', CrmContactType::writableExistsRule()],
            'display_name' => ['required', 'string', 'max:255'],
            'is_active' => ['boolean'],
            ...$this->propertyValueRules(),
        ];
    }

    public function contactType(): CrmContactType
    {
        return CrmContactType::query()->findOrFail($this->validated('crm_contact_type_id'));
    }

    protected function passedValidation(): void
    {
        $groups = app(CrmPropertyGroupService::class);
        $groups->authorizeEdits($this->visibleGroups(), array_keys($this->propertyValues()));

        app(CrmPropertyValueValidator::class)->validate(
            $this->contactType(),
            $this->propertyValues(),
            $groups->editablePropertyIdsOf($this->visibleGroups()),
        );
    }
}
