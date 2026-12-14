<?php

namespace Artwork\Modules\Crm\Http\Requests;

use Artwork\Modules\Crm\Models\CrmPropertyGroup;
use Artwork\Modules\Crm\Rules\SafeCrmLinkValue;
use Artwork\Modules\Crm\Services\CrmPropertyGroupService;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A contact as the CRM forms send it. The profile image comes only through its upload endpoint, never as a
 * free path into the public disk; which property values the user may send follows the property groups.
 */
abstract class CrmContactRequest extends FormRequest
{
    /** @var Collection<int, CrmPropertyGroup>|null */
    private ?Collection $visibleGroups = null;

    /**
     * @return array<string, mixed>
     */
    protected function propertyValueRules(): array
    {
        return [
            'property_values' => ['array'],
            'property_values.*' => ['nullable', new SafeCrmLinkValue()],
        ];
    }

    /**
     * @return array<int|string, mixed> {propertyId: value}
     */
    public function propertyValues(): array
    {
        return $this->validated('property_values', []);
    }

    /**
     * The property groups the user sees, loaded once for the validation and the response.
     *
     * @return Collection<int, CrmPropertyGroup>
     */
    public function visibleGroups(): Collection
    {
        return $this->visibleGroups ??= app(CrmPropertyGroupService::class)->visibleGroupsFor($this->actor());
    }

    protected function actor(): User
    {
        $user = $this->user();
        if (!$user instanceof User) {
            throw new AuthenticationException();
        }

        return $user;
    }
}
