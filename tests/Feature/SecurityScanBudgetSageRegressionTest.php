<?php

namespace Tests\Feature;

use Artwork\Modules\Budget\Models\CellComment;
use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\MainPosition;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageAssignedDataComment;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Budget\Models\SubPosition;
use Artwork\Modules\Budget\Models\SubPositionRow;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Budget\Services\BudgetService;
use Artwork\Modules\MoneySource\Models\MoneySource;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Activitylog\Models\Activity;

/**
 * Sicherheits-Scan 12/2026, Runde Budget und Sage (F3, F8, F18, F22, F25, F37, F46, F58, F61, F100).
 */
final class SecurityScanBudgetSageRegressionTest extends FeatureTestCase
{
    /**
     * Budgettabelle mit Spalte, Haupt-/Unterposition, Zeile und Zelle; Projekt- oder Vorlagentabelle.
     *
     * @return array{table: Table, cell: ColumnCell, row: SubPositionRow}
     */
    private function createBudgetCell(bool $isTemplate = false): array
    {
        $table = Table::factory()->create([
            'is_template' => $isTemplate,
            'project_id' => $isTemplate ? null : Project::factory(),
        ]);
        $column = Column::factory()->create(['table_id' => $table->id, 'position' => 0]);
        $mainPosition = MainPosition::factory()->create(['table_id' => $table->id]);
        $subPosition = SubPosition::factory()->create(['main_position_id' => $mainPosition->id]);
        $row = SubPositionRow::factory()->create(['sub_position_id' => $subPosition->id, 'position' => 0]);
        $cell = ColumnCell::factory()->create(['column_id' => $column->id, 'sub_position_row_id' => $row->id]);

        return ['table' => $table, 'cell' => $cell, 'row' => $row];
    }

    private function grantBudgetAccess(User $user, Project $project): void
    {
        $project->users()->attach($user->id, ['access_budget' => true]);
    }

    private function createBooking(ColumnCell $cell, int $sageId = 4711): SageAssignedData
    {
        return SageAssignedData::factory()->create([
            'column_cell_id' => $cell->id,
            'sage_id' => $sageId,
            'kreditor' => 'Freie Künstlerin',
            'buchungstext' => 'Honorar',
            'buchungsbetrag' => 250,
            'belegnummer' => 'B-7',
        ]);
    }

    // ---------- F3: letzte Änderung im Projektkopf ----------

    /**
     * Ältere Einträge speichern properties als Liste, neuere als Objekt mit Herkunft ("via").
     */
    private function createHeaderHistory(Project $project, User $causer, bool $storeAsList = false): ProjectTab
    {
        Activity::query()->where('subject_id', $project->id)
            ->where('subject_type', $project->getMorphClass())
            ->update(['created_at' => now()->subHours(3)]);
        foreach ([['project', 'Real change', 2], ['budget', 'Cell value changed', 1]] as [$type, $key, $hoursAgo]) {
            $activity = Activity::query()->create([
                'log_name' => $type,
                'description' => $key,
                'subject_type' => $project->getMorphClass(),
                'subject_id' => $project->id,
                'event' => 'updated',
                'causer_type' => $causer->getMorphClass(),
                'causer_id' => $causer->id,
                'properties' => [[
                    'type' => $type,
                    'translationKey' => $key,
                    'translationKeyPlaceholderValues' => ['100,00', '9.999,00'],
                ]],
                'created_at' => now()->subHours($hoursAgo),
            ]);
            if ($storeAsList) {
                DB::table('activity_log')->where('id', $activity->id)->update([
                    'properties' => json_encode([['type' => $type, 'translationKey' => $key]]),
                ]);
            }
        }

        return ProjectTab::factory()->create(['visible_for_all' => true]);
    }

