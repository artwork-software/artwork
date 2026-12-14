<?php

namespace Tests\Feature\Http\Controllers;

use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\PrintLayoutComponents;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectPrintLayout;
use Artwork\Modules\Project\Support\PrintLayoutAppearance;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

final class ProjectPrintLayoutControllerTest extends FeatureTestCase
{
    #[Test]
    public function guest_cannot_view_project_print_layout_index(): void
    {
        $this->get(route('project-print-layout.index'))
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function admin_can_view_project_print_layout_index(): void
    {
        $this->actingAsAdmin();

        $response = $this->get(route('project-print-layout.index'));

        $response->assertOk();
    }

    #[Test]
    public function component_can_be_moved_to_an_empty_cell(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);
        $first = $this->createPlacedComponent($layout, row: 1, position: 1);
        $second = $this->createPlacedComponent($layout, row: 2, position: 1);

        $this->patch(
            route('project-print-layout.components.move', ['printLayoutComponent' => $first->id]),
            ['type' => 'body', 'row' => 3, 'col' => 1]
        )->assertSessionHasNoErrors();

        // Die frei gewordene erste Zeile wird geschlossen
        $this->assertBodyRows([$second->id => 1, $first->id => 2]);
    }

    #[Test]
    public function moving_onto_an_occupied_cell_swaps_both_components(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);
        $first = $this->createPlacedComponent($layout, row: 1, position: 1);
        $second = $this->createPlacedComponent($layout, row: 2, position: 1);

        $this->patch(
            route('project-print-layout.components.move', ['printLayoutComponent' => $first->id]),
            ['type' => 'body', 'row' => 2, 'col' => 1]
        );

