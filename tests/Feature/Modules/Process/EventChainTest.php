<?php

namespace Tests\Feature\Modules\Process;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\EventStatus;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Process\Actions\OfferFollowUpEventAction as FollowUp;
use Artwork\Modules\Process\Conditions\EventTypeCondition;
use Artwork\Modules\Process\Conditions\RoomCondition;
use Artwork\Modules\Process\Models\ProcessRule;
use Artwork\Modules\Process\Services\ProcessRuleService;
use Artwork\Modules\Process\Triggers\EventCreatedTrigger;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Prozessbaukasten 1.0: Regeln verwalten, passende Terminketten finden, Folgetermine vorbelegen und
 * Termine einer Kette kennzeichnen. Es wird nie ein Termin ohne Bestätigung angelegt.
 */
final class EventChainTest extends FeatureTestCase
{
    private EventType $showType;
    private EventType $setupType;
    private Room $hall;
    private Room $studio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->showType = EventType::factory()->create(['name' => 'Veranstaltung']);
        $this->setupType = EventType::factory()->create(['name' => 'Abbau']);
        $this->hall = Room::factory()->create(['name' => 'Saal']);
        $this->studio = Room::factory()->create(['name' => 'Studio']);
        app(ProcessRuleService::class)->flushCache();
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function followUp(array $overrides = []): array
    {
        return ['type' => FollowUp::KEY, 'params' => array_replace([
            'label' => 'Abbau',
            'event_type_mode' => FollowUp::MODE_SPECIFIC,
            'event_type_id' => $this->setupType->id,
            'status_mode' => FollowUp::MODE_NONE,
            'room_mode' => FollowUp::MODE_SAME,
            'day_offset' => 0,
            'time_mode' => FollowUp::TIME_TIMES,
            'start_mode' => FollowUp::AT_OFFSET_END,
            'start_offset' => 0,
            'end_mode' => FollowUp::AT_DURATION,
            'duration' => 120,
            'copy_name' => true,
            'copy_project' => true,
            'copy_description' => false,
            'copy_properties' => false,
        ], $overrides)];
    }