    #[Test]
    public function project_header_hides_the_latest_budget_change_from_viewers_without_budget_access(): void
    {
        $project = Project::factory()->create();
        $member = User::factory()->create();
        $project->users()->attach($member->id);
        $this->actingAs($member);
        $tab = $this->createHeaderHistory($project, $member);

        $this->get(route('projects.tab', ['project' => $project->id, 'projectTab' => $tab->id]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('headerObject.project_history.0.changes.0.translationKey', 'Real change'));
    }

    #[Test]
    public function project_header_hides_budget_changes_stored_in_the_older_list_format(): void
    {
        $project = Project::factory()->create();
        $member = User::factory()->create();
        $project->users()->attach($member->id);
        $this->actingAs($member);
        $tab = $this->createHeaderHistory($project, $member, true);

        $this->get(route('projects.tab', ['project' => $project->id, 'projectTab' => $tab->id]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('headerObject.project_history.0.changes.0.translationKey', 'Real change'));
    }

    #[Test]
    public function project_header_shows_the_latest_budget_change_to_budget_members(): void
    {
        $project = Project::factory()->create();
        $member = User::factory()->create();
        $this->grantBudgetAccess($member, $project);
        $this->actingAs($member);
        $tab = $this->createHeaderHistory($project, $member);

        $this->get(route('projects.tab', ['project' => $project->id, 'projectTab' => $tab->id]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('headerObject.project_history.0.changes.0.translationKey', 'Cell value changed'));
    }

    // ---------- F8: Vorlagen-Einstellungen ----------

    #[Test]
    public function budget_template_settings_do_not_load_cells_or_rows_of_project_budgets(): void
    {
        $projectBudget = $this->createBudgetCell();
        CellComment::factory()->create(['column_cell_id' => $projectBudget['cell']->id]);
        $this->actingAsUserWith(PermissionEnum::VIEW_BUDGET_TEMPLATES->value);

        $this->get(route('budget-settings.templates', [
            'selectedCell' => $projectBudget['cell']->id,
            'selectedRow' => $projectBudget['row']->id,
        ]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('budget.selectedCell', null)
                ->where('budget.selectedRow', null));
    }

    #[Test]
    public function budget_template_settings_still_load_cells_and_rows_of_templates(): void
    {
        $template = $this->createBudgetCell(true);
        $this->actingAsUserWith(PermissionEnum::VIEW_BUDGET_TEMPLATES->value);

        $this->get(route('budget-settings.templates', [
            'selectedCell' => $template['cell']->id,
            'selectedRow' => $template['row']->id,
        ]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('budget.selectedCell.id', $template['cell']->id)
                ->where('budget.selectedRow.id', $template['row']->id));
    }

    // ---------- F18: Zellkommentare löschen ----------

    #[Test]
    public function budget_access_on_one_project_does_not_allow_deleting_cell_comments_of_another(): void
    {
        $own = $this->createBudgetCell();
        $foreign = $this->createBudgetCell();
        $comment = CellComment::factory()->create(['column_cell_id' => $foreign['cell']->id]);
        $user = User::factory()->create();
        $this->grantBudgetAccess($user, $own['table']->project);
        $this->actingAs($user);

        $this->deleteJson(route('project.budget.cell.comment.delete', $comment->id), [
            'project_id' => $own['table']->project_id,
        ])->assertForbidden();

        $this->assertNotSoftDeleted($comment);
    }

    #[Test]
    public function budget_members_can_delete_cell_comments_of_their_project(): void
    {
        $budget = $this->createBudgetCell();
        $comment = CellComment::factory()->create(['column_cell_id' => $budget['cell']->id]);
        $user = User::factory()->create();
        $this->grantBudgetAccess($user, $budget['table']->project);
        $this->actingAs($user);

        $this->deleteJson(route('project.budget.cell.comment.delete', $comment->id))->assertOk();

        $this->assertSoftDeleted($comment);
    }

    // ---------- F22, F46, F58: Payload des Budget-Tabs ----------

    /**
     * @return array{project: Project, cell: ColumnCell, booking: SageAssignedData}
     */
    private function createBudgetTabFixture(): array
    {
        $project = Project::factory()->create();
        app(BudgetService::class)->generateBasicBudgetValues($project);
        $cell = ColumnCell::query()
            ->whereIn('column_id', Column::query()->select('id')->where(
                'table_id',
                Table::query()->where('project_id', $project->id)->value('id')
            ))
            ->firstOrFail();
        CellComment::factory()->create(['column_cell_id' => $cell->id, 'description' => 'Interner Hinweis']);
        $booking = $this->createBooking($cell);
        SageAssignedDataComment::factory()->create(['sage_assigned_data_id' => $booking->id]);
        MoneySource::factory()->create(['name' => 'Kulturstiftung', 'amount' => 50000]);

        return ['project' => $project, 'cell' => $cell, 'booking' => $booking];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function cellFromPayload(array $payload, int $cellId): array
    {
        $table = $payload['BudgetTab']['budget']['table'];
        $table = is_array($table) ? $table : json_decode(json_encode($table), true);

        foreach ($table['main_positions'] as $mainPosition) {
            foreach ($mainPosition['sub_positions'] as $subPosition) {
                foreach ($subPosition['sub_position_rows'] as $row) {
                    foreach ($row['cells'] as $cell) {
                        if ($cell['id'] === $cellId) {
                            return $cell;
                        }
                    }
                }
            }
        }

        $this->fail('Zelle nicht im Payload');
    }

    /**
     * @return array<string, mixed>
     */
    private function budgetTabPayloadFor(Project $project, ColumnCell $selectedCell): array
    {
        request()->merge(['selectedCell' => $selectedCell->id]);

        return app(BudgetService::class)->getBudgetForProjectTab($project, []);
    }

    #[Test]
    public function budget_tab_hides_money_sources_comments_and_sage_details_from_viewers_without_budget_access(): void
    {
        $fixture = $this->createBudgetTabFixture();
        $viewer = User::factory()->create();
        $fixture['project']->users()->attach($viewer->id);
        $this->actingAs($viewer);

        $payload = $this->budgetTabPayloadFor($fixture['project'], $fixture['cell']);

        $this->assertArrayNotHasKey('moneySources', $payload['BudgetTab']);
        $this->assertArrayNotHasKey('projectMoneySources', $payload['BudgetTab']);
        $this->assertNull($payload['BudgetTab']['budget']['selectedCell']);
        $cell = $this->cellFromPayload($payload, $fixture['cell']->id);
        $this->assertSame([], $cell['comments']);
        $this->assertSame([], $cell['calculations']);
        $this->assertSame(1, $cell['comments_count']);
        $this->assertCount(1, $cell['sage_assigned_data']);
        $this->assertSame(
            ['id', 'buchungsbetrag', 'part_of_collective_booking'],
            array_keys($cell['sage_assigned_data'][0])
        );
        $this->assertEquals(250, $cell['sage_assigned_data'][0]['buchungsbetrag']);
    }

    #[Test]
    public function budget_tab_keeps_sage_details_for_viewers_with_sage_permission(): void
    {
        $fixture = $this->createBudgetTabFixture();
        $viewer = $this->actingAsUserWith(PermissionEnum::VIEW_PROJECT_SAGE_DATA->value);
        $fixture['project']->users()->attach($viewer->id);

        $payload = $this->budgetTabPayloadFor($fixture['project'], $fixture['cell']);

        $cell = $this->cellFromPayload($payload, $fixture['cell']->id);
        $this->assertSame('Freie Künstlerin', $cell['sage_assigned_data'][0]['kreditor']);
        $this->assertCount(1, $cell['sage_assigned_data'][0]['comments']);
        $this->assertSame([], $cell['comments']);
    }

    #[Test]
    public function budget_tab_delivers_the_full_budget_to_budget_members(): void
    {
        $fixture = $this->createBudgetTabFixture();
        $member = User::factory()->create();
        $this->grantBudgetAccess($member, $fixture['project']);
        $this->actingAs($member);

        $payload = $this->budgetTabPayloadFor($fixture['project'], $fixture['cell']);

        $this->assertArrayNotHasKey('moneySources', $payload['BudgetTab']);
        $this->assertSame($fixture['cell']->id, $payload['BudgetTab']['budget']['selectedCell']->id);
        $cell = $this->cellFromPayload($payload, $fixture['cell']->id);
        $this->assertSame('Interner Hinweis', $cell['comments'][0]['description']);
        $this->assertSame('Freie Künstlerin', $cell['sage_assigned_data'][0]['kreditor']);
    }

    // ---------- F25, F61: Kommentare an Sage-Buchungen ----------

    #[Test]
    public function sage_comment_uses_the_checked_booking_and_the_authenticated_author(): void
    {
        $own = $this->createBudgetCell();
        $foreign = $this->createBudgetCell();
        $ownBooking = $this->createBooking($own['cell']);
        $foreignBooking = $this->createBooking($foreign['cell']);
        $user = $this->actingAsUserWith(PermissionEnum::WRITE_PROJECTS->value);
        $this->grantBudgetAccess($user, $own['table']->project);
        $colleague = User::factory()->create();

        $this->post(
            route('sageAssignedDataComments.store', ['sageAssignedDataId' => $foreignBooking->id]),
            ['sageAssignedDataId' => $ownBooking->id, 'userId' => $colleague->id, 'comment' => 'Freigegeben']
        )->assertRedirect();

        $this->assertDatabaseMissing('sage_assigned_data_comments', ['sage_assigned_data_id' => $foreignBooking->id]);
        $this->assertDatabaseHas('sage_assigned_data_comments', [
            'sage_assigned_data_id' => $ownBooking->id,
            'user_id' => $user->id,
            'comment' => 'Freigegeben',
        ]);
        $this->assertDatabaseMissing('sage_assigned_data_comments', ['user_id' => $colleague->id]);
    }

    #[Test]
    public function sage_comment_on_a_foreign_booking_is_forbidden(): void
    {
        $own = $this->createBudgetCell();
        $foreign = $this->createBudgetCell();
        $foreignBooking = $this->createBooking($foreign['cell']);
        $user = $this->actingAsUserWith(PermissionEnum::WRITE_PROJECTS->value);
        $this->grantBudgetAccess($user, $own['table']->project);

        $this->post(route('sageAssignedDataComments.store'), [
            'sageAssignedDataId' => $foreignBooking->id,
            'comment' => 'Freigegeben',
        ])->assertForbidden();
    }

    // ---------- F37: Sage-Papierkorb ----------

    #[Test]
    public function sage_trash_lists_only_rows_of_projects_with_budget_access(): void
    {
        $ownProject = Project::factory()->create();
        $foreignProject = Project::factory()->create();
        $own = SageNotAssignedData::factory()->create(['project_id' => $ownProject->id]);
        $foreign = SageNotAssignedData::factory()->create(['project_id' => $foreignProject->id]);
        $global = SageNotAssignedData::factory()->create(['project_id' => null]);
        collect([$own, $foreign, $global])->each->delete();
        $user = $this->actingAsUserWith(PermissionEnum::VIEW_PROJECT_SAGE_DATA->value);
        $this->grantBudgetAccess($user, $ownProject);

        $this->get(route('sageNotAssignedData.trashed', ['project_id' => $ownProject->id, 'entitiesPerPage' => 1000]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where(
                    'sageNotAssignedDataTrashed.data',
                    fn ($rows): bool => collect($rows)->pluck('id')->all() === [$own->id]
                ));
    }

    #[Test]
    public function sage_trash_lists_global_rows_with_the_global_sage_permission(): void
    {
        $project = Project::factory()->create();
        $global = SageNotAssignedData::factory()->create(['project_id' => null]);
        $projectRow = SageNotAssignedData::factory()->create(['project_id' => $project->id]);
        collect([$global, $projectRow])->each->delete();
        $user = $this->actingAsUserWith([
            PermissionEnum::VIEW_GLOBAL_SAGE_DATA->value,
            PermissionEnum::VIEW_BUDGET_TEMPLATES->value,
        ]);

        $this->get(route('sageNotAssignedData.trashed', ['entitiesPerPage' => 1000]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sageNotAssignedDataTrashed.data', function ($rows) use ($global, $projectRow): bool {
                    $ids = collect($rows)->pluck('id');

                    return $ids->contains($global->id) && !$ids->contains($projectRow->id);
                }));
    }

    // ---------- F100: Zuordnung einer Sage-Buchung aufheben ----------

    #[Test]
    public function removing_an_assignment_keeps_copies_in_project_groups_without_budget_access(): void
    {
        $own = $this->createBudgetCell();
        $foreign = $this->createBudgetCell();
        $ownBooking = $this->createBooking($own['cell'], 990001);
        $foreignCopy = $this->createBooking($foreign['cell'], 990001);
        $foreignCopy->update(array_merge(
            $ownBooking->only(['kto_soll', 'kto_haben', 'kst_traeger', 'kst_stelle', 'buchungsbetrag']),
            ['is_group_copy' => true]
        ));
        $user = $this->actingAsUserWith(PermissionEnum::VIEW_PROJECT_SAGE_DATA->value);
        $this->grantBudgetAccess($user, $own['table']->project);

        $this->delete(route('sageAssignedData.destroy', $ownBooking->id))->assertRedirect();

        $this->assertDatabaseMissing('sage_assigned_data', ['id' => $ownBooking->id]);
        $this->assertDatabaseHas('sage_assigned_data', ['id' => $foreignCopy->id]);
        $this->assertDatabaseHas('sage_not_assigned_data', [
            'sage_id' => 990001,
            'project_id' => $own['table']->project_id,
        ]);
    }

    #[Test]
    public function removing_an_assignment_removes_accessible_copies_and_keeps_the_booking_in_its_project(): void
    {
        $first = $this->createBudgetCell();
        $second = $this->createBudgetCell();
        $booking = $this->createBooking($first['cell'], 990002);
        $copy = $this->createBooking($second['cell'], 990002);
        // Kopie in einer Projektgruppe: dieselbe Sage-Zeile wie die Buchung
        $copy->update(array_merge(
            $booking->only(['kto_soll', 'kto_haben', 'kst_traeger', 'kst_stelle', 'buchungsbetrag']),
            ['is_group_copy' => true]
        ));
        $user = $this->actingAsUserWith(PermissionEnum::VIEW_PROJECT_SAGE_DATA->value);
        $this->grantBudgetAccess($user, $first['table']->project);
        $this->grantBudgetAccess($user, $second['table']->project);

        $this->delete(route('sageAssignedData.destroy', $booking->id))->assertRedirect();

        $this->assertDatabaseMissing('sage_assigned_data', ['id' => $booking->id]);
        $this->assertDatabaseMissing('sage_assigned_data', ['id' => $copy->id]);
        $this->assertDatabaseHas('sage_not_assigned_data', [
            'sage_id' => 990002,
            'project_id' => $first['table']->project_id,
        ]);
    }

    #[Test]
    public function removing_an_assignment_leaves_other_bookings_of_the_same_sage_invoice_alone(): void
    {
        $first = $this->createBudgetCell();
        $second = $this->createBudgetCell();
        $booking = $this->createBooking($first['cell'], 990003);
        $otherPart = $this->createBooking($second['cell'], 990003);
        $otherPart->update(['kto_soll' => '9999', 'buchungsbetrag' => 700]);
        $this->actingAsAdmin();

        $this->delete(route('sageAssignedData.destroy', $booking->id))->assertRedirect();

        $this->assertDatabaseHas('sage_assigned_data', ['id' => $otherPart->id, 'column_cell_id' => $second['cell']->id]);
    }
}