        $this->assertDatabaseHas('print_layout_components', [
            'id' => $first->id,
            'row' => 2,
            'position' => 1,
        ]);
        $this->assertDatabaseHas('print_layout_components', [
            'id' => $second->id,
            'row' => 1,
            'position' => 1,
        ]);
    }

    #[Test]
    public function guest_cannot_move_a_component(): void
    {
        $admin = $this->adminUser();
        $layout = $this->createLayout($admin->id);
        $component = $this->createPlacedComponent($layout, row: 1, position: 1);

        $this->patch(
            route('project-print-layout.components.move', ['printLayoutComponent' => $component->id]),
            ['type' => 'body', 'row' => 2, 'col' => 1]
        )->assertRedirect(route('login'));

        $this->assertDatabaseHas('print_layout_components', [
            'id' => $component->id,
            'row' => 1,
            'position' => 1,
        ]);
    }

    #[Test]
    public function a_layout_can_be_created_with_a_left_indent(): void
    {
        $this->actingAsAdmin();

        $this->post(route('project-print-layout.store'), [
            'name' => 'Mit Heftrand',
            'description' => null,
            'columns_header' => 1,
            'columns_footer' => 1,
            'columns_body' => 1,
            'page_margin_left_mm' => 20,
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('project_print_layouts', ['name' => 'Mit Heftrand', 'page_margin_left_mm' => 20]);
    }

    #[Test]
    public function a_layout_without_indent_starts_at_zero(): void
    {
        $this->actingAsAdmin();

        $this->post(route('project-print-layout.store'), [
            'name' => 'Ohne Angabe',
            'columns_header' => 1,
            'columns_footer' => 1,
            'columns_body' => 1,
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, ProjectPrintLayout::query()->where('name', 'Ohne Angabe')->sole()->fresh()->page_margin_left_mm);
    }

    #[Test]
    public function the_left_indent_can_be_changed_and_is_kept_when_omitted(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);
        $payload = [
            'name' => 'Test Layout',
            'columns_header' => 1,
            'columns_footer' => 1,
            'columns_body' => 1,
            'is_active' => true,
        ];

        $this->patch(route('project-print-layout.update', $layout), [...$payload, 'page_margin_left_mm' => 15])
            ->assertSessionHasNoErrors();
        $this->assertSame(15, $layout->fresh()->page_margin_left_mm);

        $this->patch(route('project-print-layout.update', $layout), $payload)->assertSessionHasNoErrors();
        $this->assertSame(15, $layout->fresh()->page_margin_left_mm);
    }

    #[Test]
    public function the_left_indent_is_validated(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);

        $this->patchJson(route('project-print-layout.update', $layout), [
            'name' => 'Test Layout',
            'columns_header' => 1,
            'columns_footer' => 1,
            'columns_body' => 1,
            'is_active' => true,
            'page_margin_left_mm' => ProjectPrintLayout::MAX_PAGE_MARGIN_LEFT_MM + 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('page_margin_left_mm');

        $this->patchJson(route('project-print-layout.update', $layout), [
            'name' => 'Test Layout',
            'columns_header' => 1,
            'columns_footer' => 1,
            'columns_body' => 1,
            'is_active' => true,
            'page_margin_left_mm' => -1,
        ])->assertUnprocessable()->assertJsonValidationErrors('page_margin_left_mm');
    }

    #[Test]
    public function a_component_can_be_inserted_as_a_new_first_row(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);
        $first = $this->createPlacedComponent($layout, row: 1, position: 1);
        $second = $this->createPlacedComponent($layout, row: 2, position: 1);
        $component = Component::create(['name' => 'Neu', 'type' => 'TextField', 'data' => []]);

        $this->post(route('project.print.layout.add.component', $layout), [
            'component_id' => $component->id,
            'type' => 'body',
            'row' => 1,
            'col' => 1,
            'insert_row' => true,
        ])->assertSessionHasNoErrors();

        $inserted = PrintLayoutComponents::query()->where('component_id', $component->id)->sole();
        $this->assertBodyRows([$inserted->id => 1, $first->id => 2, $second->id => 3]);
    }

    #[Test]
    public function a_component_can_be_inserted_between_two_rows(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);
        $first = $this->createPlacedComponent($layout, row: 1, position: 1);
        $second = $this->createPlacedComponent($layout, row: 2, position: 1);
        $component = Component::create(['name' => 'Mitte', 'type' => 'TextField', 'data' => []]);

        $this->post(route('project.print.layout.add.component', $layout), [
            'component_id' => $component->id,
            'type' => 'body',
            'row' => 2,
            'col' => 1,
            'insert_row' => true,
        ])->assertSessionHasNoErrors();

        $inserted = PrintLayoutComponents::query()->where('component_id', $component->id)->sole();
        $this->assertBodyRows([$first->id => 1, $inserted->id => 2, $second->id => 3]);
    }

    #[Test]
    public function an_occupied_cell_is_not_filled_twice(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);
        $this->createPlacedComponent($layout, row: 1, position: 1);
        $component = Component::create(['name' => 'Doppelt', 'type' => 'TextField', 'data' => []]);

        $this->postJson(route('project.print.layout.add.component', $layout), [
            'component_id' => $component->id,
            'type' => 'body',
            'row' => 1,
            'col' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('placement');

        $this->assertSame(1, $layout->components()->count());
    }

    #[Test]
    public function cells_outside_the_grid_are_rejected(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);
        $component = Component::create(['name' => 'Rand', 'type' => 'TextField', 'data' => []]);

        foreach ([['body', 1, 2], ['header', 2, 1], ['footer', 1, 0]] as [$section, $row, $col]) {
            $this->postJson(route('project.print.layout.add.component', $layout), [
                'component_id' => $component->id,
                'type' => $section,
                'row' => $row,
                'col' => $col,
            ])->assertUnprocessable();
        }

        $this->assertSame(0, $layout->components()->count());
    }

    #[Test]
    public function special_components_are_rejected_in_header_footer_and_multi_column_body(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);
        $special = Component::create([
            'name' => 'Spezial', 'type' => 'ProjectTeamComponent', 'data' => [], 'special' => true, 'sidebar_enabled' => false,
        ]);

        foreach (['header', 'footer'] as $section) {
            $this->postJson(route('project.print.layout.add.component', $layout), [
                'component_id' => $special->id, 'type' => $section, 'row' => 1, 'col' => 1,
            ])->assertUnprocessable()->assertJsonValidationErrors('placement');
        }

        $layout->update(['columns_body' => 2]);
        $this->postJson(route('project.print.layout.add.component', $layout), [
            'component_id' => $special->id, 'type' => 'body', 'row' => 1, 'col' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('placement');

        $layout->update(['columns_body' => 1]);
        $this->postJson(route('project.print.layout.add.component', $layout), [
            'component_id' => $special->id, 'type' => 'body', 'row' => 1, 'col' => 1,
        ])->assertOk();
    }

    #[Test]
    public function a_placed_component_can_be_moved_into_a_new_row(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);
        $first = $this->createPlacedComponent($layout, row: 1, position: 1);
        $second = $this->createPlacedComponent($layout, row: 2, position: 1);
        $third = $this->createPlacedComponent($layout, row: 3, position: 1);

        $this->patch(
            route('project-print-layout.components.move', ['printLayoutComponent' => $third->id]),
            ['type' => 'body', 'row' => 1, 'col' => 1, 'insert_row' => true]
        )->assertSessionHasNoErrors();

        $this->assertBodyRows([$third->id => 1, $first->id => 2, $second->id => 3]);
    }

    #[Test]
    public function a_special_component_cannot_be_swapped_into_the_header(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);
        $special = Component::create([
            'name' => 'Spezial', 'type' => 'ProjectTeamComponent', 'data' => [], 'special' => true, 'sidebar_enabled' => false,
        ]);
        $placedSpecial = PrintLayoutComponents::create([
            'project_print_layout_id' => $layout->id, 'component_id' => $special->id, 'type' => 'body', 'row' => 1, 'position' => 1,
        ]);
        $headerComponent = $this->createPlacedComponent($layout, row: 1, position: 1, section: 'header');

        // Tausch über die Kopf-Komponente: die Spezialkomponente landete im Kopf
        $this->patchJson(
            route('project-print-layout.components.move', ['printLayoutComponent' => $headerComponent->id]),
            ['type' => 'body', 'row' => 1, 'col' => 1]
        )->assertUnprocessable()->assertJsonValidationErrors('placement');

        $this->assertDatabaseHas('print_layout_components', ['id' => $placedSpecial->id, 'type' => 'body']);
        $this->assertDatabaseHas('print_layout_components', ['id' => $headerComponent->id, 'type' => 'header']);
    }

    #[Test]
    public function body_rows_can_be_moved_up_and_down(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);
        $layout->update(['columns_body' => 2]);
        $firstLeft = $this->createPlacedComponent($layout, row: 1, position: 1);
        $firstRight = $this->createPlacedComponent($layout, row: 1, position: 2);
        $second = $this->createPlacedComponent($layout, row: 2, position: 1);

        $this->patch(route('project-print-layout.rows.move', $layout), ['row' => 2, 'direction' => 'up'])
            ->assertSessionHasNoErrors();
        $this->assertBodyRows([$second->id => 1, $firstLeft->id => 2, $firstRight->id => 2]);

        $this->patch(route('project-print-layout.rows.move', $layout), ['row' => 1, 'direction' => 'down'])
            ->assertSessionHasNoErrors();
        $this->assertBodyRows([$firstLeft->id => 1, $firstRight->id => 1, $second->id => 2]);

        // Am Rand passiert nichts
        $this->patch(route('project-print-layout.rows.move', $layout), ['row' => 1, 'direction' => 'up']);
        $this->patch(route('project-print-layout.rows.move', $layout), ['row' => 2, 'direction' => 'down']);
        $this->assertBodyRows([$firstLeft->id => 1, $firstRight->id => 1, $second->id => 2]);
    }

    #[Test]
    public function moving_a_row_is_validated_and_protected(): void
    {
        $admin = $this->adminUser();
        $layout = $this->createLayout($admin->id);

        $this->patch(route('project-print-layout.rows.move', $layout), ['row' => 1, 'direction' => 'up'])
            ->assertRedirect(route('login'));

        $this->actingAs($admin);
        $this->patchJson(route('project-print-layout.rows.move', $layout), ['row' => 0, 'direction' => 'sideways'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['row', 'direction']);
    }

    #[Test]
    public function removing_a_component_closes_the_empty_row(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);
        $first = $this->createPlacedComponent($layout, row: 1, position: 1);
        $second = $this->createPlacedComponent($layout, row: 2, position: 1);
        $third = $this->createPlacedComponent($layout, row: 3, position: 1);

        $this->delete(route('project-print-layout.components.destroy', ['printLayoutComponent' => $second->id]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('print_layout_components', ['id' => $second->id]);
        $this->assertBodyRows([$first->id => 1, $third->id => 2]);
    }

    #[Test]
    public function the_appearance_is_saved_normalized(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);

        $this->patch(route('project-print-layout.appearance.update', $layout), [
            'appearance' => [
                'accent_color' => '#AA3355',
                'font' => 'serif',
                'block_style' => 'card',
                'header_style' => 'band',
                'show_logo' => false,
                'show_page_numbers' => '0',
                'unknown_key' => 'ignored',
            ],
        ])->assertSessionHasNoErrors();

        $appearance = $layout->fresh()->appearance;
        $this->assertSame('#aa3355', $appearance['accent_color']);
        $this->assertSame('serif', $appearance['font']);
        $this->assertSame('card', $appearance['block_style']);
        $this->assertSame('band', $appearance['header_style']);
        $this->assertFalse($appearance['show_logo']);
        $this->assertFalse($appearance['show_page_numbers']);
        $this->assertTrue($appearance['repeat_header_footer']);
        $this->assertSame('caps', $appearance['label_style']);
        $this->assertArrayNotHasKey('unknown_key', $appearance);
    }

    #[Test]
    public function invalid_appearance_values_are_rejected(): void
    {
        $admin = $this->actingAsAdmin();
        $layout = $this->createLayout($admin->id);

        $this->patchJson(route('project-print-layout.appearance.update', $layout), [
            'appearance' => ['accent_color' => 'red', 'font' => 'comic', 'show_logo' => 'maybe'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['appearance.accent_color', 'appearance.font', 'appearance.show_logo']);

        $this->patchJson(route('project-print-layout.appearance.update', $layout), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['appearance']);

        $this->assertNull($layout->fresh()->appearance);
    }

    #[Test]
    public function guest_cannot_change_the_appearance(): void
    {
        $layout = $this->createLayout($this->adminUser()->id);

        $this->patch(route('project-print-layout.appearance.update', $layout), [
            'appearance' => ['font' => 'serif'],
        ])->assertRedirect(route('login'));

        $this->assertNull($layout->fresh()->appearance);
    }

    #[Test]
    public function the_print_view_receives_the_appearance_with_defaults(): void
    {
        $admin = $this->actingAsAdmin();
        $project = Project::factory()->create(['name' => 'Faust']);
        $layout = $this->createLayout($admin->id);
        $layout->update(['is_active' => true, 'appearance' => ['font' => 'serif']]);

        $this->get(route('project-print-layout.show', ['project' => $project->id, 'projectPrintLayout' => $layout->id]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('appearance', array_merge(PrintLayoutAppearance::defaults(), ['font' => 'serif']))
                ->where('project.title', 'Faust'));
    }

    /**
     * @param array<int, int> $expectedRows Komponenten-ID => erwartete Zeile im Hauptteil
     */
    private function assertBodyRows(array $expectedRows): void
    {
        foreach ($expectedRows as $id => $row) {
            $this->assertDatabaseHas('print_layout_components', ['id' => $id, 'type' => 'body', 'row' => $row]);
        }
    }

    private function createLayout(int $userId): ProjectPrintLayout
    {
        return ProjectPrintLayout::create([
            'name' => 'Test Layout',
            'description' => 'Test',
            'columns_header' => 1,
            'columns_body' => 1,
            'columns_footer' => 1,
            'order' => 1,
            'user_id' => $userId,
            'notes' => ['header' => [], 'footer' => []],
        ]);
    }

    private function createPlacedComponent(
        ProjectPrintLayout $layout,
        int $row,
        int $position,
        string $section = 'body'
    ): PrintLayoutComponents {
        $component = Component::create(['name' => 'X', 'type' => 'TextArea', 'data' => []]);

        return PrintLayoutComponents::create([
            'project_print_layout_id' => $layout->id,
            'component_id' => $component->id,
            'type' => $section,
            'row' => $row,
            'position' => $position,
        ]);
    }
}
