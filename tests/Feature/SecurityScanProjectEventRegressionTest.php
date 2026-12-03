<?php

namespace Tests\Feature;

use App\Settings\EventSettings;
use Artwork\Modules\Calendar\Services\CalendarService;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\SeriesEvents;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\ComponentInTab;
use Artwork\Modules\Project\Models\DisclosureComponents;
use Artwork\Modules\Project\Models\PrintLayoutComponents;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectFile;
use Artwork\Modules\Project\Models\ProjectPrintLayout;
use Artwork\Modules\Project\Models\ProjectRole;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\Project\Models\SidebarTabComponent;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Barryvdh\Snappy\PdfWrapper;
use Carbon\Carbon;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event as EventFacade;
use Mockery;
use PHPUnit\Framework\Attributes\Test;

/**
 * Sicherheits-Scan 12/2026, Runde Projekte, Termine, Planungstermine, Raumbuchung und Projektteam
 * (F20, F24, F32, F34, F63, F74, F75, F78, F82, F88).
 */
final class SecurityScanProjectEventRegressionTest extends FeatureTestCase
{
    // ---------- Helfer ----------

    /**
     * Die Sichtbarkeitsprüfung liest die Komponenten des Typs: vorhandene der geteilten Test-DB umstellen
     * (Rollback per Transaktion), sonst neu anlegen.
     */
    private function componentOfType(ProjectTabComponentEnum $type): Component
    {
        $components = Component::query()->where('type', $type->value)->get();
        if ($components->isEmpty()) {
            $components->push(Component::create([
                'name' => $type->value . ' ' . uniqid(),
                'type' => $type->value,
                'data' => [],
                'special' => true,
            ]));
        }

        foreach ($components as $component) {
            $component->update(['permission_type' => null]);
            ComponentInTab::query()->where('component_id', $component->id)->delete();
            SidebarTabComponent::query()->where('component_id', $component->id)->delete();
            DisclosureComponents::query()->where('component_id', $component->id)->delete();
        }

        return $components->first()->fresh();
    }

    private function placeInVisibleTab(Component $component): ProjectTab
    {
        $tab = ProjectTab::factory()->create(['visible_for_all' => true]);
        ComponentInTab::create([
            'project_tab_id' => $tab->id,
            'component_id' => $component->id,
            'order' => 1,
        ]);

        return $tab;
    }

    private function member(Project $project, bool $canWrite = false, array $pivot = []): User
    {
        $user = User::factory()->create();
        $project->users()->attach($user->id, array_merge(['can_write' => $canWrite], $pivot));

        return $user;
    }

    /**
     * @return array{planning: Event, regular: Event}
     */
    private function projectWithPlanningAndRegularEvent(Project $project): array
    {
        return [
            'planning' => Event::factory()->create([
                'project_id' => $project->id,
                'is_planning' => true,
                'eventName' => 'Geheimer Planungstermin',
                'start_time' => '2026-12-01 10:00:00',
                'end_time' => '2026-12-01 12:00:00',
            ]),
            'regular' => Event::factory()->create([
                'project_id' => $project->id,
                'is_planning' => false,
                'eventName' => 'Fester Termin',
                'start_time' => '2026-12-02 10:00:00',
                'end_time' => '2026-12-02 12:00:00',
            ]),
        ];
    }

    private function adminOf(Room $room, ?User $user = null): User
    {
        $user ??= User::factory()->create();
        $room->users()->attach($user->id, ['is_admin' => true, 'can_request' => false]);

        return $user;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function updatePayload(Event $event, array $overrides = []): array
    {
        return array_replace([
            'start' => Carbon::parse($event->start_time)->format('Y-m-d H:i'),
            'end' => Carbon::parse($event->end_time)->format('Y-m-d H:i'),
            'projectIdMandatory' => false,
            'creatingProject' => false,
            'eventNameMandatory' => false,
            'eventTypeId' => $event->event_type_id,
            'roomId' => $event->room_id,
            'title' => $event->name,
            'eventName' => $event->eventName,
            'isOption' => false,
            'audience' => false,
            'isLoud' => false,
            'allDay' => false,
            'noNotifications' => true,
        ], $overrides);
    }

    // ---------- F20: Dateien hochladen ----------

    private function pdfUpload(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'scan-upload-');
        file_put_contents($path, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
            . "2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");

        return new UploadedFile($path, 'upload.pdf', null, null, true);
    }