    /**
     * @param array<int, array<string, mixed>>|null $actions
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function rulePayload(?array $actions = null, array $overrides = []): array
    {
        return array_replace([
            'name' => 'Veranstaltung Saal',
            'trigger' => EventCreatedTrigger::KEY,
            'is_active' => true,
            'conditions' => [
                ['type' => EventTypeCondition::KEY, 'params' => ['mode' => 'selected', 'ids' => [$this->showType->id]]],
                ['type' => RoomCondition::KEY, 'params' => ['mode' => 'all']],
            ],
            'actions' => $actions ?? [$this->followUp()],
            'options' => ['reference' => FollowUp::REFERENCE_TRIGGER],
        ], $overrides);
    }

    /**
     * @param array<int, array<string, mixed>>|null $actions
     * @param array<string, mixed> $overrides
     */
    private function createRule(?array $actions = null, array $overrides = []): ProcessRule
    {
        $this->postJson(route('tool.processes.store'), $this->rulePayload($actions, $overrides))->assertRedirect();

        return ProcessRule::query()->latest('id')->firstOrFail();
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function showEvent(array $overrides = []): Event
    {
        return Event::factory()->create(array_replace([
            'event_type_id' => $this->showType->id,
            'room_id' => $this->hall->id,
            'start_time' => '2027-03-12 19:30:00',
            'end_time' => '2027-03-12 22:30:00',
            'eventName' => 'Hamlet',
            'allDay' => false,
            'is_series' => false,
            'project_id' => null,
        ], $overrides));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function chains(?int $eventTypeId, ?int $roomId): array
    {
        return $this->postJson(route('event-chains.match'), [
            'items' => [['key' => 'a', 'event_type_id' => $eventTypeId, 'room_id' => $roomId]],
        ])->assertOk()->json('chains.a');
    }

    // ---------- Regeln verwalten ----------

    #[Test]
    public function admin_stores_a_rule_with_cleaned_parameters(): void
    {
        $this->actingAsAdmin();

        $rule = $this->createRule([$this->followUp(['start_time' => '08:00', 'unknown' => 'x'])]);

        $this->assertSame('Veranstaltung Saal', $rule->name);
        $this->assertSame(FollowUp::REFERENCE_TRIGGER, $rule->options['reference']);
        $params = $rule->actions[0]['params'];
        // Felder, die wegen der gewählten Modi nicht gelten, und unbekannte Schlüssel werden nicht gespeichert
        $this->assertArrayNotHasKey('start_time', $params);
        $this->assertArrayNotHasKey('unknown', $params);
        $this->assertArrayNotHasKey('event_status_id', $params);
        $this->assertSame(120, $params['duration']);
    }

    #[Test]
    public function rule_without_action_or_with_invalid_parameters_is_rejected(): void
    {
        $this->actingAsAdmin();

        $this->postJson(route('tool.processes.store'), $this->rulePayload([]))
            ->assertStatus(422)->assertJsonValidationErrors(['actions']);

        $this->postJson(route('tool.processes.store'), $this->rulePayload([
            $this->followUp(['start_mode' => FollowUp::AT_FIXED, 'start_time' => '25:00']),
        ]))->assertStatus(422)->assertJsonValidationErrors(['actions.0.params.start_time']);

        $this->postJson(route('tool.processes.store'), $this->rulePayload([
            $this->followUp(['event_type_id' => 999999]),
        ]))->assertStatus(422)->assertJsonValidationErrors(['references']);

        $this->postJson(route('tool.processes.store'), $this->rulePayload(null, ['trigger' => 'nope']))
            ->assertStatus(422)->assertJsonValidationErrors(['trigger']);

        $this->assertSame(0, ProcessRule::query()->count());
    }

    #[Test]
    public function user_without_tool_settings_right_cannot_manage_rules(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('tool.processes.index'))->assertForbidden();
        $this->postJson(route('tool.processes.store'), $this->rulePayload())->assertForbidden();
    }

    #[Test]
    public function rules_can_be_toggled_reordered_updated_and_deleted(): void
    {
        $this->actingAsAdmin();
        $first = $this->createRule();
        $second = $this->createRule(null, ['name' => 'Zweite']);

        $this->patchJson(route('tool.processes.toggle', $first), ['is_active' => false])->assertRedirect();
        $this->assertFalse($first->refresh()->is_active);
        $this->assertCount(1, $this->chains($this->showType->id, $this->hall->id));

        $this->postJson(route('tool.processes.reorder'), ['ids' => [$second->id, $first->id]])->assertRedirect();
        $this->assertSame([$second->id, $first->id], ProcessRule::query()->orderBy('position')->pluck('id')->all());

        $this->putJson(route('tool.processes.update', $second), $this->rulePayload(null, ['name' => 'Neu']))
            ->assertRedirect();
        $this->assertSame('Neu', $this->chains($this->showType->id, $this->hall->id)[0]['name']);

        $this->deleteJson(route('tool.processes.destroy', $second))->assertRedirect();
        $this->assertSame([], $this->chains($this->showType->id, $this->hall->id));
    }

    // ---------- WENN ----------

    #[Test]
    public function chains_are_offered_only_when_all_conditions_match(): void
    {
        $this->actingAsAdmin();
        $this->createRule(null, ['conditions' => [
            ['type' => EventTypeCondition::KEY, 'params' => ['mode' => 'selected', 'ids' => [$this->showType->id]]],
            ['type' => RoomCondition::KEY, 'params' => ['mode' => 'selected', 'ids' => [$this->hall->id]]],
        ]]);

        $chains = $this->chains($this->showType->id, $this->hall->id);
        $this->assertCount(1, $chains);
        $this->assertSame(1, $chains[0]['steps']);

        $this->assertSame([], $this->chains($this->showType->id, $this->studio->id));
        $this->assertSame([], $this->chains($this->setupType->id, $this->hall->id));
        $this->assertSame([], $this->chains($this->showType->id, null));
    }

    #[Test]
    public function all_rooms_and_all_event_types_match_every_event(): void
    {
        $this->actingAsAdmin();
        $this->createRule(null, ['conditions' => [
            ['type' => EventTypeCondition::KEY, 'params' => ['mode' => 'all']],
            ['type' => RoomCondition::KEY, 'params' => ['mode' => 'all']],
        ]]);

        $this->assertCount(1, $this->chains($this->setupType->id, $this->studio->id));
        $this->assertCount(1, $this->chains($this->showType->id, null));
    }

    #[Test]
    public function rule_pointing_to_a_deleted_room_is_incomplete_and_offers_nothing(): void
    {
        $this->actingAsAdmin();
        $this->createRule([$this->followUp(['room_mode' => FollowUp::MODE_SPECIFIC, 'room_id' => $this->studio->id])]);
        $this->assertCount(1, $this->chains($this->showType->id, $this->hall->id));

        $this->studio->delete();

        $this->assertSame([], $this->chains($this->showType->id, $this->hall->id));
        $this->get(route('tool.processes.index'))
            ->assertInertia(fn ($page) => $page->where('rules.0.incomplete', true));
    }

    // ---------- DANN: Vorbelegung ----------

    #[Test]
    public function follow_up_starts_at_the_end_of_the_initial_event(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create(['name' => 'Spielzeit']);
        $status = EventStatus::query()->create(['name' => 'Fest', 'color' => '#000000', 'order' => 1]);
        $rule = $this->createRule([$this->followUp([
            'status_mode' => FollowUp::MODE_SAME,
            'copy_description' => true,
        ])]);
        $trigger = $this->showEvent([
            'project_id' => $project->id,
            'event_status_id' => $status->id,
            'description' => 'Bitte leise',
        ]);

        $draft = $this->postJson(route('event-chains.step'), [
            'rule_id' => $rule->id,
            'step' => 1,
            'trigger_event_id' => $trigger->id,
        ])->assertOk()->json('draft');

        $this->assertSame('2027-03-12 22:30', $draft['start_local']);
        $this->assertSame('2027-03-13 00:30', $draft['end_local']);
        $this->assertSame($this->setupType->id, $draft['eventTypeId']);
        $this->assertSame($this->hall->id, $draft['roomId']);
        $this->assertSame($status->id, $draft['eventStatusId']);
        $this->assertSame('Hamlet', $draft['eventName']);
        $this->assertSame($project->id, $draft['project']['id']);
        $this->assertSame('Bitte leise', $draft['description']);
        $this->assertSame([], $draft['eventPropertyIds']);
        $this->assertSame(1, $draft['steps_total']);
        $this->assertSame('trigger', $draft['reference']['kind']);
        $this->assertSame('Veranstaltung', $draft['reference']['event_type_name']);
        $this->assertSame(FollowUp::AT_OFFSET_END, $draft['derivation']['start']['mode']);
    }

    #[Test]
    public function fixed_times_day_shift_and_all_day_are_applied(): void
    {
        $this->actingAsAdmin();
        $rule = $this->createRule([
            $this->followUp([
                'day_offset' => -1,
                'start_mode' => FollowUp::AT_FIXED,
                'start_time' => '09:00',
                'end_mode' => FollowUp::AT_FIXED,
                'end_time' => '17:00',
                'copy_name' => false,
                'copy_project' => false,
                'room_mode' => FollowUp::MODE_SPECIFIC,
                'room_id' => $this->studio->id,
            ]),
            $this->followUp(['day_offset' => 1, 'time_mode' => FollowUp::TIME_ALL_DAY]),
            $this->followUp([
                'start_mode' => FollowUp::AT_OFFSET_START,
                'start_offset' => -180,
                'end_mode' => FollowUp::AT_OFFSET_START,
                'end_offset' => -30,
                'event_type_mode' => FollowUp::MODE_NONE,
                'room_mode' => FollowUp::MODE_NONE,
            ]),
            $this->followUp(['start_mode' => FollowUp::AT_FIXED, 'start_time' => '22:00',
                'end_mode' => FollowUp::AT_FIXED, 'end_time' => '01:00']),
        ]);
        $trigger = $this->showEvent();
        $step = fn (int $number): array => $this->postJson(route('event-chains.step'), [
            'rule_id' => $rule->id,
            'step' => $number,
            'trigger_event_id' => $trigger->id,
        ])->assertOk()->json('draft');

        $setup = $step(1);
        $this->assertSame(['2027-03-11 09:00', '2027-03-11 17:00'], [$setup['start_local'], $setup['end_local']]);
        $this->assertNull($setup['eventName']);
        $this->assertNull($setup['project']);
        $this->assertSame($this->studio->id, $setup['roomId']);

        $allDay = $step(2);
        $this->assertTrue($allDay['allDay']);
        $this->assertSame(['2027-03-13 00:00', '2027-03-13 23:59'], [$allDay['start_local'], $allDay['end_local']]);

        $rehearsal = $step(3);
        $this->assertSame(
            ['2027-03-12 16:30', '2027-03-12 19:00'],
            [$rehearsal['start_local'], $rehearsal['end_local']]
        );
        $this->assertNull($rehearsal['eventTypeId']);
        $this->assertNull($rehearsal['roomId']);

        // Feste Endzeit vor dem Beginn: Ende am Folgetag
        $late = $step(4);
        $this->assertSame(['2027-03-12 22:00', '2027-03-13 01:00'], [$late['start_local'], $late['end_local']]);

        $this->postJson(route('event-chains.step'), [
            'rule_id' => $rule->id,
            'step' => 5,
            'trigger_event_id' => $trigger->id,
        ])->assertNotFound();
    }

    #[Test]
    public function reference_previous_event_uses_the_saved_previous_event(): void
    {
        $this->actingAsAdmin();
        $rule = $this->createRule(
            [$this->followUp(), $this->followUp(['duration' => 60])],
            ['options' => ['reference' => FollowUp::REFERENCE_PREVIOUS]]
        );
        $trigger = $this->showEvent();
        // Folgetermin 1 wurde im Bestätigungsfenster verschoben und so gespeichert
        $confirmed = $this->showEvent([
            'event_type_id' => $this->setupType->id,
            'start_time' => '2027-03-12 23:00:00',
            'end_time' => '2027-03-13 01:15:00',
        ]);

        $draft = $this->postJson(route('event-chains.step'), [
            'rule_id' => $rule->id,
            'step' => 2,
            'trigger_event_id' => $trigger->id,
            'previous_event_id' => $confirmed->id,
        ])->assertOk()->json('draft');

        $this->assertSame('previous', $draft['reference']['kind']);
        $this->assertSame(['2027-03-13 01:15', '2027-03-13 02:15'], [$draft['start_local'], $draft['end_local']]);

        // Bezug Ausgangstermin: derselbe Schritt rechnet weiter ab dem Ausgangstermin
        $this->putJson(route('tool.processes.update', $rule), $this->rulePayload(
            [$this->followUp(), $this->followUp(['duration' => 60])]
        ))->assertRedirect();
        $draft = $this->postJson(route('event-chains.step'), [
            'rule_id' => $rule->id,
            'step' => 2,
            'trigger_event_id' => $trigger->id,
            'previous_event_id' => $confirmed->id,
        ])->assertOk()->json('draft');
        $this->assertSame('trigger', $draft['reference']['kind']);
        $this->assertSame('2027-03-12 22:30', $draft['start_local']);
    }

    // ---------- Vorschau (Massen-Termine, Regel testen) ----------

    #[Test]
    public function preview_returns_the_whole_chain_with_conflicts_and_existing_events(): void
    {
        $this->actingAsAdmin();
        $rule = $this->createRule(
            [$this->followUp(), $this->followUp(['duration' => 60, 'label' => 'Reinigung'])],
            ['options' => ['reference' => FollowUp::REFERENCE_PREVIOUS]]
        );
        // Folgetermin 1 gibt es schon; Folgetermin 2 kollidiert mit einer anderen Belegung
        $this->showEvent([
            'event_type_id' => $this->setupType->id,
            'start_time' => '2027-03-12 22:30:00',
            'end_time' => '2027-03-13 00:30:00',
        ]);

        $steps = $this->postJson(route('event-chains.preview'), [
            'rule_id' => $rule->id,
            'trigger' => [
                'event_type_id' => $this->showType->id,
                'room_id' => $this->hall->id,
                'start' => '2027-03-12 19:30',
                'end' => '2027-03-12 22:30',
                'event_name' => 'Hamlet',
            ],
        ])->assertOk()->json('steps');

        $this->assertCount(2, $steps);
        $this->assertTrue($steps[0]['already_exists']);
        $this->assertSame(1, $steps[0]['conflicts']);
        $this->assertSame('Abbau', $steps[0]['event_type_name']);
        $this->assertSame(['2027-03-13 00:30', '2027-03-13 01:30'], [$steps[1]['start_local'], $steps[1]['end_local']]);
        $this->assertFalse($steps[1]['already_exists']);
        $this->assertSame(0, $steps[1]['conflicts']);
        // Die Vorschau legt nichts an: es gibt weiter nur den einen vorhandenen Termin
        $this->assertSame(1, Event::query()->where('room_id', $this->hall->id)->count());
    }

    #[Test]
    public function rule_test_works_with_an_unsaved_rule(): void
    {
        $this->actingAsAdmin();

        $response = $this->postJson(route('tool.processes.test'), $this->rulePayload(null, ['name' => null]) + [
            'sample' => [
                'event_type_id' => $this->setupType->id,
                'room_id' => $this->hall->id,
                'start' => '2027-03-12 19:30',
                'end' => '2027-03-12 22:30',
            ],
        ])->assertOk();

        $response->assertJsonPath('matches', false)->assertJsonCount(1, 'steps');
        $this->assertSame(0, ProcessRule::query()->count());
    }

    // ---------- Kennzeichnung ----------

    #[Test]
    public function stored_events_remember_their_chain(): void
    {
        $this->actingAsAdmin();
        $rule = $this->createRule();
        $chainId = '0b9c3d6e-6f0e-4c0f-9a43-0d4a6f8f7a11';

        $eventId = $this->postJson(route('events.store'), [
            'start' => '2027-03-12 22:30',
            'end' => '2027-03-13 00:30',
            'projectIdMandatory' => false,
            'creatingProject' => false,
            'eventNameMandatory' => false,
            'eventTypeId' => $this->setupType->id,
            'roomId' => $this->hall->id,
            'isOption' => false,
            'allDay' => false,
            'is_series' => false,
            'isPlanning' => false,
            'processRuleId' => $rule->id,
            'processChainId' => $chainId,
            'processChainPosition' => 1,
        ])->assertSuccessful()->json('data.id');

        $event = Event::query()->findOrFail($eventId);
        $this->assertSame($chainId, $event->getAttribute('process_chain_id'));
        $this->assertSame('Veranstaltung Saal', $event->getAttribute('process_rule_name'));

        // Der Hinweis bleibt, wenn die Regel gelöscht wird
        $this->deleteJson(route('tool.processes.destroy', $rule))->assertRedirect();
        $this->getJson(route('events.description', $event))->assertOk()
            ->assertJsonPath('process_chain.rule_name', 'Veranstaltung Saal')
            ->assertJsonPath('process_chain.chain_id', $chainId)
            ->assertJsonPath('process_chain.position', 1);
    }

    #[Test]
    public function chain_can_be_started_for_a_saved_event_but_not_for_follow_ups_or_series(): void
    {
        $this->actingAsAdmin();
        $rule = $this->createRule();
        $trigger = $this->showEvent();

        $chainId = $this->postJson(route('event-chains.start', $trigger), ['rule_id' => $rule->id])
            ->assertOk()->json('chain_id');

        $trigger->refresh();
        $this->assertSame($chainId, $trigger->getAttribute('process_chain_id'));
        $this->assertSame(0, (int) $trigger->getAttribute('process_chain_position'));

        $followUp = $this->showEvent();
        $followUp->forceFill(['process_chain_id' => $chainId, 'process_chain_position' => 1])->save();
        $this->postJson(route('event-chains.start', $followUp), ['rule_id' => $rule->id])->assertStatus(422);

        $series = $this->showEvent(['is_series' => true]);
        $this->postJson(route('event-chains.start', $series), ['rule_id' => $rule->id])->assertStatus(422);
    }

    #[Test]
    public function follow_up_rows_from_the_bulk_editor_are_tagged(): void
    {
        $this->actingAsAdmin();
        $rule = $this->createRule();
        $project = Project::factory()->create();
        $chainId = (string) \Illuminate\Support\Str::uuid();

        $response = $this->postJson(route('event.store.bulk.single', ['project' => $project->id]), [
            'event' => [
                'type' => ['id' => $this->setupType->id],
                'room' => ['id' => $this->hall->id],
                'name' => 'Abbau',
                'day' => '2027-03-12',
                'end_day' => '2027-03-12',
                'start_time' => '22:30',
                'end_time' => '23:30',
                'process_rule_id' => $rule->id,
                'process_chain_id' => $chainId,
                'process_chain_position' => 1,
            ],
        ])->assertOk();

        $response->assertJsonPath('event.process_chain_position', 1);
        $this->assertDatabaseHas('events', [
            'id' => $response->json('event.id'),
            'process_rule_id' => $rule->id,
            'process_rule_name' => $rule->name,
            'process_chain_id' => $chainId,
            'process_chain_position' => 1,
        ]);
    }

    #[Test]
    public function bulk_rows_without_chain_data_stay_untagged(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create();

        $response = $this->postJson(route('event.store.bulk.single', ['project' => $project->id]), [
            'event' => [
                'type' => ['id' => $this->setupType->id],
                'room' => ['id' => $this->hall->id],
                'name' => 'Ohne Kette',
                'day' => '2027-03-12',
                'end_day' => '2027-03-12',
                'start_time' => '10:00',
                'end_time' => '11:00',
            ],
        ])->assertOk();

        $this->assertDatabaseHas('events', ['id' => $response->json('event.id'), 'process_chain_id' => null]);
    }

    #[Test]
    public function users_who_may_only_request_rooms_get_chains_and_their_follow_ups_become_requests(): void
    {
        $this->actingAsAdmin();
        $rule = $this->createRule();

        $requester = User::factory()->create();
        $requester->givePermissionTo(\Artwork\Modules\Permission\Enums\PermissionEnum::EVENT_REQUEST->value);
        $this->actingAs($requester);

        $this->assertNotEmpty($this->chains($this->showType->id, $this->hall->id));

        $eventId = $this->postJson(route('events.store'), [
            'start' => '2027-03-12 22:30',
            'end' => '2027-03-13 00:30',
            'projectIdMandatory' => false,
            'creatingProject' => false,
            'eventNameMandatory' => false,
            'eventTypeId' => $this->setupType->id,
            'roomId' => $this->hall->id,
            'isOption' => true,
            'allDay' => false,
            'is_series' => false,
            'isPlanning' => false,
            'processRuleId' => $rule->id,
            'processChainId' => '0b9c3d6e-6f0e-4c0f-9a43-0d4a6f8f7a12',
            'processChainPosition' => 1,
        ])->assertSuccessful()->json('data.id');

        $event = Event::query()->findOrFail($eventId);
        $this->assertTrue((bool) $event->getAttribute('occupancy_option'));
        $this->assertSame(1, (int) $event->getAttribute('process_chain_position'));
    }

    // ---------- Grenzfälle aus der Prüfrunde 12/2026 ----------

    #[Test]
    public function follow_up_directly_after_an_all_day_event_starts_at_midnight_of_the_next_day(): void
    {
        $this->actingAsAdmin();
        $rule = $this->createRule();

        $steps = $this->postJson(route('event-chains.preview'), [
            'rule_id' => $rule->id,
            'trigger' => [
                'event_type_id' => $this->showType->id,
                'room_id' => $this->hall->id,
                'start' => '2027-03-12 00:00',
                'end' => '2027-03-13 23:59',
                'all_day' => true,
            ],
        ])->assertOk()->json('steps');

        $this->assertSame(['2027-03-14 00:00', '2027-03-14 02:00'], [$steps[0]['start_local'], $steps[0]['end_local']]);
        $this->assertTrue($steps[0]['reference']['all_day']);
    }

    #[Test]
    public function preview_recognises_an_existing_all_day_follow_up_that_ends_with_seconds(): void
    {
        $this->actingAsAdmin();
        $rule = $this->createRule([$this->followUp(['day_offset' => 1, 'time_mode' => FollowUp::TIME_ALL_DAY])]);
        $this->showEvent([
            'event_type_id' => $this->setupType->id,
            'start_time' => '2027-03-13 00:00:00',
            'end_time' => '2027-03-13 23:59:59',
            'allDay' => true,
        ]);

        $steps = $this->postJson(route('event-chains.preview'), [
            'rule_id' => $rule->id,
            'trigger' => [
                'event_type_id' => $this->showType->id,
                'room_id' => $this->hall->id,
                'start' => '2027-03-12 19:30',
                'end' => '2027-03-12 22:30',
            ],
        ])->assertOk()->json('steps');

        $this->assertTrue($steps[0]['already_exists']);
    }

    #[Test]
    public function a_chain_whose_conditions_do_not_match_cannot_be_started_for_an_event(): void
    {
        $this->actingAsAdmin();
        $rule = $this->createRule();
        $elsewhere = $this->showEvent(['event_type_id' => $this->setupType->id]);

        $this->assertSame([], $this->chains($this->setupType->id, $this->hall->id));
        $this->postJson(route('event-chains.start', $elsewhere), ['rule_id' => $rule->id])->assertStatus(422);
        $this->assertNull($elsewhere->refresh()->getAttribute('process_chain_id'));
    }

    #[Test]
    public function room_admins_without_a_general_event_permission_get_chains_for_their_room_only(): void
    {
        $this->actingAsAdmin();
        $rule = $this->createRule();
        $trigger = $this->showEvent();

        $roomAdmin = User::factory()->create();
        $this->hall->users()->attach($roomAdmin->id, ['is_admin' => true]);
        $this->actingAs($roomAdmin);

        $this->assertNotEmpty($this->chains($this->showType->id, $this->hall->id));
        $this->postJson(route('event-chains.step'), [
            'rule_id' => $rule->id,
            'step' => 1,
            'trigger_event_id' => $trigger->id,
        ])->assertOk();
        $this->postJson(route('event-chains.match'), [
            'items' => [['key' => 'a', 'event_type_id' => $this->showType->id, 'room_id' => $this->studio->id]],
        ])->assertForbidden();
    }

    #[Test]
    public function the_event_window_lists_all_events_of_the_chain_without_trashed_ones(): void
    {
        $this->actingAsAdmin();
        $chainId = (string) \Illuminate\Support\Str::uuid();
        $tag = fn (int $position): array => [
            'process_rule_name' => 'Veranstaltung Saal',
            'process_chain_id' => $chainId,
            'process_chain_position' => $position,
        ];
        $trigger = $this->showEvent();
        $trigger->forceFill($tag(0))->save();
        $second = $this->showEvent(['event_type_id' => $this->setupType->id, 'start_time' => '2027-03-13 00:00:00',
            'end_time' => '2027-03-13 23:59:00', 'allDay' => true]);
        $second->forceFill($tag(2))->save();
        $first = $this->showEvent(['event_type_id' => $this->setupType->id, 'start_time' => '2027-03-12 22:30:00',
            'end_time' => '2027-03-13 00:30:00']);
        $first->forceFill($tag(1))->save();
        $trashed = $this->showEvent();
        $trashed->forceFill($tag(3))->save();
        $trashed->delete();

        $events = $this->getJson(route('events.description', $first))->assertOk()->json('process_chain.events');

        $this->assertSame([$trigger->id, $first->id, $second->id], array_column($events, 'id'));
        $this->assertSame([false, true, false], array_column($events, 'current'));
        $this->assertSame('Abbau', $events[1]['event_type_name']);
        $this->assertSame('Saal', $events[1]['room_name']);
        $this->assertSame(['2027-03-12 22:30', '2027-03-13 00:30'], [$events[1]['start_local'], $events[1]['end_local']]);
        $this->assertTrue($events[2]['all_day']);
    }

    #[Test]
    public function copies_of_chain_events_do_not_belong_to_the_chain(): void
    {
        $this->actingAsAdmin();
        $followUp = $this->showEvent();
        $followUp->forceFill([
            'process_rule_name' => 'Veranstaltung Saal',
            'process_chain_id' => (string) \Illuminate\Support\Str::uuid(),
            'process_chain_position' => 1,
        ])->save();

        $this->postJson(route('events.multi-cell.duplicate'), [
            'events' => [$followUp->id],
            'cells' => [['day' => '2027-03-20', 'room_id' => $this->studio->id]],
        ])->assertSuccessful();

        $copy = Event::query()->where('room_id', $this->studio->id)->latest('id')->firstOrFail();
        $this->assertNull($copy->getAttribute('process_chain_id'));
        $this->assertNull($copy->getAttribute('process_chain_position'));
        $this->assertNull($copy->getAttribute('process_rule_name'));
    }

    #[Test]
    public function a_rule_with_a_list_where_a_single_value_belongs_is_rejected_instead_of_crashing(): void
    {
        $this->actingAsAdmin();

        $this->postJson(route('tool.processes.store'), $this->rulePayload([
            $this->followUp(['time_mode' => ['times']]),
        ]))->assertStatus(422);
        $this->assertSame(0, ProcessRule::query()->count());
    }
}
