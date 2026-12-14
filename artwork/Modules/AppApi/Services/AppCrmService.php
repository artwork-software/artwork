<?php

namespace Artwork\Modules\AppApi\Services;

use Artwork\Modules\AppApi\Support\PublicFileUrl;
use Artwork\Modules\Crm\Enums\CrmContactChannelEnum;
use Artwork\Modules\Crm\Enums\CrmPropertyTypeEnum;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmContactTypeProperty;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Models\CrmPropertyGroup;
use Artwork\Modules\Crm\Models\CrmPropertyValue;
use Artwork\Modules\Crm\Services\CrmContactService;
use Artwork\Modules\Crm\Services\CrmContactTypeService;
use Artwork\Modules\Crm\Services\CrmPropertyGroupService;
use Artwork\Modules\Crm\Support\CrmPropertyValueFormat;
use Artwork\Modules\ModuleSettings\Services\ModuleSettingsService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\URL;

/**
 * The CRM as the web shows it (CrmController index/show): the active contact types with the property groups
 * the user sees (confidential ones need a grant), contacts per type, and what the user may change. Settings,
 * import, export, duplicates, the trash, type changes and room types stay in the web.
 */
class AppCrmService
{
    public function __construct(
        private readonly ModuleSettingsService $moduleSettingsService,
        private readonly CrmPropertyGroupService $propertyGroups,
        private readonly CrmContactTypeService $contactTypes,
        private readonly CrmContactService $contacts,
    ) {
    }

    /** Mirrors the routes' module and permission gate, so the app never shows a CRM that answers 403. */
    public function canViewCrm(User $user): bool
    {
        return $this->moduleSettingsService->isModuleOpenFor($user, 'crm')
            && $user->can(PermissionEnum::CRM_VIEW->value);
    }

    /** CRM access and a visible property group: the gate of a property file's download. */
    public function canSeeProperty(User $user, CrmProperty $property): bool
    {
        return $this->canViewCrm($user)
            && in_array($property->id, $this->propertyGroups->visiblePropertyIdsFor($user), true);
    }

    /**
     * @return array{types: list<array<string, mixed>>, can_manage: bool}
     */
    public function types(User $user): array
    {
        $groups = $this->propertyGroups->visibleGroupsFor($user);

        return [
            'types' => $this->contactTypes->getActive()
                ->load('properties')
                ->map(fn (CrmContactType $type): array => [
                    'id' => $type->id,
                    'name' => $type->name,
                    'slug' => $type->slug,
                    'icon' => $type->icon ?: null,
                    'color' => $type->color ?: null,
                    'is_mirrored' => CrmSystemContactTypeEnum::isMirrored($type->slug),
                    'groups' => $this->groupsOf($type, $groups),
                ])
                ->values()
                ->all(),
            'can_manage' => $user->can(PermissionEnum::CRM_MANAGER->value),
        ];
    }

    /**
     * One page of a type's contacts, searched (name and text values) and filtered like the web list.
     *
     * @param array<int|string, mixed> $filters {propertyId: value|list<value>}
     * @return array{contacts: list<array<string, mixed>>, meta: array{current_page: int, last_page: int, total: int}}
     */
    public function contactPage(User $user, CrmContactType $type, string $search, array $filters, int $perPage): array
    {
        $type->load('properties');
        $visibleIds = $this->visibleTypePropertyIds($type, $this->propertyGroups->visibleGroupsFor($user));
        $page = $this->contacts->getByType($type->id, $search, $perPage, $filters, $visibleIds);
        $listedIds = $type->properties
            ->filter(fn (CrmProperty $property): bool => $this->pivotOf($property)->show_in_list
                && in_array($property->id, $visibleIds, true))
            ->map(static fn (CrmProperty $property): int => $property->id)
            ->all();

        return [
            'contacts' => collect($page->items())
                ->map(fn (CrmContact $contact): array => [
                    ...$this->basics($contact),
                    'values' => $this->values($user, $contact, $listedIds),
                ])
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ];
    }

    /**
     * The contact with the values of its type's properties the user sees, and what the user may do on it.
     *
     * @param Collection<int, CrmPropertyGroup>|null $visibleGroups the user's, when the request has loaded them
     * @return array<string, mixed>
     */
    public function contact(User $user, CrmContact $contact, ?Collection $visibleGroups = null): array
    {
        $contact->refresh()->load(['contactType.properties', 'propertyValues.property']);
        $type = $contact->contactType;
        $visibleIds = $type === null ? [] : $this->visibleTypePropertyIds(
            $type,
            $visibleGroups ?? $this->propertyGroups->visibleGroupsFor($user),
        );
        $mayManage = $user->can(PermissionEnum::CRM_MANAGER->value) && !$contact->isMirrored();

        return [
            ...$this->basics($contact, $visibleIds),
            'type' => $type === null ? null : [
                'id' => $type->id,
                'name' => $type->name,
                'slug' => $type->slug,
                'color' => $type->color ?: null,
                'icon' => $type->icon ?: null,
            ],
            'values' => $this->values($user, $contact, $visibleIds),
            'can_edit' => !$contact->isMirrored(),
            'can_delete' => $mayManage,
            'can_change_active' => $mayManage,
        ];
    }