    private function allowPdfUploads(): void
    {
        $settings = app(GeneralSettings::class);
        $settings->allowed_project_file_mimetypes = ['pdf'];
        $settings->allowed_project_file_size = 10;
        $settings->save();
    }

    #[Test]
    public function global_project_read_permission_cannot_upload_files_or_notify_users(): void
    {
        $this->allowPdfUploads();
        $project = Project::factory()->create();
        $target = User::factory()->create();
        $this->actingAsUserWith([PermissionEnum::PROJECT_VIEW]);

        $this->post(route('project_files.store', $project), [
            'file' => $this->pdfUpload(),
            'accessibleUsers' => [$target->id],
        ], ['Accept' => 'application/json'])->assertForbidden();

        $this->post(route('project_files.store', $project), [
            'file' => $this->pdfUpload(),
            'budgetDocument' => '1',
        ], ['Accept' => 'application/json'])->assertForbidden();

        $this->assertSame(0, ProjectFile::query()->where('project_id', $project->id)->count());
    }

    #[Test]
    public function project_writers_and_budget_managers_can_still_upload(): void
    {
        $this->allowPdfUploads();
        $project = Project::factory()->create();

        $this->actingAs($this->member($project, true));
        $this->post(route('project_files.store', $project), ['file' => $this->pdfUpload()], [
            'Accept' => 'application/json',
        ])->assertSuccessful();

        // Globale Budget-Verwaltung lädt Budget-Dokumente hoch (Upload in den Budget-Informationen), sonst nichts
        $this->actingAsUserWith([PermissionEnum::PROJECT_VIEW, PermissionEnum::GLOBAL_PROJECT_BUDGET_ADMIN]);
        $this->post(route('project_files.store', $project), [
            'file' => $this->pdfUpload(),
            'budgetDocument' => '1',
        ], ['Accept' => 'application/json'])->assertSuccessful();
        $this->post(route('project_files.store', $project), ['file' => $this->pdfUpload()], [
            'Accept' => 'application/json',
        ])->assertForbidden();

        $this->assertSame(
            [false, true],
            ProjectFile::query()->where('project_id', $project->id)->orderBy('id')
                ->pluck('is_budget_document')->map(fn ($flag): bool => (bool) $flag)->all()
        );
    }

    // ---------- F32: Terminliste (Bulk-Edit-Tab) ----------

    #[Test]
    public function bulk_edit_tab_hides_planning_events_from_users_without_planning_right(): void
    {
        $project = Project::factory()->create();
        ['planning' => $planning, 'regular' => $regular] = $this->projectWithPlanningAndRegularEvent($project);

        $this->actingAs($this->member($project, true));
        $ids = collect($this->getJson(route('projects.tabs.bulk-edit', $project))->assertOk()->json('events'))
            ->pluck('id');
        $this->assertContains($regular->id, $ids);
        $this->assertNotContains($planning->id, $ids);

        $viewer = $this->member($project, true);
        $this->actingAsUserWith([PermissionEnum::CAN_SEE_PLANNING_CALENDAR], $viewer);
        $ids = collect($this->getJson(route('projects.tabs.bulk-edit', $project))->assertOk()->json('events'))
            ->pluck('id');
        $this->assertContains($planning->id, $ids);
    }

    // ---------- F34: Kalender "auf einen Blick" ----------

