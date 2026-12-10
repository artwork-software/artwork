<?php

namespace Artwork\Modules\Crm\Http\Requests;

use Artwork\Modules\Crm\Enums\CrmPropertyTypeEnum;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Services\CrmPropertyGroupService;
use Illuminate\Validation\ValidationException;

/**
 * The file of one upload property of a contact; the property's group must be editable for the user. Only upload
 * properties take files, or a file path would end up in a text field.
 */
class CrmPropertyFileRequest extends ExistingCrmContactRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'property_id' => ['required', 'integer', 'exists:crm_properties,id'],
        ];
    }

    public function property(): CrmProperty
    {
        return CrmProperty::query()->findOrFail($this->integer('property_id'));
    }

    protected function passedValidation(): void
    {
        $property = $this->property();
        if ($property->type !== CrmPropertyTypeEnum::UPLOAD) {
            throw ValidationException::withMessages([
                'property_id' => __('This property does not accept files.'),
            ]);
        }

        app(CrmPropertyGroupService::class)->authorizeEdits($this->visibleGroups(), [$property->id]);
    }
}
