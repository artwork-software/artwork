<?php

namespace Tests\Feature\Modules\Budget;

use Artwork\Modules\Project\Models\BudgetDeadlineExportTemplate;
use Artwork\Modules\User\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Vorlagen des Budget-Exports nach Stichtag: Variante, Spaltenreihenfolge und Zeitraum, geteilt für
 * alle mit Zugriff auf den Export; ändern und löschen nur die anlegende Person oder Admins.
 */
final class BudgetDeadlineExportTemplateTest extends FeatureTestCase
{
    private const PERMISSION = 'can manage global project budgets';

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Quartalsbericht',
            'is_detailed' => false,
            'columns' => ['cost_center', 'variance_costs', 'project_name'],
            'start_date' => '2026-01-01',
            'end_date' => '2026-03-31',
        ], $overrides);
    }

    #[Test]
    public function templates_require_the_global_budget_permission(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson(route('projects.export.budget-templates.index'))->assertForbidden();
        $this->postJson(route('projects.export.budget-templates.store'), $this->payload())->assertForbidden();
    }

    #[Test]
    public function a_template_stores_variant_column_order_and_period(): void
    {
        $user = $this->actingAsUserWith(self::PERMISSION);

        $this->postJson(route('projects.export.budget-templates.store'), $this->payload())
            ->assertOk()
            ->assertJson([
                'name' => 'Quartalsbericht',
                'is_detailed' => false,
                'columns' => ['cost_center', 'variance_costs', 'project_name'],
                'start_date' => '2026-01-01',
                'end_date' => '2026-03-31',
                'can_manage' => true,
            ]);

        $template = BudgetDeadlineExportTemplate::query()->sole();
        $this->assertSame($user->id, $template->created_by);
        $this->assertSame(['cost_center', 'variance_costs', 'project_name'], $template->columns);

        $this->getJson(route('projects.export.budget-templates.index'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Quartalsbericht');
    }

    #[Test]
    public function columns_must_belong_to_the_chosen_variant_and_names_are_unique(): void
    {
        $this->actingAsUserWith(self::PERMISSION);
        BudgetDeadlineExportTemplate::factory()->create(['name' => 'Quartalsbericht']);

        // Buchungstext gibt es nur im aufgeschlüsselten Export, unbekannte Spalten in keinem
        $this->postJson(route('projects.export.budget-templates.store'), $this->payload([
            'name' => 'Neu',
            'columns' => ['booking_text'],
        ]))->assertJsonValidationErrors('columns.0');
        $this->postJson(route('projects.export.budget-templates.store'), $this->payload([
            'name' => 'Neu',
            'is_detailed' => true,
            'columns' => ['unknown_column'],
        ]))->assertJsonValidationErrors('columns.0');
        $this->postJson(route('projects.export.budget-templates.store'), $this->payload([
            'name' => 'Neu',
            'is_detailed' => true,
            'columns' => ['booking_text', 'cost_center'],
        ]))->assertOk();

        $this->postJson(route('projects.export.budget-templates.store'), $this->payload())
            ->assertJsonValidationErrors('name');
        $this->postJson(route('projects.export.budget-templates.store'), $this->payload([
            'name' => 'Zeitraum',
            'end_date' => '2025-12-31',
        ]))->assertJsonValidationErrors('end_date');
    }

    #[Test]
    public function only_the_creator_or_an_admin_changes_and_deletes_a_template(): void
    {
        $template = BudgetDeadlineExportTemplate::factory()->create();
        $this->actingAsUserWith(self::PERMISSION);

        $this->getJson(route('projects.export.budget-templates.index'))->assertJsonPath('0.can_manage', false);
        $this->patchJson(
            route('projects.export.budget-templates.update', $template),
            $this->payload()
        )->assertForbidden();
        $this->deleteJson(route('projects.export.budget-templates.destroy', $template))->assertForbidden();

        $this->actingAs(User::query()->findOrFail($template->created_by)->givePermissionTo(self::PERMISSION));
        $this->patchJson(
            route('projects.export.budget-templates.update', $template),
            $this->payload(['name' => $template->name, 'columns' => ['sage', 'cost_center']])
        )->assertOk()->assertJsonPath('columns', ['sage', 'cost_center']);

        $this->actingAsAdmin();
        $this->deleteJson(route('projects.export.budget-templates.destroy', $template))->assertOk();
        $this->assertModelMissing($template);
    }
}