    /**
     * @return array<int, int>
     */
    private function eventIdsAtAGlance(Project $project): array
    {
        $rooms = app(CalendarService::class)->getEventsAtAGlance(
            Carbon::parse('2026-11-30')->startOfDay(),
            Carbon::parse('2026-12-06')->endOfDay(),
            $project
        );

        return collect($rooms)
            ->flatMap(fn (array $room) => collect($room)->filter(fn ($value) => is_array($value))->values())
            ->flatMap(fn (array $day) => $day['events'] ?? [])
            ->pluck('id')
            ->unique()
            ->values()
            ->all();
    }

    #[Test]
    public function calendar_at_a_glance_hides_planning_events_from_users_without_planning_right(): void
    {
        $project = Project::factory()->create();
        ['planning' => $planning, 'regular' => $regular] = $this->projectWithPlanningAndRegularEvent($project);

        $this->actingAs($this->member($project));
        $ids = $this->eventIdsAtAGlance($project);
        $this->assertContains($regular->id, $ids);
        $this->assertNotContains($planning->id, $ids);

        $this->actingAsUserWith([PermissionEnum::CAN_SEE_PLANNING_CALENDAR], $this->member($project));
        $this->assertContains($planning->id, $this->eventIdsAtAGlance($project));
    }

    // ---------- F63: Materialausgabe-Tab ----------

    #[Test]
    public function material_issue_tab_returns_no_planning_events_to_users_without_planning_right(): void
    {
        $this->placeInVisibleTab($this->componentOfType(ProjectTabComponentEnum::PROJECT_MATERIAL_ISSUE_COMPONENT));
        $project = Project::factory()->create();
        ['planning' => $planning, 'regular' => $regular] = $this->projectWithPlanningAndRegularEvent($project);

        $this->actingAs($this->member($project));
        $response = $this->getJson(route('projects.tabs.material-issues', $project))->assertOk();
        $this->assertSame($regular->id, $response->json('first_event.id'));
        $this->assertSame($regular->id, $response->json('last_event.id'));
        $this->assertStringNotContainsString('Geheimer Planungstermin', $response->getContent());

        $this->actingAsUserWith([PermissionEnum::CAN_SEE_PLANNING_CALENDAR], $this->member($project));
        $this->getJson(route('projects.tabs.material-issues', $project))
            ->assertOk()
            ->assertJsonPath('first_event.id', $planning->id);
    }

    // ---------- F74: Drucklayout mit Terminliste ----------

    private function printLayoutWithBulkEdit(): ProjectPrintLayout
    {
        $layout = ProjectPrintLayout::create([
            'name' => 'Termine drucken',
            'description' => 'Test',
            'columns_header' => 1,
            'columns_body' => 1,
            'columns_footer' => 1,
            'order' => 1,
            'is_active' => true,
            'user_id' => User::factory()->create()->id,
            'notes' => ['header' => [], 'footer' => []],
        ]);
        PrintLayoutComponents::create([
            'project_print_layout_id' => $layout->id,
            'component_id' => $this->componentOfType(ProjectTabComponentEnum::BULK_EDIT)->id,
            'type' => 'body',
            'row' => 1,
            'position' => 1,
        ]);

        return $layout;
    }

    #[Test]
    public function print_layout_with_event_list_hides_planning_events_from_users_without_planning_right(): void
    {
        $layout = $this->printLayoutWithBulkEdit();
        $project = Project::factory()->create();
        $this->projectWithPlanningAndRegularEvent($project);
        $url = route('project-print-layout.show', ['project' => $project->id, 'projectPrintLayout' => $layout->id]);

        $this->actingAs($this->member($project));
        $this->get($url)->assertOk()->assertSee('Fester Termin')->assertDontSee('Geheimer Planungstermin');

        $this->actingAsUserWith([PermissionEnum::CAN_SEE_PLANNING_CALENDAR], $this->member($project));
        $this->get($url)->assertOk()->assertSee('Geheimer Planungstermin');
    }

