<?php

namespace Artwork\Modules\Crm\Http\Requests;

use Artwork\Modules\Crm\Services\CrmPropertyGroupService;
use Artwork\Modules\Crm\Support\CrmPropertyValueValidator;
use Artwork\Modules\Permission\Enums\PermissionEnum;

/**
 * Changes to a contact: only the fields sent change. Mirrored contacts are read-only; (de)activating acts like
 * deleting and is the CRM management's, like deleting.
 */
class UpdateCrmContactRequest extends ExistingCrmContactRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'display_name' => ['sometimes', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            ...$this->propertyValueRules(),
        ];
    }

    protected function passedValidation(): void
    {
        if (array_key_exists('is_active', $this->validated())) {
            abort_unless($this->actor()->can(PermissionEnum::CRM_MANAGER->value), 403);
        }

        $propertyValues = $this->propertyValues();
        app(CrmPropertyGroupService::class)->authorizeEdits($this->visibleGroups(), array_keys($propertyValues));

        $contactType = $this->contact()->contactType;
        if ($propertyValues !== [] && $contactType !== null) {
            app(CrmPropertyValueValidator::class)->validate(
                $contactType,
                $propertyValues,
                null,
                $this->contact()->additionalTypes
            );
        }
    }
}
