<?php

namespace App\Http\Controllers;

use Artwork\Modules\Budget\Enums\BudgetTypeEnum;
use Artwork\Modules\Budget\Models\CellCalculation;
use Artwork\Modules\Budget\Models\CellComment;
use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\MainPosition;
use Artwork\Modules\Budget\Models\RowComment;
use Artwork\Modules\Budget\Models\SubPosition;
use Artwork\Modules\Budget\Models\SubPositionRow;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Budget\Services\BudgetSumDetailsService;
use Artwork\Modules\Budget\Services\CellCalculationService;
use Artwork\Modules\Budget\Services\CellCommentService;
use Artwork\Modules\Budget\Services\ColumnCellService;
use Artwork\Modules\Budget\Services\ColumnRelevanceService;
use Artwork\Modules\Budget\Services\ColumnService;
use Artwork\Modules\Budget\Services\MainPositionDetailsService;
use Artwork\Modules\Budget\Services\MainPositionService;
use Artwork\Modules\Budget\Services\MainPositionVerifiedService;
use Artwork\Modules\Budget\Services\RowCommentService;
use Artwork\Modules\Budget\Services\SageAssignedDataService;
use Artwork\Modules\Budget\Services\SageNotAssignedDataService;
use Artwork\Modules\Budget\Services\SubPositionRowService;
use Artwork\Modules\Budget\Services\SubPositionService;
use Artwork\Modules\Budget\Services\SubPositionSumDetailService;
use Artwork\Modules\Budget\Services\SubPositionVerifiedService;
use Artwork\Modules\Budget\Services\SumCommentService;
use Artwork\Modules\Budget\Services\SumMoneySourceService;
use Artwork\Modules\Budget\Services\TableService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class BudgetTemplateController extends Controller
{
    protected ?array $columns = null;

    public function __construct(
        private readonly TableService $tableService
    ) {
    }

    /**
     * Display a listing of the resource.
     *
     */
    public function index(): Response
    {
        // Ausgewählte Zellen/Zeilen nur aus Vorlagen: das Vorlagen-Leserecht gibt keinen Zugriff auf
        // Projektbudgets, sonst ließen sich über die Query-Parameter fremde Budgets lesen.
        $templateTableIds = Table::query()->select('id')->where('is_template', true);

        $selectedCell = request('selectedCell')
            ? ColumnCell::query()
                ->whereKey(request('selectedCell'))
                ->whereIn('column_id', Column::query()->select('id')->whereIn('table_id', $templateTableIds))
                ->first()
            : null;

        $selectedRow = request('selectedRow')
            ? SubPositionRow::query()
                ->whereKey(request('selectedRow'))
                ->whereIn(
                    'sub_position_id',
                    SubPosition::query()->select('id')->whereIn(
                        'main_position_id',
                        MainPosition::query()->select('id')->whereIn('table_id', $templateTableIds)
                    )
                )
                ->first()
            : null;

        $templates = null;


        if (request('useTemplates')) {
            $templates = Table::where('is_template', true)->get();
        }

        return Inertia::render('BudgetSettingsTemplates/Index', [
            'budget' => [
                'table' => Table::where('is_template', true)
                    ->with([
                        'columns',
                        'mainPositions' => function ($query) {
                            return $query->orderBy('position');
                        },
                        'mainPositions.verified',
                        'mainPositions.subPositions' => function ($query) {
                            return $query->orderBy('position');
                        },
                        'mainPositions.subPositions.verified',
                        'mainPositions.subPositions.subPositionRows' => function ($query) {
                            return $query->orderBy('position');
                        }, 'mainPositions.subPositions.subPositionRows.cells.column'
                    ])
                    ->get(),
                'selectedCell' => $selectedCell?->load(
                    [
                        'calculations',
                        'comments.user',
                        'comments' => function ($query): void {
                            $query->orderBy('created_at', 'desc');
                        }
                    ]
                ),
                'selectedRow' => $selectedRow?->load(['comments.user', 'comments' => function ($query): void {
                    $query->orderBy('created_at', 'desc');
                }]),
                'templates' => $templates,
            ],
        ]);
    }

    public function store(Table $table, Request $request): RedirectResponse
    {
        // Budget-Middleware reicht hier nicht: Vorlagen brauchen das Vorlagen-Schreibrecht.
        abort_unless($request->user()?->can(PermissionEnum::UPDATE_BUDGET_TEMPLATES->value), 403);

        $this->createTemplate($request->template_name, $table);
        return Redirect::back();
    }

    private function createTemplate($name, $oldTable, $isTemplate = true, $projectId = null): void
    {
        $newTable = Table::create([
            'name' => $name,
            'is_template' => $isTemplate,
            'project_id' => $projectId
        ]);
        $replicatedColumns = [];
        $oldTable->columns->each(function (Column $column) use ($newTable, &$replicatedColumns): void {
            if ($column->type === 'sage') {
                return;
            }
            $replicated_column = $column->replicate()->fill(['table_id' => $newTable->id]);
            $replicated_column->save();
            $this->columns[$column->id] = $replicated_column->id;
            $replicatedColumns[$column->id] = $replicated_column;
        });

        // Verknüpfungen erst setzen, wenn alle Spalten kopiert sind: eine Summen- oder Differenzspalte
        // kann vor ihren Quellspalten stehen. Die Sage-Spalte wird nicht kopiert, ihr Bezug entfällt.
        $oldTable->columns->each(function (Column $column) use ($replicatedColumns): void {
            if (!isset($replicatedColumns[$column->id])) {
                return;
            }
            $replicatedColumns[$column->id]->update([
                'linked_first_column' => $this->columns[$column->linked_first_column] ?? null,
                'linked_second_column' => $this->columns[$column->linked_second_column] ?? null,
            ]);
        });
        $replicatedRowIds = [];

        $oldTable->mainPositions->map(function (MainPosition $mainPosition) use ($newTable, &$replicatedRowIds): void {
            // Verifizierungen hängen an der Ursprungsposition und werden nicht mitkopiert.
            $replicated_mainPosition = $mainPosition->replicate()->fill([
                'table_id' => $newTable->id,
                'is_verified' => BudgetTypeEnum::BUDGET_VERIFIED_TYPE_NOT_VERIFIED,
            ]);
            $replicated_mainPosition->save();
            $mainPosition->subPositions->map(function (SubPosition $subPosition) use (
                $replicated_mainPosition,
                &$replicatedRowIds
            ): void {
                $replicated_subPosition = $subPosition->replicate()->fill([
                    'main_position_id' => $replicated_mainPosition->id,
                    'is_verified' => BudgetTypeEnum::BUDGET_VERIFIED_TYPE_NOT_VERIFIED,
                ]);
                $replicated_subPosition->save();
                $subPosition->subPositionRows->map(
                    function (SubPositionRow $subPositionRow) use ($replicated_subPosition, &$replicatedRowIds): void {
                        $replicated_subPositionRow = $subPositionRow->replicate()->fill(
                            ['sub_position_id' => $replicated_subPosition->id]
                        );
                        $replicated_subPositionRow->save();
                        $replicatedRowIds[] = $replicated_subPositionRow->id;
                        $subPositionRow->cells->map(
                            function (ColumnCell $columnCell) use ($replicated_subPositionRow): void {
                                if ($columnCell->column->type === 'sage') {
                                    return;
                                }
                                $replicated_columnCell = $columnCell->replicate()->fill(
                                    ['sub_position_row_id' => $replicated_subPositionRow->id]
                                );
                                $replicated_columnCell->verified_value = null;
                                $replicated_columnCell->linked_money_source_id = null;
                                $replicated_columnCell->linked_type = null;
                                $replicated_columnCell->column_id = $this->columns[$columnCell->column_id];
                                $replicated_columnCell->save();
                                $columnCell->comments->map(
                                    function (CellComment $cellComment) use ($replicated_columnCell): void {
                                        $replicated_comment = $cellComment->replicate()->fill(
                                            ['column_cell_id' => $replicated_columnCell->id]
                                        );
                                        $replicated_comment->save();
                                    }
                                );
                                $columnCell->calculations->map(
                                    function (CellCalculation $cellCalculations) use ($replicated_columnCell): void {
                                        $replicated_cellCalculation = $cellCalculations->replicate()->fill(
                                            ['cell_id' => $replicated_columnCell->id]
                                        );
                                        $replicated_cellCalculation->save();
                                    }
                                );
                            }
                        );
                        $subPositionRow->comments->map(
                            function (RowComment $rowComment) use ($replicated_subPositionRow): void {
                                $replicated_rowComment = $rowComment->replicate()->fill(
                                    ['sub_position_row_id' => $replicated_subPositionRow->id]
                                );
                                $replicated_rowComment->save();
                            }
                        );
                    }
                );
            });
        });

        // Summen- und Differenzspalten neu berechnen: Ein Bezug auf die nicht übernommene Sage-Spalte zählt
        // als 0, und Spalten, die darauf aufbauen, ziehen mit.
        $columnCellService = app(ColumnCellService::class);
        foreach ($replicatedRowIds as $replicatedRowId) {
            $columnCellService->recalculateAutomaticColumns($replicatedRowId);
        }
    }

    public function useTemplate(
        Table $table,
        Request $request,
        MainPositionService $mainPositionService,
        ColumnService $columnService,
        SumCommentService $sumCommentService,
        SumMoneySourceService $sumMoneySourceService,
        SubPositionVerifiedService $subPositionVerifiedService,
        SubPositionSumDetailService $subPositionSumDetailService,
        SubPositionRowService $subPositionRowService,
        RowCommentService $rowCommentService,
        ColumnCellService $columnCellService,
        MainPositionVerifiedService $mainPositionVerifiedService,
        MainPositionDetailsService $mainPositionDetailsService,
        SubPositionService $subPositionService,
        BudgetSumDetailsService $budgetSumDetailsService,
        CellCommentService $cellCommentService,
        CellCalculationService $cellCalculationService,
        SageNotAssignedDataService $sageNotAssignedDataService,
        SageAssignedDataService $sageAssignedDataService
    ): RedirectResponse {
        $validated = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
        ]);

        // Nur Vorlagen dürfen Quelle sein: bei der eigenen Projekttabelle würde sie vor dem Kopieren gelöscht
        abort_unless($table->is_template, 404);

        $project = Project::query()->findOrFail($validated['project_id']);

        $this->deleteOldTable(
            $project,
            $mainPositionService,
            $columnService,
            $sumCommentService,
            $sumMoneySourceService,
            $subPositionVerifiedService,
            $subPositionSumDetailService,
            $subPositionRowService,
            $rowCommentService,
            $columnCellService,
            $mainPositionVerifiedService,
            $mainPositionDetailsService,
            $subPositionService,
            $budgetSumDetailsService,
            $cellCommentService,
            $cellCalculationService,
            $sageNotAssignedDataService,
            $sageAssignedDataService
        );

        $this->createTemplate($table->name, $table, false, $project->id);

        // Vorlagen können kein oder mehrere Flags mitbringen - Invariante wiederherstellen.
        if ($newTable = $project->table()->first()) {
            app(ColumnRelevanceService::class)->ensureSingleRelevantColumn($newTable);
        }

        return Redirect::back();
    }

    public function useTemplateFromProject(
        Request $request,
        MainPositionService $mainPositionService,
        ColumnService $columnService,
        SumCommentService $sumCommentService,
        SumMoneySourceService $sumMoneySourceService,
        SubPositionVerifiedService $subPositionVerifiedService,
        SubPositionSumDetailService $subPositionSumDetailService,
        SubPositionRowService $subPositionRowService,
        RowCommentService $rowCommentService,
        ColumnCellService $columnCellService,
        MainPositionVerifiedService $mainPositionVerifiedService,
        MainPositionDetailsService $mainPositionDetailsService,
        SubPositionService $subPositionService,
        BudgetSumDetailsService $budgetSumDetailsService,
        CellCommentService $cellCommentService,
        CellCalculationService $cellCalculationService,
        SageNotAssignedDataService $sageNotAssignedDataService,
        SageAssignedDataService $sageAssignedDataService
    ): void {
        $validated = $request->validate([
            'template_project_id' => ['required', 'integer', 'exists:projects,id'],
            'project_id' => ['required', 'integer', 'exists:projects,id'],
        ]);

        // Vergleich als Zahl: vorher String gegen Int, das eigene Projekt galt dadurch nie als gleich
        if ((int) $validated['template_project_id'] !== (int) $validated['project_id']) {
            $templateProject = Project::query()->findOrFail($validated['template_project_id']);
            $project = Project::query()->findOrFail($validated['project_id']);

            // Erst prüfen, dann löschen: ohne Budget im Quellprojekt war das eigene Budget sonst weg
            $sourceTable = $templateProject->table()->first();
            if ($sourceTable === null) {
                throw ValidationException::withMessages([
                    'template_project_id' => __('The selected project has no budget.'),
                ]);
            }

            $this->deleteOldTable(
                $project,
                $mainPositionService,
                $columnService,
                $sumCommentService,
                $sumMoneySourceService,
                $subPositionVerifiedService,
                $subPositionSumDetailService,
                $subPositionRowService,
                $rowCommentService,
                $columnCellService,
                $mainPositionVerifiedService,
                $mainPositionDetailsService,
                $subPositionService,
                $budgetSumDetailsService,
                $cellCommentService,
                $cellCalculationService,
                $sageNotAssignedDataService,
                $sageAssignedDataService
            );

            $this->createTemplate(
                $templateProject->name . ' Budgettabelle',
                $sourceTable,
                false,
                $project->id
            );

            // Auch beim Import aus einem Projekt: genau eine budgetrelevante Spalte sicherstellen.
            if ($newTable = $project->table()->first()) {
                app(ColumnRelevanceService::class)->ensureSingleRelevantColumn($newTable);
            }
        }
    }

    public function deleteOldTable(
        Project $project,
        MainPositionService $mainPositionService,
        ColumnService $columnService,
        SumCommentService $sumCommentService,
        SumMoneySourceService $sumMoneySourceService,
        SubPositionVerifiedService $subPositionVerifiedService,
        SubPositionSumDetailService $subPositionSumDetailService,
        SubPositionRowService $subPositionRowService,
        RowCommentService $rowCommentService,
        ColumnCellService $columnCellService,
        MainPositionVerifiedService $mainPositionVerifiedService,
        MainPositionDetailsService $mainPositionDetailsService,
        SubPositionService $subPositionService,
        BudgetSumDetailsService $budgetSumDetailsService,
        CellCommentService $cellCommentService,
        CellCalculationService $cellCalculationService,
        SageNotAssignedDataService $sageNotAssignedDataService,
        SageAssignedDataService $sageAssignedDataService
    ): void {
        /** @var Table|null $tableToDelete */
        $tableToDelete = $project->table()->first();

        // Projekte ohne Budgettabelle haben nichts zu ersetzen
        if ($tableToDelete === null) {
            return;
        }

        $this->tableService->forceDelete(
            $tableToDelete,
            $mainPositionService,
            $columnService,
            $sumCommentService,
            $sumMoneySourceService,
            $subPositionVerifiedService,
            $subPositionSumDetailService,
            $subPositionRowService,
            $rowCommentService,
            $columnCellService,
            $mainPositionVerifiedService,
            $mainPositionDetailsService,
            $subPositionService,
            $budgetSumDetailsService,
            $cellCommentService,
            $cellCalculationService,
            $sageNotAssignedDataService,
            $sageAssignedDataService
        );
    }
}