    // ---------- F78: Tages-Dienstplan-PDF eines Projekts ----------

    /**
     * @param array<string, mixed> $captured
     */
    private function fakePdf(array &$captured): void
    {
        $pdf = Mockery::mock(PdfWrapper::class);
        $pdf->shouldReceive('loadView')->andReturnUsing(function (string $view, array $data) use (&$captured, $pdf) {
            $captured = $data;

            return $pdf;
        });
        $pdf->shouldReceive('setPaper')->andReturnSelf();
        $pdf->shouldReceive('setOption')->andReturnSelf();
        $pdf->shouldReceive('download')->andReturn(new Response('pdf'));
        $this->app->instance(PdfWrapper::class, $pdf);
    }

    #[Test]
    public function project_shift_plan_pdf_lists_the_team_only_for_people_who_may_see_it(): void
    {
        $captured = [];
        $this->fakePdf($captured);
        $this->placeInVisibleTab($this->componentOfType(ProjectTabComponentEnum::PROJECT_TEAM));
        $role = ProjectRole::create(['name' => 'Technik ' . uniqid()]);
        $project = Project::factory()->create();
        $teamMember = User::factory()->create();
        $project->users()->attach($teamMember->id, ['can_write' => false, 'roles' => json_encode([$role->id])]);
        $url = route('projects.exports.shift-plan', ['project' => $project->id, 'privacyMode' => 0]);

        $this->actingAsUserWith([PermissionEnum::VIEW_SHIFT_PLAN]);
        $this->get($url)->assertOk();
        $this->assertSame([], $captured['groupedUsersByRole']);

        $this->actingAsUserWith([PermissionEnum::VIEW_SHIFT_PLAN, PermissionEnum::PROJECT_VIEW]);
        $this->get($url)->assertOk();
        $this->assertSame(
            [$teamMember->id],
            collect($captured['groupedUsersByRole'][$role->name] ?? [])->pluck('id')->all()
        );
    }

    // ---------- F82: Projektleitung im Team-Editor ----------

    #[Test]
    public function project_writers_cannot_demote_remove_or_appoint_project_managers(): void
    {
        $project = Project::factory()->create();
        $lead = $this->member($project, true, ['is_manager' => true]);
        $writer = $this->member($project, true);
        $candidate = $this->actingAsUserWith([PermissionEnum::PROJECT_MANAGEMENT]);
        $this->actingAs($writer);

        // Leitung absetzen und neue Leitung ernennen: beides bleibt beim gespeicherten Stand
        $this->patch(route('projects.update_team', $project), [
            'assigned_user_ids' => [
                $lead->id => ['is_manager' => false, 'can_write' => true],
                $writer->id => ['can_write' => true],
                $candidate->id => ['is_manager' => true, 'can_write' => true],
            ],
            'assigned_departments' => [],
        ])->assertRedirect();
        $this->assertTrue($project->managerUsers()->whereKey($lead->id)->exists());
        $this->assertFalse($project->managerUsers()->whereKey($candidate->id)->exists());

        // Leitung weglassen: bleibt im Team und Leitung
        $this->patch(route('projects.update_team', $project), [
            'assigned_user_ids' => [$writer->id => ['can_write' => true]],
            'assigned_departments' => [],
        ])->assertRedirect();
        $this->assertTrue($project->managerUsers()->whereKey($lead->id)->exists());
        $this->assertFalse($project->users()->whereKey($candidate->id)->exists());

        // App: Leitung entfernen bzw. absetzen
        $this->actingAsApiUserWith([], $writer);
        $this->deleteJson(route('app.v1.projects.team.destroy', [$project, $lead]))->assertForbidden();
        $this->patchJson(route('app.v1.projects.team.update', [$project, $lead]), ['is_manager' => false])
            ->assertOk();
        $this->assertTrue($project->managerUsers()->whereKey($lead->id)->exists());
    }

