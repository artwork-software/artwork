<?php

namespace Tests\Feature\Http\Controllers;

use App\Http\Controllers\ExportPDFController;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Shift\Services\WorkerShiftPlanPdfBuilder;
use Artwork\Modules\User\Models\User;
use Barryvdh\Snappy\PdfWrapper;
use Illuminate\Support\Carbon;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Modus „große Schrift“ der Dienstplan-PDFs (Räume × Tage und Personenübersicht): für Ausdrucke, die
 * ausgehängt werden.
 */
final class ShiftPlanPdfLargeFontTest extends FeatureTestCase
{
    private function expectView(string $view, float $expectedScale): void
    {
        $pdf = Mockery::mock(PdfWrapper::class);
        $pdf->shouldReceive('loadView')
            ->once()
            ->with($view, Mockery::on(function (array $data) use ($expectedScale): bool {
                $this->assertSame($expectedScale, $data['fontScale']);

                return true;
            }))
            ->andReturnSelf();
        $pdf->shouldReceive('setPaper')->once()->andReturnSelf();
        $pdf->shouldReceive('setOption')->once()->andReturnSelf();
        $pdf->shouldReceive('save')->once();
        $this->app->instance(PdfWrapper::class, $pdf);
    }

    /**
     * @return array<string, mixed>
     */
    private function workerMatrixPayload(): array
    {
        return [
            'title' => 'Personalübersicht',
            'start' => '2026-07-15',
            'end' => '2026-07-16',
            'worker_types' => ['user'],
            'craft_ids' => [],
            'include_empty_workers' => false,
            'show_shifts' => true,
            'show_individual_times' => true,
            'show_day_services' => true,
            'paperSize' => 'a3',
            'paperOrientation' => 'landscape',
            'dpi' => 96,
        ];
    }

    #[Test]
    public function roomPlanUsesTheNormalFontSizeByDefault(): void
    {
        $this->actingAsUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);
        $this->expectView('pdf.shiftplan_export', 1.0);

        $this->post(route('shift.plan.export.pdf'), [
            'start' => '2026-07-13',
            'end' => '2026-07-19',
        ])->assertRedirect();
    }

    #[Test]
    public function roomPlanScalesTheFontInLargeFontMode(): void
    {
        $this->actingAsUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);
        $this->expectView('pdf.shiftplan_export', ExportPDFController::LARGE_FONT_SCALE);

        $this->post(route('shift.plan.export.pdf'), [
            'start' => '2026-07-13',
            'end' => '2026-07-19',
            'largeFont' => true,
        ])->assertRedirect();
    }

    #[Test]
    public function workerMatrixScalesTheFontInLargeFontMode(): void
    {
        $this->actingAsUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);
        $this->expectView('pdf.shiftplan_worker_matrix', ExportPDFController::LARGE_FONT_SCALE);

        $this->post(route('shift.plan.export.worker-matrix.pdf'), [
            ...$this->workerMatrixPayload(),
            'largeFont' => true,
        ])->assertRedirect();
    }

    #[Test]
    public function workerMatrixRejectsAnInvalidLargeFontValue(): void
    {
        $this->actingAsUserWith(PermissionEnum::VIEW_SHIFT_PLAN->value);

        $this->post(route('shift.plan.export.worker-matrix.pdf'), [
            ...$this->workerMatrixPayload(),
            'largeFont' => 'riesig',
        ])->assertSessionHasErrors('largeFont');
    }

    #[Test]
    public function workerMatrixPutsFewerPeopleOnAPageInLargeFontMode(): void
    {
        User::factory()->count(14)->create(['can_work_shifts' => true]);
        $builder = app(WorkerShiftPlanPdfBuilder::class);
        $options = [
            'worker_types' => ['user'],
            'include_empty_workers' => true,
            'show_shifts' => true,
            'show_individual_times' => true,
            'show_day_services' => true,
            'paperSize' => 'a3',
        ];
        $start = Carbon::parse('2026-07-13')->startOfDay();
        $end = Carbon::parse('2026-07-19')->endOfDay();

        $normal = $builder->build($start, $end, $options);
        $large = $builder->build($start, $end, [...$options, 'largeFont' => true]);

        $this->assertLessThanOrEqual(18, count($normal['pages'][0]['workers']));
        $this->assertGreaterThan(12, count($normal['pages'][0]['workers']));
        $this->assertCount(12, $large['pages'][0]['workers']);
        $this->assertGreaterThan(count($normal['pages']), count($large['pages']));

        $largePortrait = $builder->build(
            $start,
            $end,
            [...$options, 'largeFont' => true, 'paperOrientation' => 'portrait']
        );
        $this->assertSame(
            count($normal['pages'][0]['workers']),
            count($largePortrait['pages'][0]['workers']),
            'Im Hochformat bleibt die Anzahl der Personen je Seite auch in großer Schrift.'
        );
    }

    #[Test]
    public function templatesRenderTheScaledFontSizes(): void
    {
        $normal = view('pdf.shiftplan_worker_matrix', $this->emptyMatrixData())->render();
        $large = view('pdf.shiftplan_worker_matrix', [...$this->emptyMatrixData(), 'fontScale' => 1.5])->render();

        $this->assertStringContainsString('font-size: 7px', $normal);
        $this->assertStringContainsString('font-size: 10.5px', $large);
        $this->assertStringNotContainsString('font-size: 7px', $large);

        $roomData = [
            'title' => 'Plan',
            'project' => null,
            'weeks' => [],
            'rooms' => [],
            'roomLookup' => [],
            'eventTypesById' => [],
            'activeFilter' => ['rooms' => [], 'eventTypes' => [], 'crafts' => []],
            'created_by' => 'Test',
            'startDate' => '13.07.2026',
            'endDate' => '19.07.2026',
            'kwRange' => 'KW 29/2026',
            'highlightProjectId' => null,
            'highlightProjectName' => null,
            'hideEmptyRooms' => false,
        ];
        $this->assertStringContainsString('font-size: 8px', view('pdf.shiftplan_export', $roomData)->render());
        $this->assertStringContainsString(
            'font-size: 12px',
            view('pdf.shiftplan_export', [...$roomData, 'fontScale' => 1.5])->render()
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyMatrixData(): array
    {
        return [
            'pages' => [],
            'workerCount' => 0,
            'title' => 'Personalübersicht',
            'createdBy' => 'Test',
            'createdAt' => '17.12.2026 10:00',
            'startDate' => '13.07.2026',
            'endDate' => '19.07.2026',
            'kwRange' => 'KW 29/2026',
            'craftFilterNames' => [],
        ];
    }
}