    /**
     * @param list<int>|null $visibleIds null: the loaded values are already the visible ones
     * @return array<string, mixed>
     */
    private function basics(CrmContact $contact, ?array $visibleIds = null): array
    {
        $imagePath = $contact->uploadedProfileImagePath();

        return [
            'id' => $contact->id,
            'display_name' => $contact->display_name,
            'type_id' => $contact->crm_contact_type_id,
            'is_active' => $contact->is_active,
            'is_mirrored' => $contact->isMirrored(),
            'photo_url' => $imagePath === null ? null : PublicFileUrl::for($imagePath),
            'email' => $this->channelValue($contact, CrmContactChannelEnum::EMAIL, $visibleIds),
            'phone' => $this->channelValue($contact, CrmContactChannelEnum::PHONE, $visibleIds),
        ];
    }

    /**
     * @param list<int>|null $visibleIds
     */
    private function channelValue(CrmContact $contact, CrmContactChannelEnum $channel, ?array $visibleIds): ?string
    {
        $value = $contact->propertyValues
            ->first(static fn (CrmPropertyValue $value): bool => $value->property?->name === $channel->propertyName()
                && ($visibleIds === null || in_array($value->crm_property_id, $visibleIds, true)))
            ?->value;

        return $value === null || trim($value) === '' ? null : $value;
    }

    /**
     * Stored values of these properties: `value` is the stored text (number as written, date Y-m-d, checkbox
     * "1"/"0", the file name of an upload), `values` the options a multiselect holds, `url` a short-lived link to
     * an upload's file.
     *
     * @param list<int> $propertyIds
     * @return list<array{property_id: int, value: string|null, values: list<string>, url: string|null}>
     */
    private function values(User $user, CrmContact $contact, array $propertyIds): array
    {
        return $contact->propertyValues
            ->filter(static fn (CrmPropertyValue $value): bool => in_array($value->crm_property_id, $propertyIds, true)
                && $value->property !== null
                && $value->value !== null
                && $value->value !== '')
            ->map(static function (CrmPropertyValue $value) use ($user, $contact): array {
                $property = $value->property;
                $isMultiple = CrmPropertyValueFormat::isMultiple($property);
                $isUpload = $property?->type === CrmPropertyTypeEnum::UPLOAD;

                return [
                    'property_id' => $value->crm_property_id,
                    'value' => match (true) {
                        $isMultiple => null,
                        $isUpload => $value->file_name ?? basename($value->value),
                        default => $value->value,
                    },
                    'values' => $isMultiple ? CrmPropertyValueFormat::decode($value->value) : [],
                    'url' => $isUpload ? URL::temporarySignedRoute(
                        'app.v1.crm-files.download',
                        now()->addMinutes(30),
                        ['crmContact' => $contact->id, 'crmProperty' => $value->crm_property_id, 'user' => $user->id],
                    ) : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * The web contact page's layout: visible groups holding properties of the type, groups and fields in the
     * order the type gives them (its pivot sort_order).
     *
     * @param Collection<int, CrmPropertyGroup> $groups
     * @return list<array<string, mixed>>
     */
    private function groupsOf(CrmContactType $type, Collection $groups): array
    {
        $groupOrder = $type->properties->pluck('crm_property_group_id')->unique()->values()->flip();

        return $groups
            ->filter(static fn (CrmPropertyGroup $group): bool => $groupOrder->has($group->id))
            ->sortBy(static fn (CrmPropertyGroup $group): int => $groupOrder->get($group->id))
            ->map(fn (CrmPropertyGroup $group): array => [
                'id' => $group->id,
                'name' => $group->name,
                'icon' => $group->icon ?: null,
                'is_confidential' => $group->is_confidential,
                'can_edit' => $group->getAttribute('can_edit') === true,
                'properties' => $type->properties
                    ->where('crm_property_group_id', $group->id)
                    ->map(fn (CrmProperty $property): array => $this->propertyDefinition($property))
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function propertyDefinition(CrmProperty $property): array
    {
        $pivot = $this->pivotOf($property);

        return [
            'id' => $property->id,
            'name' => $property->name,
            'type' => $property->type->value,
            'channel' => CrmContactChannelEnum::fromPropertyName($property->name)?->value,
            'options' => CrmPropertyValueFormat::options($property),
            'multiselect_display' => $property->multiselect_display === 'dropdown' ? 'dropdown' : 'checkboxes',
            'tooltip' => $property->tooltip_text ?: null,
            'is_required' => $pivot->is_required,
            'show_in_list' => $pivot->show_in_list,
            'is_filterable' => $pivot->is_filterable,
        ];
    }

    /**
     * The type's properties in groups the user sees (CrmController::index's allowed properties).
     *
     * @param Collection<int, CrmPropertyGroup> $visibleGroups
     * @return list<int>
     */
    private function visibleTypePropertyIds(CrmContactType $type, Collection $visibleGroups): array
    {
        return array_values(array_intersect(
            $type->properties->map(static fn (CrmProperty $property): int => $property->id)->all(),
            $this->propertyGroups->propertyIdsOf($visibleGroups),
        ));
    }

    /** The type's settings of a property loaded through CrmContactType::properties. */
    private function pivotOf(CrmProperty $property): CrmContactTypeProperty
    {
        $pivot = $property->getRelation('pivot');
        if (!$pivot instanceof CrmContactTypeProperty) {
            throw new \LogicException('The property was not loaded through its contact type.');
        }

        return $pivot;
    }
}