    #[Test]
    public function project_managers_can_still_change_the_management(): void
    {
        $project = Project::factory()->create();
        $lead = $this->member($project, true, ['is_manager' => true]);
        $otherLead = $this->member($project, true, ['is_manager' => true]);
        $candidate = $this->actingAsUserWith([PermissionEnum::PROJECT_MANAGEMENT]);
        $this->actingAs($lead);

        $this->patch(route('projects.update_team', $project), [
            'assigned_user_ids' => [
                $lead->id => ['is_manager' => true, 'can_write' => true],
                $otherLead->id => ['is_manager' => false, 'can_write' => true],
                $candidate->id => ['is_manager' => true, 'can_write' => true],
            ],
            'assigned_departments' => [],
        ])->assertRedirect();
        $this->assertFalse($project->managerUsers()->whereKey($otherLead->id)->exists());
        $this->assertTrue($project->managerUsers()->whereKey($candidate->id)->exists());

        $this->actingAsApiUserWith([], $lead);
        $this->deleteJson(route('app.v1.projects.team.destroy', [$project, $candidate]))->assertOk();
        $this->assertFalse($project->users()->whereKey($candidate->id)->exists());
    }

    // ---------- F24 / F88: Raumwechsel im Termin-Dialog ----------

    #[Test]
    public function planning_event_cannot_be_moved_into_a_room_without_planning_rights_there(): void
    {
        $roomA = Room::factory()->create(['everyone_can_book' => false]);
        $roomB = Room::factory()->create(['everyone_can_book' => false]);
        $creator = $this->adminOf($roomA);
        $event = Event::factory()->create(['room_id' => $roomA->id, 'is_planning' => true, 'user_id' => $creator->id]);

        $this->actingAs($creator);
        $this->putJson(route('events.update', $event), $this->updatePayload($event, ['roomId' => $roomB->id]))
            ->assertForbidden();
        $this->assertSame($roomA->id, $event->fresh()->room_id);

        // Wer dort geplante Termine anlegen darf, verschiebt weiter
        $this->actingAsUserWith([PermissionEnum::CAN_PLAN_FIXED_IN_PLANNING_CALENDAR], $creator);
        $this->putJson(route('events.update', $event), $this->updatePayload($event, ['roomId' => $roomB->id]))
            ->assertSuccessful();
        $this->assertSame($roomB->id, $event->fresh()->room_id);
    }

    #[Test]
    public function regular_event_cannot_be_moved_into_a_room_the_user_may_not_request(): void
    {
        $roomA = Room::factory()->create(['everyone_can_book' => false]);
        $restricted = Room::factory()->create(['everyone_can_book' => false]);
        $creator = $this->adminOf($roomA);
        $event = Event::factory()->create([
            'room_id' => $roomA->id,
            'is_planning' => false,
            'occupancy_option' => false,
            'user_id' => $creator->id,
        ]);

        $this->actingAs($creator);
        $this->putJson(route('events.update', $event), $this->updatePayload($event, ['roomId' => $restricted->id]))
            ->assertForbidden();
        $this->assertSame($roomA->id, $event->fresh()->room_id);
        $this->assertFalse((bool) $event->fresh()->occupancy_option);

        // App-Schnittstelle: dieselbe Prüfung
        $this->actingAsApiUserWith([PermissionEnum::PROJECT_VIEW], $creator);
        $this->patchJson(route('app.v1.projects.events.update', [$event->project_id, $event]), [
            'name' => $event->eventName,
            'start' => Carbon::parse($event->start_time)->toIso8601String(),
            'end' => Carbon::parse($event->end_time)->toIso8601String(),
            'all_day' => false,
            'room_id' => $restricted->id,
            'event_type_id' => $event->event_type_id,
        ])->assertForbidden();
        $this->assertSame($roomA->id, $event->fresh()->room_id);

        // Wer im Zielraum anfragen darf, verschiebt weiter: der Termin wird dort zur Raumanfrage
        $restricted->users()->attach($creator->id, ['is_admin' => false, 'can_request' => true]);
        $this->actingAs($creator);
        $this->putJson(route('events.update', $event), $this->updatePayload($event, ['roomId' => $restricted->id]))
            ->assertSuccessful()
            ->assertJsonPath('room_request', 'created');
        $this->assertSame($restricted->id, $event->fresh()->room_id);
        $this->assertTrue((bool) $event->fresh()->occupancy_option);
    }

