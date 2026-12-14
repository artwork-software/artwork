<?php

namespace Tests\Feature\Settings;

use Artwork\Modules\Area\Models\Area;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Models\CrmPropertyGroup;
use Artwork\Modules\Crm\Models\CrmPropertyValue;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\Room\Models\RoomCategory;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Überarbeitete Einstellungsseiten „Räume & Areale“ und „CRM-Einstellungen“: Vorgabe für die
 * Dispositionsrelevanz, Zahlen für die Löschrückfragen, vorab erkennbare Löschsperren und Rückmeldungen.
 */
final class RoomAndCrmSettingsUxTest extends FeatureTestCase
{
    // --- Räume ------------------------------------------------------------------------------------------

    #[Test]
    public function a_new_room_without_the_field_is_relevant_for_disposition(): void
    {
        $this->actingAsUserWith([PermissionEnum::ROOM_UPDATE->value]);
        $area = Area::factory()->create();

        $this->post(route('rooms.store'), ['name' => 'Studiobühne', 'area_id' => $area->id])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('areas.management'))
            ->assertSessionHas('success');

        $room = Room::query()->where('name', 'Studiobühne')->firstOrFail();
        $this->assertTrue($room->relevant_for_disposition);
        $this->assertFalse($room->everyone_can_book);
        $this->assertFalse($room->temporary);
    }

    #[Test]
    public function a_new_room_keeps_an_explicit_false_for_disposition(): void
    {
        $this->actingAsUserWith([PermissionEnum::ROOM_UPDATE->value]);
        $area = Area::factory()->create();

        $this->post(route('rooms.store'), [
            'name' => 'Lager',
            'area_id' => $area->id,
            'relevant_for_disposition' => false,
        ])->assertSessionHasNoErrors();
        $this->post(route('rooms.store'), [
            'name' => 'Foyer',
            'area_id' => $area->id,
            'relevant_for_disposition' => true,
        ])->assertSessionHasNoErrors();

        $this->assertFalse(Room::query()->where('name', 'Lager')->firstOrFail()->relevant_for_disposition);
        $this->assertTrue(Room::query()->where('name', 'Foyer')->firstOrFail()->relevant_for_disposition);
    }

    #[Test]
    public function rooms_created_without_the_controller_follow_the_database_default(): void
    {
        $room = Room::factory()->create();

        $this->assertTrue($room->fresh()->relevant_for_disposition);
    }

    #[Test]
    public function a_duplicated_room_keeps_the_setting_of_its_source(): void
    {
        $this->actingAsUserWith([PermissionEnum::ROOM_UPDATE->value]);
        $room = Room::factory()->create(['name' => 'Werkstatt', 'relevant_for_disposition' => false]);

        $this->post(route('rooms.duplicate', $room))->assertRedirect()->assertSessionHas('success');

        $copy = Room::query()->where('area_id', $room->area_id)->whereKeyNot($room->id)->firstOrFail();
        $this->assertFalse($copy->relevant_for_disposition);
    }

    #[Test]
    public function editing_a_room_does_not_touch_the_setting_unless_it_is_sent(): void
    {
        $this->actingAsUserWith([PermissionEnum::ROOM_UPDATE->value]);
        $room = Room::factory()->create(['relevant_for_disposition' => false]);

        $this->patch(route('rooms.update', $room), ['name' => 'Umbenannt'])->assertSessionHasNoErrors();

        $this->assertFalse($room->fresh()->relevant_for_disposition);
    }

    #[Test]
    public function a_room_needs_a_name_and_an_area_instead_of_failing(): void
    {
        $this->actingAsUserWith([PermissionEnum::ROOM_UPDATE->value]);

        $this->post(route('rooms.store'), [])->assertSessionHasErrors(['name', 'area_id']);
        $this->post(route('areas.store'), [])->assertSessionHasErrors('name');
        $this->post(route('room_categories.store'), [])->assertSessionHasErrors('name');
        $this->post(route('room_attribute.store'), [])->assertSessionHasErrors('name');
    }

    #[Test]
    public function the_room_page_counts_current_and_upcoming_events_per_room(): void
    {
        $this->actingAsUserWith([PermissionEnum::ROOM_UPDATE->value]);
        $area = Area::factory()->create();
        $busy = Room::factory()->create(['area_id' => $area->id]);
        $quiet = Room::factory()->create(['area_id' => $area->id]);
        Event::factory()->count(2)->create([
            'room_id' => $busy->id,
            'start_time' => now()->addDays(3),
            'end_time' => now()->addDays(3)->addHours(2),
        ]);
        Event::factory()->create([
            'room_id' => $busy->id,
            'start_time' => now()->subHour(),
            'end_time' => now()->addHour(),
        ]);
        Event::factory()->create([
            'room_id' => $busy->id,
            'start_time' => now()->subDays(5),
            'end_time' => now()->subDays(5)->addHours(2),
        ]);
        Event::factory()->create([
            'room_id' => $quiet->id,
            'start_time' => now()->subDays(2),
            'end_time' => now()->subDays(2)->addHour(),
        ]);

        $this->get(route('areas.management'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Areas/AreaManagement')
                ->where('room_event_counts.' . $busy->id, 3)
                ->missing('room_event_counts.' . $quiet->id));
    }

    #[Test]
    public function deleting_rooms_and_areas_moves_them_to_the_trash_and_reports_success(): void
    {
        $this->actingAsUserWith([PermissionEnum::ROOM_UPDATE->value]);
        $area = Area::factory()->create();
        $first = Room::factory()->create(['area_id' => $area->id]);
        $second = Room::factory()->create(['area_id' => $area->id]);

        $this->delete('/rooms/' . $first->id)
            ->assertRedirect(route('areas.management'))
            ->assertSessionHas('success');
        $this->assertSoftDeleted($first);

        $this->delete('/areas/' . $area->id)
            ->assertRedirect(route('areas.management'))
            ->assertSessionHas('success');
        $this->assertSoftDeleted($area);
        $this->assertSoftDeleted($second);
    }

    #[Test]
    public function room_settings_require_the_room_permission(): void
    {
        $this->actingAsUserWith([]);
        $area = Area::factory()->create();
        $room = Room::factory()->create(['area_id' => $area->id]);
        $category = RoomCategory::create(['name' => 'Spielstätte']);

        $this->get(route('areas.management'))->assertForbidden();
        $this->get(route('rooms.move'))->assertForbidden();
        $this->post(route('rooms.store'), ['name' => 'Fremd', 'area_id' => $area->id])->assertForbidden();
        $this->delete('/rooms/' . $room->id)->assertForbidden();
        $this->delete('/areas/' . $area->id)->assertForbidden();
        $this->delete(route('room_categories.destroy', $category))->assertForbidden();
        $this->post(route('rooms.order.new'), ['rooms' => [['id' => $room->id, 'position' => 4]]])
            ->assertForbidden();

        $this->assertDatabaseMissing('rooms', ['name' => 'Fremd']);
        $this->assertNotSoftDeleted($room);
        $this->assertNotSoftDeleted($area);
        $this->assertDatabaseHas('room_categories', ['id' => $category->id]);
    }

    #[Test]
    public function saving_the_room_order_is_all_or_nothing(): void
    {
        $this->actingAsUserWith([PermissionEnum::ROOM_UPDATE->value]);
        $first = Room::factory()->create(['position' => 1]);
        $second = Room::factory()->create(['position' => 2]);

        $this->post(route('rooms.order.new'), [
            'rooms' => [
                ['id' => $second->id, 'position' => 1],
                ['id' => 999999, 'position' => 2],
            ],
        ])->assertSessionHasErrors('rooms');
        $this->assertSame(2, $second->fresh()->position);

        $this->post(route('rooms.order.new'), [
            'rooms' => [
                ['id' => $second->id, 'position' => 1],
                ['id' => $second->id, 'position' => 2],
            ],
        ])->assertSessionHasErrors('rooms.0.id');

        $this->from(route('rooms.move'))->post(route('rooms.order.new'), [
            'rooms' => [
                ['id' => $second->id, 'position' => 1],
                ['id' => $first->id, 'position' => 2],
            ],
        ])->assertRedirect(route('rooms.move'))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(1, $second->fresh()->position);
        $this->assertSame(2, $first->fresh()->position);
    }

    // --- CRM --------------------------------------------------------------------------------------------

    #[Test]
    public function the_crm_settings_list_usage_counts_and_delete_flags(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $type = CrmContactType::factory()->create(['sort_order' => 1]);
        $emptyType = CrmContactType::factory()->create(['sort_order' => 2]);
        $group = CrmPropertyGroup::factory()->create(['sort_order' => 1]);
        $used = CrmProperty::factory()->create(['crm_property_group_id' => $group->id, 'sort_order' => 1]);
        $unused = CrmProperty::factory()->create(['crm_property_group_id' => $group->id, 'sort_order' => 2]);
        $contacts = CrmContact::factory()->count(3)->create(['crm_contact_type_id' => $type->id]);
        $this->fillValue($contacts[0], $used, 'Hamburg');
        $this->fillValue($contacts[1], $used, 'Berlin');
        $this->fillValue($contacts[1], $unused, '');
        $this->fillValue($contacts[2], $used, null);
        $contacts[2]->delete();

        $this->get(route('crm.settings.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('CRM/Settings/Index')
                ->where('contactTypes.0.id', $type->id)
                ->where('contactTypes.0.contacts_count', 2)
                ->where('contactTypes.0.trashed_contacts_count', 1)
                ->where('contactTypes.0.can_delete', false)
                ->where(
                    'contactTypes.0.delete_blocked_reason',
                    __('Contact types with assigned contacts cannot be deleted.')
                )
                ->where('contactTypes.1.id', $emptyType->id)
                ->where('contactTypes.1.contacts_count', 0)
                ->where('contactTypes.1.can_delete', true)
                ->where('contactTypes.1.delete_blocked_reason', null)
                ->where('propertyGroups.0.id', $group->id)
                ->where('propertyGroups.0.properties_count', 2)
                ->where('propertyGroups.0.filled_contacts_count', 2)
                ->where('propertyGroups.0.can_delete', true)
                ->where('propertyGroups.0.delete_blocked_reason', null)
                ->where('propertyGroups.0.properties.0.id', $used->id)
                ->where('propertyGroups.0.properties.0.filled_contacts_count', 2)
                ->where('propertyGroups.0.properties.0.can_delete', true)
                ->where('propertyGroups.0.properties.1.id', $unused->id)
                ->where('propertyGroups.0.properties.1.filled_contacts_count', 0));
    }

    #[Test]
    public function locked_crm_entries_carry_the_reason_and_the_server_still_refuses(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $systemGroup = CrmPropertyGroup::factory()->create(['is_system' => true, 'sort_order' => 1]);
        $mixedGroup = CrmPropertyGroup::factory()->create(['sort_order' => 2]);
        $systemProperty = CrmProperty::factory()->create([
            'crm_property_group_id' => $mixedGroup->id,
            'is_system' => true,
        ]);
        $systemType = CrmContactType::factory()->create(['is_system' => true, 'sort_order' => 1]);
        $trashedOnlyType = CrmContactType::factory()->create(['sort_order' => 2]);
        CrmContact::factory()->create(['crm_contact_type_id' => $trashedOnlyType->id])->delete();

        $this->get(route('crm.settings.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('propertyGroups.0.can_delete', false)
                ->where('propertyGroups.0.delete_blocked_reason', __('System property groups cannot be deleted.'))
                ->where('propertyGroups.1.can_delete', false)
                ->where(
                    'propertyGroups.1.delete_blocked_reason',
                    __('Groups containing system properties cannot be deleted.')
                )
                ->where('propertyGroups.1.properties.0.can_delete', false)
                ->where(
                    'propertyGroups.1.properties.0.delete_blocked_reason',
                    __('System properties cannot be deleted.')
                )
                ->where('contactTypes.0.can_delete', false)
                ->where('contactTypes.0.delete_blocked_reason', __('System contact types cannot be deleted.'))
                ->where('contactTypes.1.contacts_count', 0)
                ->where('contactTypes.1.trashed_contacts_count', 1)
                ->where('contactTypes.1.can_delete', false));

        $refusals = [
            route('crm.groups.destroy', $systemGroup),
            route('crm.groups.destroy', $mixedGroup),
            route('crm.properties.destroy', $systemProperty),
            route('crm.types.destroy', $systemType),
            route('crm.types.destroy', $trashedOnlyType),
        ];
        foreach ($refusals as $url) {
            $this->from(route('crm.settings.index'))
                ->delete($url)
                ->assertRedirect(route('crm.settings.index'))
                ->assertSessionHas('error')
                ->assertSessionMissing('success');
        }

        $this->assertDatabaseHas('crm_property_groups', ['id' => $systemGroup->id]);
        $this->assertDatabaseHas('crm_property_groups', ['id' => $mixedGroup->id]);
        $this->assertDatabaseHas('crm_properties', ['id' => $systemProperty->id]);
        $this->assertNotSoftDeleted($systemType);
        $this->assertNotSoftDeleted($trashedOnlyType);
    }

    #[Test]
    public function deleting_a_crm_property_removes_its_values_and_reports_success(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $property = CrmProperty::factory()->create();
        $contact = CrmContact::factory()->create();
        $this->fillValue($contact, $property, 'Wert');

        $this->from(route('crm.settings.index'))
            ->delete(route('crm.properties.destroy', $property))
            ->assertRedirect(route('crm.settings.index'))
            ->assertSessionHas('success')
            ->assertSessionMissing('error');

        $this->assertDatabaseMissing('crm_properties', ['id' => $property->id]);
        $this->assertDatabaseMissing('crm_property_values', ['crm_property_id' => $property->id]);
        $this->assertDatabaseHas('crm_contacts', ['id' => $contact->id]);
    }

    #[Test]
    public function deleting_a_crm_property_group_removes_its_properties_and_reports_success(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $group = CrmPropertyGroup::factory()->create();
        $property = CrmProperty::factory()->create(['crm_property_group_id' => $group->id]);
        $this->fillValue(CrmContact::factory()->create(), $property, 'Wert');

        $this->from(route('crm.settings.index'))
            ->delete(route('crm.groups.destroy', $group))
            ->assertRedirect(route('crm.settings.index'))
            ->assertSessionHas('success')
            ->assertSessionMissing('error');

        $this->assertDatabaseMissing('crm_property_groups', ['id' => $group->id]);
        $this->assertDatabaseMissing('crm_properties', ['id' => $property->id]);
        $this->assertDatabaseMissing('crm_property_values', ['crm_property_id' => $property->id]);
    }

    #[Test]
    public function deleting_an_unused_contact_type_reports_success(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $type = CrmContactType::factory()->create();

        $this->delete(route('crm.types.destroy', $type))
            ->assertSessionHas('success')
            ->assertSessionMissing('error');

        $this->assertSoftDeleted($type);
    }

    #[Test]
    public function saving_crm_settings_reports_success_only_when_it_worked(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $group = CrmPropertyGroup::factory()->create();
        $systemProperty = CrmProperty::factory()->create([
            'crm_property_group_id' => $group->id,
            'name' => 'E-Mail',
            'is_system' => true,
        ]);

        $this->post(route('crm.groups.store'), ['name' => 'Konditionen'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->post(route('crm.properties.store'), [
            'crm_property_group_id' => $group->id,
            'name' => 'Gage',
            'type' => 'text',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post(route('crm.types.store'), ['name' => 'Agentur'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->patch(route('crm.properties.update', $systemProperty), ['name' => 'Mailadresse'])
            ->assertSessionHas('error')
            ->assertSessionMissing('success');
        $this->assertSame('E-Mail', $systemProperty->fresh()->name);
    }

    #[Test]
    public function crm_settings_reject_missing_fields_instead_of_failing(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $group = CrmPropertyGroup::factory()->create();

        $this->post(route('crm.groups.store'), [])->assertSessionHasErrors('name');
        $this->post(route('crm.types.store'), [])->assertSessionHasErrors('name');
        $this->post(route('crm.properties.store'), [])
            ->assertSessionHasErrors(['crm_property_group_id', 'name', 'type']);
        $this->post(route('crm.properties.store'), ['crm_property_group_id' => $group->id, 'name' => 'Ohne Typ'])
            ->assertSessionHasErrors('type');
        $this->patch(route('crm.groups.reorder'), [])->assertSessionHasErrors('groups');
        $this->patch(route('crm.types.reorder'), [])->assertSessionHasErrors('types');
        $this->patch(route('crm.properties.reorder'), [])->assertSessionHasErrors('properties');

        $this->assertDatabaseMissing('crm_properties', ['name' => 'Ohne Typ']);
    }

    #[Test]
    public function a_crm_property_name_stays_unique(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $existing = CrmProperty::factory()->create(['name' => 'Gage']);

        $this->post(route('crm.properties.store'), [
            'crm_property_group_id' => $existing->crm_property_group_id,
            'name' => 'Gage',
            'type' => 'text',
        ])->assertSessionHasErrors('name')->assertSessionMissing('success');

        $this->assertSame(1, CrmProperty::query()->where('name', 'Gage')->count());
    }

    #[Test]
    public function crm_settings_stay_closed_without_the_manager_permission(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_VIEW->value);
        $group = CrmPropertyGroup::factory()->create();
        $property = CrmProperty::factory()->create(['crm_property_group_id' => $group->id]);
        $type = CrmContactType::factory()->create();

        $this->get(route('crm.settings.index'))->assertForbidden();
        $this->delete(route('crm.properties.destroy', $property))->assertForbidden();
        $this->delete(route('crm.groups.destroy', $group))->assertForbidden();
        $this->delete(route('crm.types.destroy', $type))->assertForbidden();

        $this->assertDatabaseHas('crm_properties', ['id' => $property->id]);
        $this->assertDatabaseHas('crm_property_groups', ['id' => $group->id]);
        $this->assertNotSoftDeleted($type);
    }

    private function fillValue(CrmContact $contact, CrmProperty $property, ?string $value): void
    {
        CrmPropertyValue::query()->create([
            'crm_contact_id' => $contact->id,
            'crm_property_id' => $property->id,
            'value' => $value,
        ]);
    }
}
