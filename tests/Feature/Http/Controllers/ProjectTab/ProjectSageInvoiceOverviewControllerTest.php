<?php

namespace Tests\Feature\Http\Controllers\ProjectTab;

use Artwork\Modules\Budget\Models\BudgetManagementAccount;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\ComponentInTab;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\SageApiSettings\Models\SageApiSettings;
use Artwork\Modules\User\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

final class ProjectSageInvoiceOverviewControllerTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['services.sage.enabled' => true]);
        SageApiSettings::query()->create([
            'host' => 'https://sage.example',
            'endpoint' => '/api',
            'user' => 'sage',
            'password' => 'secret',
            'enabled' => true,
        ]);

        // Der Endpunkt setzt eine sichtbare Platzierung der Sage-Komponente voraus
        ComponentInTab::create([
            'project_tab_id' => ProjectTab::factory()->create(['visible_for_all' => true])->id,
            'component_id' => Component::create([
                'name' => 'Sage ' . uniqid(),
                'type' => ProjectTabComponentEnum::SAGE_INVOICE_OVERVIEW->value,
                'data' => [],
                'special' => true,
            ])->id,
            'order' => 1,
        ]);
    }

    #[Test]
    public function guest_cannot_access_sage_invoice_overview(): void
    {
        $project = Project::factory()->create();

        $this->get(route('projects.tabs.sage-invoices', $project))
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function user_without_project_access_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $project = Project::factory()->create();

        $this->getJson(route('projects.tabs.sage-invoices', $project))
            ->assertForbidden();
    }

    #[Test]
    public function admin_gets_project_bookings_sorted_by_cost_center_and_account(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create();
        $otherProject = Project::factory()->create();

        BudgetManagementAccount::factory()->create(['account_number' => '4000', 'title' => 'Honorare']);

        // Absichtlich in "falscher" Reihenfolge angelegt; lexikografisch käme "12000" vor "4000"
        $this->createBooking($project, ['kst_stelle' => '900', 'sa_kto' => '4000', 'kreditor' => 'C']);
        $this->createBooking($project, ['kst_stelle' => '12000', 'sa_kto' => '6000', 'kreditor' => 'D']);
        $this->createBooking($project, ['kst_stelle' => '900', 'sa_kto' => '12000', 'kreditor' => 'B']);
        $this->createBooking($project, ['kst_stelle' => '400', 'sa_kto' => '4000', 'kreditor' => 'A']);
        // Fremdes Projekt darf nicht auftauchen
        $this->createBooking($otherProject, ['kst_stelle' => '100', 'sa_kto' => '4000', 'kreditor' => 'X']);

        $response = $this->getJson(route('projects.tabs.sage-invoices', $project))
            ->assertOk()
            ->assertJsonPath('sage_enabled', true)
            ->assertJsonPath('access.budget', true)
            ->assertJsonPath('access.sage', true)
            ->assertJsonCount(4, 'rows');

        $this->assertSame(['A', 'C', 'B', 'D'], array_column($response->json('rows'), 'kreditor'));
        $this->assertSame('Honorare', $response->json('rows.0.kto_title'));
        $this->assertNull($response->json('rows.2.kto_title'));
        $this->assertSame('4000', $response->json('rows.0.kto'));
        $this->assertSame('assigned', $response->json('rows.0.source'));
        $this->assertSame(40.0, (float) $response->json('total'));
    }

    #[Test]
    public function kto_falls_back_to_debit_account_when_general_ledger_account_is_empty(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create();
        BudgetManagementAccount::factory()->create(['account_number' => '5200', 'title' => 'Technik']);

        // Sage liefert das Sachkonto häufig leer – das Konto steht dann im Soll-Konto
        $this->createBooking($project, ['sa_kto' => '', 'kto_soll' => '5200']);

        $response = $this->getJson(route('projects.tabs.sage-invoices', $project))
            ->assertOk()
            ->assertJsonCount(1, 'rows');

        $this->assertSame('5200', $response->json('rows.0.kto'));
        $this->assertSame('Technik', $response->json('rows.0.kto_title'));
    }

    #[Test]
    public function project_related_unassigned_bookings_are_listed_alongside_assigned_ones(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create();
        $otherProject = Project::factory()->create();

        $this->createBooking($project, ['kst_stelle' => '100', 'sa_kto' => '4000', 'kreditor' => 'Zugeordnet']);

        // sichtbar: projektbezogen, nicht zugeordnet (Block "Projektbezogene Sage-Daten")
        $unassigned = $this->createUnassignedBooking($project->id, [
            'kst_stelle' => '100',
            'sa_kto' => '',
            'kto_soll' => '3000',
            'kreditor' => 'Offen',
            'buchungsbetrag' => 5,
        ]);
        // Sammelbuchung: zwei Einzelbuchungen mit derselben Sage-ID, zusammen eine aufklappbare Zeile
        foreach (['Sammel offen' => 7, 'Sammel offen 2' => 3] as $kreditor => $amount) {
            $this->createUnassignedBooking($project->id, [
                'sage_id' => 770077,
                'kst_stelle' => '200',
                'kreditor' => $kreditor,
                'part_of_collective_booking' => true,
                'buchungsbetrag' => $amount,
            ]);
        }

        // nicht sichtbar: globale Daten, fremdes Projekt, Papierkorb
        $this->createUnassignedBooking(null, ['kreditor' => 'Global']);
        $this->createUnassignedBooking($otherProject->id, ['kreditor' => 'Fremd']);
        $this->createUnassignedBooking($project->id, ['kreditor' => 'Gelöscht'])->delete();

        $response = $this->getJson(route('projects.tabs.sage-invoices', $project))
            ->assertOk()
            ->assertJsonCount(3, 'rows');

        // KST 100: KTO 3000 (offen) vor 4000 (zugeordnet); KST 200: Sammelbuchung
        $this->assertSame(['Offen', 'Zugeordnet', 'Sammel offen'], array_column($response->json('rows'), 'kreditor'));
        $this->assertSame(['unassigned', 'assigned', 'unassigned'], array_column($response->json('rows'), 'source'));
        $this->assertSame('unassigned-' . $unassigned->id, $response->json('rows.0.row_key'));
        $this->assertSame('3000', $response->json('rows.0.kto'));
        $this->assertSame('collective-770077', $response->json('rows.2.row_key'));
        $this->assertCount(2, $response->json('rows.2.parts'));
        $this->assertCount(2, $response->json('rows.2.own_bookings'));
        $this->assertSame(10.0, (float) $response->json('rows.2.signed_amount'));
        $this->assertSame(25.0, (float) $response->json('total'));
    }

    #[Test]
    public function the_parts_of_a_collective_booking_are_returned_as_one_row(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create();

        foreach (['Teil 1' => 10, 'Teil 2' => 20] as $kreditor => $amount) {
            $this->createBooking($project, [
                'sage_id' => 770078,
                'part_of_collective_booking' => true,
                'kreditor' => $kreditor,
                'buchungsbetrag' => $amount,
            ]);
        }

        $response = $this->getJson(route('projects.tabs.sage-invoices', $project))
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonCount(2, 'rows.0.parts')
            ->assertJsonPath('rows.0.is_collective_booking', true)
            ->assertJsonPath('rows.0.source', 'assigned');

        $this->assertSame(['assigned', 'assigned'], array_column($response->json('rows.0.parts'), 'status'));
        $this->assertSame(30.0, (float) $response->json('rows.0.signed_amount'));
        $this->assertSame(30.0, (float) $response->json('total'));
    }

    #[Test]
    public function credit_bookings_count_negative(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create();

        $this->createBooking($project, ['buchungsbetrag' => 100]);
        $this->createBooking($project, ['buchungsbetrag' => 30, 'booking_type' => 'credit']);

        $response = $this->getJson(route('projects.tabs.sage-invoices', $project))->assertOk();

        $this->assertEqualsCanonicalizing(
            [100.0, -30.0],
            array_map('floatval', array_column($response->json('rows'), 'signed_amount'))
        );
        $this->assertSame(70.0, (float) $response->json('total'));
    }

    #[Test]
    public function team_member_without_sage_permission_gets_access_flags_but_no_rows(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id, ['access_budget' => true, 'is_manager' => false, 'can_write' => true]);
        $this->createBooking($project);

        $this->actingAs($user);

        $this->getJson(route('projects.tabs.sage-invoices', $project))
            ->assertOk()
            ->assertJsonPath('access.budget', true)
            ->assertJsonPath('access.sage', false)
            ->assertJsonCount(0, 'rows');
    }

    #[Test]
    public function team_member_without_budget_access_gets_no_rows(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsUserWith(PermissionEnum::VIEW_PROJECT_SAGE_DATA->value);
        $project->users()->attach($user->id, ['access_budget' => false, 'is_manager' => false, 'can_write' => true]);
        $this->createBooking($project);

        $this->getJson(route('projects.tabs.sage-invoices', $project))
            ->assertOk()
            ->assertJsonPath('access.budget', false)
            ->assertJsonPath('access.sage', true)
            ->assertJsonCount(0, 'rows');
    }

    #[Test]
    public function team_member_with_budget_access_and_sage_permission_gets_rows(): void
    {
        $project = Project::factory()->create();
        $user = $this->actingAsUserWith(PermissionEnum::VIEW_PROJECT_SAGE_DATA->value);
        $project->users()->attach($user->id, ['access_budget' => true, 'is_manager' => false, 'can_write' => true]);
        $this->createBooking($project);

        $this->getJson(route('projects.tabs.sage-invoices', $project))
            ->assertOk()
            ->assertJsonCount(1, 'rows');
    }

    #[Test]
    public function disabled_sage_interface_returns_no_rows(): void
    {
        SageApiSettings::query()->update(['enabled' => false]);
        $this->actingAsAdmin();
        $project = Project::factory()->create();
        $this->createBooking($project);

        $this->getJson(route('projects.tabs.sage-invoices', $project))
            ->assertOk()
            ->assertJsonPath('sage_enabled', false)
            ->assertJsonCount(0, 'rows');
    }

    private function createUnassignedBooking(?int $projectId, array $attributes = []): SageNotAssignedData
    {
        static $sageId = 5000;

        return SageNotAssignedData::query()->create(array_merge([
            'project_id' => $projectId,
            'sage_id' => ++$sageId,
            'tan' => 1,
            'periode' => 202601,
            'kto_haben' => '1600',
            'kreditor' => 'Kreditor',
            'buchungstext' => 'Rechnung',
            'buchungsbetrag' => 10,
            'belegnummer' => 'RE-' . $sageId,
            'belegdatum' => '2026-01-15',
            'kto_soll' => '4000',
            'sa_kto' => '4000',
            'kst_traeger' => '1',
            'kst_stelle' => '100',
            'buchungsdatum' => '2026-01-16',
            'is_collective_booking' => false,
            'parent_booking_id' => null,
        ], $attributes));
    }

    private function createBooking(Project $project, array $attributes = []): SageAssignedData
    {
        $cell = ColumnCell::factory()->create();
        $cell->subPositionRow->subPosition->mainPosition->table->update([
            'project_id' => $project->id,
            'is_template' => false,
        ]);

        static $sageId = 1000;

        return SageAssignedData::query()->create(array_merge([
            'column_cell_id' => $cell->id,
            'sage_id' => ++$sageId,
            'tan' => 1,
            'periode' => 202601,
            'kto_haben' => '1600',
            'kreditor' => 'Kreditor',
            'buchungstext' => 'Rechnung',
            'buchungsbetrag' => 10,
            'belegnummer' => 'RE-' . $sageId,
            'belegdatum' => '2026-01-15',
            'kto_soll' => '4000',
            'sa_kto' => '4000',
            'kst_traeger' => '1',
            'kst_stelle' => '100',
            'buchungsdatum' => '2026-01-16',
            'is_collective_booking' => false,
            'parent_booking_id' => null,
        ], $attributes));
    }
}