    #[Test]
    public function always_direct_booking_still_requires_the_right_to_create_events_in_the_target_room(): void
    {
        $settings = app(EventSettings::class);
        $settings->always_direct_booking = true;
        $settings->save();
        $roomA = Room::factory()->create(['everyone_can_book' => false]);
        $restricted = Room::factory()->create(['everyone_can_book' => false]);
        $creator = $this->adminOf($roomA);
        $event = Event::factory()->create(['room_id' => $roomA->id, 'is_planning' => false, 'user_id' => $creator->id]);

        $this->actingAs($creator);
        $this->putJson(route('events.update', $event), $this->updatePayload($event, ['roomId' => $restricted->id]))
            ->assertForbidden();
        $this->assertSame($roomA->id, $event->fresh()->room_id);

        $this->actingAsUserWith([PermissionEnum::EVENT_REQUEST], $creator);
        $this->putJson(route('events.update', $event), $this->updatePayload($event, ['roomId' => $restricted->id]))
            ->assertSuccessful();
        $event->refresh();
        $this->assertSame($restricted->id, $event->room_id);
        $this->assertFalse((bool) $event->occupancy_option);
    }

    // ---------- F75: Serienbearbeitung ----------

    /**
     * Wöchentliche Serie Mo 05.10. bis Mo 02.11.2026 (5 Termine) in Raum A, angelegt von einer Admin-Person.
     * Die letzten beiden Termine liegen als abweichende Termine in Raum B.
     *
     * @return array{0: Event, 1: SeriesEvents, 2: Room, 3: Room}
     */
    private function seriesAcrossTwoRooms(): array
    {
        EventFacade::fake();
        $roomA = Room::factory()->create(['everyone_can_book' => false]);
        $roomB = Room::factory()->create(['everyone_can_book' => false]);
        $this->actingAsAdmin();
        $this->postJson(route('events.store'), [
            'start' => '2026-10-05 10:00',
            'end' => '2026-10-05 12:00',
            'projectIdMandatory' => false,
            'creatingProject' => false,
            'eventNameMandatory' => false,
            'eventTypeId' => EventType::factory()->create()->id,
            'roomId' => $roomA->id,
            'title' => 'Serie',
            'eventName' => 'Probe',
            'isOption' => false,
            'audience' => false,
            'isLoud' => false,
            'allDay' => false,
            'isPlanning' => false,
            'is_series' => true,
            'seriesFrequency' => 2,
            'seriesEndDate' => '2026-11-02',
        ])->assertSuccessful();

        $events = Event::query()->where('room_id', $roomA->id)->orderBy('start_time')->get();
        $this->assertCount(5, $events);
        Event::query()->whereIn('id', $events->slice(3)->pluck('id'))
            ->update(['room_id' => $roomB->id, 'is_series_exception' => true]);

        return [$events->first(), SeriesEvents::query()->findOrFail($events->first()->series_id), $roomA, $roomB];
    }

    #[Test]
    public function series_edits_skip_siblings_the_user_may_not_update(): void
    {
        [$first, $series, $roomA, $roomB] = $this->seriesAcrossTwoRooms();
        $this->actingAs($this->adminOf($roomA));

        $this->putJson(route('events.update', $first), $this->updatePayload($first, [
            'eventName' => 'Neuer Name',
            'seriesScope' => 'all',
        ]))->assertSuccessful()->assertJsonPath('skipped_series_events', 2);

        $names = Event::query()->where('series_id', $series->id)->orderBy('start_time')->pluck('eventName')->all();
        $this->assertSame(['Neuer Name', 'Neuer Name', 'Neuer Name', 'Probe', 'Probe'], $names);
        $this->assertSame(2, Event::query()->where('series_id', $series->id)->where('room_id', $roomB->id)->count());
    }

