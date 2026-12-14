<?php

namespace Tests\Feature\Settings;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\EventProperty;
use Artwork\Modules\Event\Models\EventStatus;
use Artwork\Modules\EventType\Cache\EventTypeArrayCache;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\EventType\Services\EventTypeService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

final class EventTypeStatusPropertySettingsUxTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        EventTypeArrayCache::forgetAll();
    }

    // ---------- Termintypen ----------

    #[Test]
    public function verifiers_are_saved_when_an_event_type_is_created(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->post(route('event_types.store'), [
            'name' => 'Premiere mit Prüfung',
            'abbreviation' => 'PMP',
            'hex_code' => '#FF0000',
            'verification_mode' => 'specific',
            'specific_verifier_id' => $first->id,
            'users' => [['id' => $first->id], ['id' => $second->id]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $eventType = EventType::query()->where('name', 'Premiere mit Prüfung')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            $eventType->verifiers()->pluck('users.id')->all()
        );
        $this->assertSame('specific', $eventType->verification_mode);
        $this->assertSame($first->id, $eventType->specific_verifier_id);
    }

    #[Test]
    public function updating_an_event_type_replaces_its_verifiers(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $old = User::factory()->create();
        $new = User::factory()->create();
        $eventType = EventType::factory()->create(['verification_mode' => 'any']);
        $eventType->verifiers()->attach($old->id);

        $this->patch(route('event_types.update', $eventType), [
            'name' => $eventType->name,
            'verification_mode' => 'any',
            'users' => [['id' => $new->id]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame([$new->id], $eventType->verifiers()->pluck('users.id')->all());
    }

    #[Test]
    public function new_event_types_are_appended_to_the_order(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $highestPosition = (int) EventType::query()->max('position');

        $this->post(route('event_types.store'), [
            'name' => 'Ganz neuer Typ',
            'abbreviation' => 'GNT',
        ])->assertSessionHasNoErrors();

        $this->assertSame(
            $highestPosition + 1,
            EventType::query()->where('name', 'Ganz neuer Typ')->firstOrFail()->position
        );
    }

    #[Test]
    public function event_types_can_be_reordered_and_lists_follow_the_order(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $a = EventType::factory()->create(['name' => 'Reihenfolge A']);
        $b = EventType::factory()->create(['name' => 'Reihenfolge B']);
        $c = EventType::factory()->create(['name' => 'Reihenfolge C']);
        $otherIds = EventType::query()->whereKeyNot([$a->id, $b->id, $c->id])->pluck('id')->all();

        $this->patch(route('event_types.reorder'), ['ids' => [$c->id, $a->id, $b->id, ...$otherIds]])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(1, $c->refresh()->position);
        $this->assertSame(2, $a->refresh()->position);
        $this->assertSame(3, $b->refresh()->position);

        $expected = [$c->id, $a->id, $b->id];
        $this->assertSame($expected, array_slice(EventType::all()->pluck('id')->all(), 0, 3));
        $this->assertSame(
            $expected,
            array_slice(EventType::query()->select(['id', 'name'])->get()->pluck('id')->all(), 0, 3)
        );
        $this->assertSame(
            $expected,
            array_slice(app(EventTypeService::class)->getAll()->pluck('id')->all(), 0, 3)
        );

        $page = $this->get(route('event_types.management'))->assertOk();
        $this->assertSame($expected, array_slice($this->prop($page, 'event_types')->pluck('id')->all(), 0, 3));
    }

    #[Test]
    public function the_position_order_does_not_break_aggregates_or_explicit_sorting(): void
    {
        $first = EventType::factory()->create(['name' => 'ZZZ Sortiertest', 'position' => 0]);
        $second = EventType::factory()->create(['name' => 'AAA Sortiertest', 'position' => 9999]);
        $ids = [$first->id, $second->id];

        $query = EventType::query()->whereKey($ids);
        $this->assertSame($ids, $query->get()->pluck('id')->all());
        // derselbe Builder nach get(): das ORDER BY darf nicht an der Abfrage hängen bleiben
        $this->assertSame(2, $query->count());
        $this->assertTrue($query->exists());
        $this->assertSame(9999, (int) $query->max('position'));
        $this->assertSame(
            [$second->id, $first->id],
            EventType::query()->whereKey($ids)->orderBy('name')->get()->pluck('id')->all()
        );
        $this->assertSame($first->id, EventType::query()->whereKey($ids)->first()->id);
    }

    #[Test]
    public function reordering_event_types_requires_the_event_settings_permission(): void
    {
        $this->actingAs(User::factory()->create());
        $eventType = EventType::factory()->create(['position' => 77]);

        $this->patch(route('event_types.reorder'), ['ids' => [$eventType->id]])->assertForbidden();

        $this->assertSame(77, $eventType->refresh()->position);
    }

    #[Test]
    public function reordering_event_types_rejects_unknown_and_duplicate_ids(): void
    {
        $this->actingAsAdmin();
        $eventType = EventType::factory()->create(['position' => 77]);

        $this->patch(route('event_types.reorder'), ['ids' => [$eventType->id, 99999999]])
            ->assertSessionHasErrors('ids.1');
        $this->patch(route('event_types.reorder'), ['ids' => [$eventType->id, $eventType->id]])
            ->assertSessionHasErrors();

        $this->assertSame(77, $eventType->refresh()->position);
    }

    #[Test]
    public function event_type_names_are_unique_but_existing_duplicates_stay_editable(): void
    {
        $this->actingAsAdmin();
        $existing = EventType::factory()->create(['name' => 'Gastspiel']);
        $duplicate = EventType::factory()->create(['name' => 'Gastspiel']);
        $other = EventType::factory()->create(['name' => 'Lesung']);

        $this->post(route('event_types.store'), ['name' => ' gastspiel ', 'abbreviation' => 'GS'])
            ->assertSessionHasErrors('name');
        $this->patch(route('event_types.update', $other), ['name' => 'Gastspiel', 'users' => []])
            ->assertSessionHasErrors('name');
        $this->assertSame('Lesung', $other->refresh()->name);

        // unveränderter Name: die alte Dublette lässt sich weiter bearbeiten
        $this->patch(route('event_types.update', $duplicate), [
            'name' => 'Gastspiel',
            'abbreviation' => 'GSP',
            'users' => [],
        ])->assertSessionHasNoErrors();
        $this->assertSame('GSP', $duplicate->refresh()->abbreviation);
        $this->assertSame('Gastspiel', $existing->refresh()->name);
    }

    #[Test]
    public function event_type_index_carries_usage_counts_and_marks_the_standard_type(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $standard = $this->standardEventType();
        $eventType = EventType::factory()->create();
        Event::factory()->count(2)->create(['event_type_id' => $eventType->id]);
        Event::factory()->create(['event_type_id' => $eventType->id])->delete();

        $eventTypes = $this->prop($this->get(route('event_types.management'))->assertOk(), 'event_types');

        $row = $eventTypes->firstWhere('id', $eventType->id);
        $this->assertSame(2, $row['events_count']);
        $this->assertFalse($row['is_standard']);
        $this->assertTrue($eventTypes->firstWhere('id', $standard->id)['is_standard']);
    }

    #[Test]
    public function the_standard_event_type_cannot_be_deleted_and_reports_why(): void
    {
        $this->actingAsAdmin();
        $standard = $this->standardEventType();

        $this->from(route('event_types.management'))
            ->delete(route('event_types.destroy', $standard))
            ->assertRedirect(route('event_types.management'))
            ->assertSessionHas('error');

        $this->assertModelExists($standard);
    }

    // ---------- Terminstatus ----------

    #[Test]
    public function a_new_status_becomes_the_default_when_there_is_none(): void
    {
        $this->actingAsAdmin();
        EventStatus::query()->update(['default' => false]);

        $this->post(route('event_status.store'), ['name' => 'Angefragt neu', 'color' => '#111111', 'default' => false])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $created = EventStatus::query()->where('name', 'Angefragt neu')->firstOrFail();
        $this->assertSame([$created->id], $this->defaultStatusIds());
    }

    #[Test]
    public function there_is_exactly_one_default_status_after_create_update_and_set_default(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        EventStatus::query()->update(['default' => false]);
        $first = EventStatus::factory()->create(['default' => true]);
        $second = EventStatus::factory()->create(['default' => false]);

        $this->post(route('event_status.store'), ['name' => 'Neu Standard', 'color' => '#222222', 'default' => true])
            ->assertSessionHasNoErrors();
        $created = EventStatus::query()->where('name', 'Neu Standard')->firstOrFail();
        $this->assertSame([$created->id], $this->defaultStatusIds());

        $this->patch(route('event_status.update', $second), [
            'id' => $second->id,
            'name' => $second->name,
            'color' => '#333333',
            'default' => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame([$second->id], $this->defaultStatusIds());

        $this->patch(route('event_status.set_default', $first))->assertRedirect()->assertSessionHas('success');
        $this->assertSame([$first->id], $this->defaultStatusIds());
    }

    #[Test]
    public function the_default_status_cannot_be_unset_without_choosing_another_one(): void
    {
        $this->actingAsAdmin();
        EventStatus::query()->update(['default' => false]);
        $default = EventStatus::factory()->create(['name' => 'Fest', 'default' => true]);

        $this->patch(route('event_status.update', $default), [
            'id' => $default->id,
            'name' => 'Fest gebucht',
            'color' => '#444444',
            'default' => false,
        ])->assertSessionHasErrors('default');

        $default->refresh();
        $this->assertTrue($default->default);
        $this->assertSame('Fest', $default->name);
    }

    #[Test]
    public function setting_the_default_status_requires_the_event_settings_permission(): void
    {
        $this->actingAs(User::factory()->create());
        EventStatus::query()->update(['default' => false]);
        $default = EventStatus::factory()->create(['default' => true]);
        $other = EventStatus::factory()->create(['default' => false]);

        $this->patch(route('event_status.set_default', $other))->assertForbidden();

        $this->assertSame([$default->id], $this->defaultStatusIds());
    }

    #[Test]
    public function the_default_status_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        EventStatus::query()->update(['default' => false]);
        $default = EventStatus::factory()->create(['default' => true]);
        EventStatus::factory()->create(['default' => false]);
        $event = Event::factory()->create(['event_status_id' => $default->id]);

        $this->from(route('event_status.management'))
            ->delete(route('event_status.delete', $default))
            ->assertRedirect(route('event_status.management'))
            ->assertSessionHas('error');

        $this->assertModelExists($default);
        $this->assertSame($default->id, $event->refresh()->event_status_id);
    }

    #[Test]
    public function deleting_a_status_moves_its_events_to_the_default_status(): void
    {
        $this->actingAsAdmin();
        EventStatus::query()->update(['default' => false]);
        // der Standard steht absichtlich nicht vorn in der Reihenfolge
        EventStatus::factory()->create(['default' => false, 'order' => 1]);
        $default = EventStatus::factory()->create(['default' => true, 'order' => 90]);
        $status = EventStatus::factory()->create(['default' => false, 'order' => 2]);
        $event = Event::factory()->create(['event_status_id' => $status->id]);
        $trashedEvent = Event::factory()->create(['event_status_id' => $status->id]);
        $trashedEvent->delete();

        $this->delete(route('event_status.delete', $status))->assertRedirect()->assertSessionHas('success');

        $this->assertModelMissing($status);
        $this->assertSame($default->id, $event->refresh()->event_status_id);
        $this->assertSame($default->id, Event::withTrashed()->findOrFail($trashedEvent->id)->event_status_id);
    }

    #[Test]
    public function event_status_index_carries_usage_counts(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $status = EventStatus::factory()->create();
        $unused = EventStatus::factory()->create();
        Event::factory()->count(3)->create(['event_status_id' => $status->id]);
        Event::factory()->create(['event_status_id' => $status->id])->delete();

        $statuses = $this->prop($this->get(route('event_status.management'))->assertOk(), 'eventStatuses');

        $this->assertSame(3, $statuses->firstWhere('id', $status->id)['events_count']);
        $this->assertSame(0, $statuses->firstWhere('id', $unused->id)['events_count']);
    }

    #[Test]
    public function event_status_names_are_unique_but_existing_duplicates_stay_editable(): void
    {
        $this->actingAsAdmin();
        EventStatus::factory()->create(['name' => 'Bestätigt']);
        $duplicate = EventStatus::factory()->create(['name' => 'Bestätigt', 'color' => '#111111']);
        $other = EventStatus::factory()->create(['name' => 'Abgesagt']);

        $this->post(route('event_status.store'), ['name' => 'bestätigt', 'color' => '#123456', 'default' => false])
            ->assertSessionHasErrors('name');
        $this->patch(route('event_status.update', $other), [
            'id' => $other->id,
            'name' => 'Bestätigt',
            'color' => '#123456',
            'default' => false,
        ])->assertSessionHasErrors('name');

        $this->patch(route('event_status.update', $duplicate), [
            'id' => $duplicate->id,
            'name' => 'Bestätigt',
            'color' => '#abcdef',
            'default' => false,
        ])->assertSessionHasNoErrors();
        $this->assertSame('#abcdef', $duplicate->refresh()->color);
    }

    #[Test]
    public function reordering_event_statuses_validates_its_payload(): void
    {
        $this->actingAsAdmin();
        $status = EventStatus::factory()->create(['order' => 4]);

        $this->patch(route('event_status.reorder'), [
            'eventStatuses' => [['id' => 99999999, 'order' => 1]],
        ])->assertSessionHasErrors('eventStatuses.0.id');
        $this->patch(route('event_status.reorder'), [])->assertSessionHasErrors('eventStatuses');

        $this->assertSame(4, $status->refresh()->order);
    }

    // ---------- Termineigenschaften ----------

    #[Test]
    public function event_properties_can_be_reordered_and_lists_follow_the_order(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $a = EventProperty::factory()->create(['name' => 'Eigenschaft A']);
        $b = EventProperty::factory()->create(['name' => 'Eigenschaft B']);
        $c = EventProperty::factory()->create(['name' => 'Eigenschaft C']);
        $this->assertSame($a->refresh()->position + 1, $b->refresh()->position);
        $otherIds = EventProperty::query()->whereKeyNot([$a->id, $b->id, $c->id])->pluck('id')->all();

        $this->patch(
            route('event_settings.event_properties.reorder'),
            ['ids' => [$b->id, $c->id, $a->id, ...$otherIds]]
        )->assertSessionHasNoErrors()->assertRedirect();

        $expected = [$b->id, $c->id, $a->id];
        $this->assertSame($expected, array_slice(EventProperty::all()->pluck('id')->all(), 0, 3));

        $page = $this->get(route('event_settings.event_properties.index'))->assertOk();
        $this->assertSame(
            $expected,
            array_slice($this->prop($page, 'event_properties')->pluck('id')->all(), 0, 3)
        );
    }

    #[Test]
    public function reordering_event_properties_requires_the_event_settings_permission(): void
    {
        $this->actingAs(User::factory()->create());
        $property = EventProperty::factory()->create(['position' => 55]);

        $this->patch(route('event_settings.event_properties.reorder'), ['ids' => [$property->id]])
            ->assertForbidden();

        $this->assertSame(55, $property->refresh()->position);
    }

    #[Test]
    public function event_property_index_carries_usage_counts(): void
    {
        $this->actingAsUserWith([PermissionEnum::EVENT_SETTINGS_UPDATE->value]);
        $property = EventProperty::factory()->create();
        $unused = EventProperty::factory()->create();
        foreach (Event::factory()->count(2)->create() as $event) {
            $event->eventProperties()->attach($property->id);
        }

        $properties = $this->prop(
            $this->get(route('event_settings.event_properties.index'))->assertOk(),
            'event_properties'
        );

        $this->assertSame(2, $properties->firstWhere('id', $property->id)['events_count']);
        $this->assertSame(0, $properties->firstWhere('id', $unused->id)['events_count']);
    }

    #[Test]
    public function event_property_names_are_unique_but_existing_duplicates_stay_editable(): void
    {
        $this->actingAsAdmin();
        EventProperty::factory()->create(['name' => 'Mit Publikum']);
        $duplicate = EventProperty::factory()->create(['name' => 'Mit Publikum']);
        $other = EventProperty::factory()->create(['name' => 'Hybrid']);

        $this->post(route('event_settings.event_properties.store'), ['name' => ' mit publikum', 'icon' => 'IconStar'])
            ->assertSessionHasErrors('name');
        $this->patch(route('event_settings.event_properties.update', $other), [
            'id' => $other->id,
            'name' => 'Mit Publikum',
            'icon' => 'IconStar',
        ])->assertSessionHasErrors('name');

        $this->patch(route('event_settings.event_properties.update', $duplicate), [
            'id' => $duplicate->id,
            'name' => 'Mit Publikum',
            'icon' => 'IconUsers',
        ])->assertSessionHasNoErrors();
        $this->assertSame('IconUsers', $duplicate->refresh()->icon);

        $this->post(route('event_settings.event_properties.store'), ['name' => 'Laut', 'icon' => 'IconVolume'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertDatabaseHas('event_properties', ['name' => 'Laut', 'icon' => 'IconVolume']);
    }

    #[Test]
    public function deleting_an_event_property_detaches_it_from_its_events(): void
    {
        $this->actingAsAdmin();
        $property = EventProperty::factory()->create();
        $event = Event::factory()->create();
        $event->eventProperties()->attach($property->id);

        $this->delete(route('event_settings.event_properties.delete', $property))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertModelMissing($property);
        $this->assertDatabaseMissing('event_event_property', ['event_property_id' => $property->id]);
        $this->assertModelExists($event);
    }

    private function standardEventType(): EventType
    {
        return EventType::query()->find(1) ?? EventType::factory()->create(['id' => 1]);
    }

    /**
     * @return array<int, int>
     */
    private function defaultStatusIds(): array
    {
        return EventStatus::query()->where('default', true)->pluck('id')->all();
    }

    /**
     * Listen-Prop einer Inertia-Seite als Collection von Arrays.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function prop(TestResponse $response, string $key): Collection
    {
        return collect($response->inertiaPage()['props'][$key])
            ->map(static fn (mixed $row): array => json_decode(json_encode($row), true));
    }
}