    #[Test]
    public function series_info_tells_which_siblings_the_user_may_edit(): void
    {
        [$first, , $roomA, $roomB] = $this->seriesAcrossTwoRooms();
        $this->actingAs($this->adminOf($roomA));

        $occurrences = $this->getJson(route('events.series.show', $first))
            ->assertSuccessful()
            ->json('occurrences');

        $this->assertSame(
            [true, true, true, false, false],
            array_map(static fn (array $occurrence): bool => $occurrence['canEdit'], $occurrences)
        );
        $this->assertSame(
            [$roomA->id, $roomA->id, $roomA->id, $roomB->id, $roomB->id],
            array_map(static fn (array $occurrence): int => $occurrence['roomId'], $occurrences)
        );
    }

    #[Test]
    public function inertia_series_edit_reports_skipped_siblings_as_flash(): void
    {
        [$first, , $roomA] = $this->seriesAcrossTwoRooms();
        $this->actingAs($this->adminOf($roomA));

        $this->withHeaders(['X-Inertia' => 'true'])
            ->put(route('events.update', $first), $this->updatePayload($first, [
                'eventName' => 'Neuer Name',
                'seriesScope' => 'all',
            ]))
            ->assertSessionHas(
                'success',
                trans_choice(
                    'Saved. :count event of the series was left unchanged because you are not allowed to edit it.'
                    . '|Saved. :count events of the series were left unchanged because you are not allowed to edit them.',
                    2,
                    ['count' => 2]
                )
            );
    }

    #[Test]
    public function inertia_series_edit_without_skipped_siblings_sets_no_flash(): void
    {
        [$first] = $this->seriesAcrossTwoRooms();

        $this->withHeaders(['X-Inertia' => 'true'])
            ->put(route('events.update', $first), $this->updatePayload($first, [
                'eventName' => 'Alle geändert',
                'seriesScope' => 'all',
            ]))
            ->assertSessionMissing('success');
    }

    #[Test]
    public function shortening_a_series_trashes_only_siblings_the_user_may_delete(): void
    {
        [$first, $series, $roomA] = $this->seriesAcrossTwoRooms();
        $this->actingAs($this->adminOf($roomA));

        $this->putJson(route('events.update', $first), $this->updatePayload($first, [
            'is_series' => true,
            'seriesFrequency' => 2,
            'seriesEndDate' => '2026-10-12',
            'seriesScope' => 'all',
        ]))->assertSuccessful()->assertJsonPath('skipped_series_events', 2);

        $this->assertSame(
            ['2026-10-05', '2026-10-12', '2026-10-26', '2026-11-02'],
            Event::query()->where('series_id', $series->id)->orderBy('start_time')->get()
                ->map(fn (Event $event): string => Carbon::parse($event->start_time)->toDateString())->all()
        );
        $this->assertSame(1, Event::onlyTrashed()->where('series_id', $series->id)->count());
    }

    #[Test]
    public function series_edits_still_reach_every_sibling_for_people_with_rights_on_all(): void
    {
        [$first, $series] = $this->seriesAcrossTwoRooms();

        $this->putJson(route('events.update', $first), $this->updatePayload($first, [
            'eventName' => 'Alle geändert',
            'seriesScope' => 'all',
        ]))->assertSuccessful()->assertJsonPath('skipped_series_events', 0);

        $this->assertSame(
            ['Alle geändert'],
            Event::query()->where('series_id', $series->id)->pluck('eventName')->unique()->values()->all()
        );
    }
}
