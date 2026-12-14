<?php

namespace App\Http\Controllers;

use Artwork\Modules\MoneySource\Exports\MoneySourceListExport;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Artwork\Core\Http\Requests\SearchRequest;
use Artwork\Modules\Budget\Models\BudgetSumDetails;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\MainPosition;
use Artwork\Modules\Budget\Models\MainPositionDetails;
use Artwork\Modules\Budget\Models\SubPosition;
use Artwork\Modules\Budget\Models\SubPositionRow;
use Artwork\Modules\Budget\Models\SubPositionSumDetail;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Change\Services\ChangeService;
use Artwork\Modules\MoneySource\Http\Requests\StoreMoneySourceRequest;
use Artwork\Modules\MoneySource\Http\Requests\UpdateMoneySourceRequest;
use Artwork\Modules\MoneySource\Http\Resources\MoneySourceFileResource;
use Artwork\Modules\MoneySource\Models\MoneySource;
use Artwork\Modules\MoneySource\Services\MoneySourceCalculationService;
use Artwork\Modules\MoneySource\Models\MoneySourceCategory;
use Artwork\Modules\MoneySource\Models\MoneySourceReminder;
use Artwork\Modules\MoneySource\Models\MoneySourceTask;
use Artwork\Modules\Notification\Enums\NotificationEnum;
use Artwork\Modules\Notification\Services\NotificationService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Services\ProjectTabService;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Inertia\Response;
use Inertia\ResponseFactory;
use Psr\Log\LoggerInterface;

class MoneySourceController extends Controller
{
    /**
     * Wie viele der jüngsten Verlaufseinträge die Übersicht je Quelle lädt, um die letzte anzeigbare
     * Änderung zu finden (automatische Attribut-Logs ohne Anzeigeform werden übersprungen).
     */
    private const INDEX_HISTORY_LOOKBACK = 10;

    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly ChangeService $changeService
    ) {
    }

    public function index(MoneySourceCalculationService $moneySourceCalculationService): Response|ResponseFactory
    {
        // Verursacher gesammelt laden (vorher ein User je Aktivität) und nur mit Avatar-Feldern ausliefern;
        // die rohen activities liest die Seite nicht und gehen nicht mehr mit.
        // Die Übersicht zeigt nur die letzte Änderung: je Quelle reichen die jüngsten Einträge statt des
        // kompletten Verlaufs (der steht auf der Detailseite).
        $moneySources = MoneySource::with([
            'users',
            'categories',
            'moneySourceTasks',
            'activities' => static fn ($query) => $query->latest()->limit(self::INDEX_HISTORY_LOOKBACK),
            'activities.causer',
        ])->get();

        foreach ($moneySources as $moneySource) {
            $moneySource->sumOfPositions = $moneySourceCalculationService->getPositionSumOfOneMoneySource($moneySource);
            $moneySource->activities
                ->pluck('causer')
                ->filter(fn ($causer): bool => $causer instanceof User)
                ->each(fn (User $causer) => $causer->setVisible(User::AVATAR_FIELDS));
            $moneySource->history = array_slice($this->changeService->historyForFrontend($moneySource), 0, 1);
            $moneySource->unsetRelation('activities');
        }

        return inertia('MoneySources/MoneySourceManagement', [
            // money_sources_count: Zahl der zugeordneten Finanzierungsquellen für Zeile und Löschdialog
            'moneySourceCategories' => MoneySourceCategory::query()
                ->withCount('moneySources')
                ->orderBy('name')
                ->get(),
            'moneySources' => $moneySources,
            'moneySourceGroups' => MoneySource::with(['categories', 'moneySourceTasks'])
                ->where('is_group', true)
                ->get(),
            //is set if index is called due to redirect response of store method
            'recentlyCreatedMoneySourceId' => session('recentlyCreatedMoneySourceId')
        ]);
    }

    /**
     * Excel-Export der Übersicht. Mit `ids` werden nur die genannten Quellen in dieser Reihenfolge
     * exportiert (Stand der gefilterten und sortierten Liste), sonst alle nach Namen.
     */
    public function export(
        Request $request,
        MoneySourceCalculationService $moneySourceCalculationService
    ): BinaryFileResponse {
        $validated = $request->validate([
            'ids' => ['sometimes', 'array'],
            'ids.*' => ['integer'],
        ]);

        $query = MoneySource::with(['categories', 'moneySourceTasks']);
        if (array_key_exists('ids', $validated)) {
            $order = array_flip(array_map(intval(...), $validated['ids']));
            $moneySources = $query->whereIn('id', array_keys($order))->get()
                ->sortBy(static fn (MoneySource $moneySource): int => $order[$moneySource->id])
                ->values();
        } else {
            $moneySources = $query->orderBy('name')->get();
        }

        return (new MoneySourceListExport($moneySources, $moneySourceCalculationService))
            ->download(Str::slug(__('Sources of funding')) . '-' . now()->format('Y-m-d') . '.xlsx');
    }

    public function showSettings(): Response|ResponseFactory
    {
        return inertia('MoneySources/MoneySourceSettings', [
            // money_sources_count: Zahl der zugeordneten Finanzierungsquellen für Zeile und Löschdialog
            'moneySourceCategories' => MoneySourceCategory::query()
                ->withCount('moneySources')
                ->orderBy('name')
                ->get(),
        ]);
    }

    /**
     * Auswahlliste für Budget-Zellen und Gruppen: nur Kennung, Name und Gruppen-Flag. Betrag, Geldgeber
     * und Förderzeitraum sieht nur, wer die Finanzierungsquelle selbst öffnen darf.
     *
     * @return array<int, array{id: int, name: string, is_group: mixed}>
     * @throws AuthorizationException
     */
    public function search(SearchRequest $request): array
    {
        $this->authorize('viewAny', User::class);

        $query = $request->input('query');

        // Try Scout search first, fallback to database query if Scout fails
        try {
            $moneySources = MoneySource::search($query)->get();
        } catch (\Exception $e) {
            // Fallback to database query if Scout/Meilisearch is not available
            if (!empty($query)) {
                $moneySources = MoneySource::where('name', 'LIKE', '%' . $query . '%')->get();
            } else {
                $moneySources = MoneySource::all();
            }
        }

        $isGroup = static fn (MoneySource $moneySource): bool => (bool) $moneySource->is_group;
        $filtered = match ($request->input('type')) {
            'single' => $moneySources->reject($isGroup),
            'group' => $moneySources->filter($isGroup),
            default => $moneySources->filter(
                fn (MoneySource $moneySource): bool => $moneySource->projects->contains($request->input('projectId'))
            ),
        };

        return $filtered
            ->map(static fn (MoneySource $moneySource): array => [
                'id' => $moneySource->id,
                'name' => $moneySource->name,
                'is_group' => $moneySource->is_group,
            ])
            ->values()
            ->all();
    }

    public function create(): void
    {
    }

    public function store(StoreMoneySourceRequest $request, LoggerInterface $logger): RedirectResponse
    {
        $this->authorize('create', MoneySource::class);
        $this->authorizeLinkedMoneySources($request);

        foreach ($request->input('users', []) ?? [] as $requestUser) {
            $user = User::find($requestUser['user_id']);
            if ($user === null) {
                continue;
            }
            $notificationTitle = __(
                'notification.moneySource.add_permission',
                [
                    'moneySource' => $request->name
                ],
                $user->language
            );
            $broadcastMessage = [
                'id' => Str::uuid()->toString(),
                'type' => 'success',
                'message' => $notificationTitle
            ];

            $this->notificationService->setTitle($notificationTitle);
            $this->notificationService->setIcon('green');
            $this->notificationService->setPriority(3);
            $this->notificationService->setNotificationConstEnum(
                NotificationEnum::NOTIFICATION_BUDGET_MONEY_SOURCE_AUTH_CHANGED
            );
            $this->notificationService->setBroadcastMessage($broadcastMessage);
            $this->notificationService->setNotificationTo($user);
            $this->notificationService->createNotification();
        }

        if (!empty($request->amount)) {
            $amount = str_replace(',', '.', $request->amount);
        } else {
            $amount = 0.00;
        }

        $user = Auth::user();
        $moneySource = $user->money_sources()->create([
            'name' => $request->name,
            'amount' => $amount,
            'start_date' => $request->start_date,
            'end_date' => $request->end_date,
            'funding_start_date' => $request->funding_start_date,
            'funding_end_date' => $request->funding_end_date,
            'source_name' => $request->source_name,
            'description' => $request->description,
            'is_group' => $request->boolean('is_group'),
            'icon' => $request->boolean('is_group') ? $request->icon : null,
            'group_id' => $request->boolean('is_group') ? null : $request->group_id,
        ]);

        $moneySource->users()->sync($this->validatedUserPivotData($request));

        if ($request->boolean('is_group')) {
            foreach ($request->input('sub_money_source_ids', []) ?? [] as $sub_money_source_id) {
                $money_source = MoneySource::find($sub_money_source_id);
                $money_source->update(['group_id' => $moneySource->id]);
            }
        }

        try {
            $this->changeService->saveFromBuilder(
                $this->changeService
                    ->createBuilder()
                    ->setModelClass(MoneySource::class)
                    ->setModelId($moneySource->id)
                    ->setTranslationKey('Money source created')
            );
        } catch (\Throwable $t) {
            // Verlaufseintrag ist Beiwerk: die Quelle ist angelegt, der Fehler wird nur gemeldet
            report($t);
        }

        return back()->with(['recentlyCreatedMoneySourceId' => $moneySource->id]);
    }

    //@todo: fix phpcs error - refactor function because complexity exceeds allowed maximum
    //phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded
    public function show(
        MoneySource $moneySource,
        ProjectTabService $projectTabService,
        MoneySourceCalculationService $moneySourceCalculationService
    ): Response|ResponseFactory {
        $moneySource->load([
            'moneySourceFiles'
        ]);
        $amount = (float) $moneySource->amount;
        $subMoneySources = MoneySource::where('group_id', $moneySource->id)->get();
        // Gleiche Zellen-Auswahl wie getPositionSumOfOneMoneySource, sonst
        // weichen Detail-Liste/amount_available von Übersichts-Summe und
        // Schwellenwert-Warnung ab.
        $columns = $moneySourceCalculationService->getLinkedColumnCellsPerRow($moneySource->id);

        $subPositionSumDetails = SubPositionSumDetail::with('subPosition.mainPosition.table.project', 'sumMoneySource')
            ->whereRelation('sumMoneySource', 'money_source_id', $moneySource->id)
            ->get();

        $mainPositionSumDetails = MainPositionDetails::with('mainPosition.table.project', 'sumMoneySource')
            ->whereRelation('sumMoneySource', 'money_source_id', $moneySource->id)
            ->get();

        $budgetSumDetails = BudgetSumDetails::with('column.table.project', 'sumMoneySource')
            ->whereRelation('sumMoneySource', 'money_source_id', $moneySource->id)
            ->get();

        $linked_projects = [];
        $positions = [];
        $subMoneySourcePositions = [];
        $usersWithAccess = [];
        if ($moneySource->is_group) {
            $subMoneySourceIds = $subMoneySources->pluck('id');
            $groupColumns = $moneySourceCalculationService->getLinkedColumnCellsPerRow(
                $subMoneySourceIds->all(),
                ['subPositionRow.subPosition.mainPosition.table.project.users']
            );

            foreach ($groupColumns as $column) {
                $subPositionRow = $column->subPositionRow;
                $subPosition = $subPositionRow->subPosition;
                $mainPosition = $subPosition->mainPosition;
                $table = $mainPosition->table;
                $project = $table->project;
                foreach ($project->users as $user) {
                    if (!$user->pivot->is_manager) {
                        continue;
                    }
                    $usersWithAccess[] = $user->id;
                }
                $linked_projects[] = [
                    'id' => $project->id,
                    'name' => $project->name,
                ];
                $subMoneySourcePositions[] = [
                    'type' => $column->linked_type,
                    'value' => $column->value,
                    'subPositionName' => $subPosition->name,
                    'mainPositionName' => $mainPosition->name,
                    'project' => [
                        'id' => $project->id,
                        'name' => $project->name,
                    ],
                    'created_at' => date('d.m.Y', strtotime($column->created_at))
                ];
                if ($column->linked_type === 'EARNING') {
                    $amount += $this->parseCellAmount($column->value);
                } else {
                    $amount -= $this->parseCellAmount($column->value);
                }
            }
        } else {
            foreach ($budgetSumDetails as $detail) {
                foreach ($detail->column->table->costSums as $columnId => $costSum) {
                    if (
                        $columnId !== $detail->column_id ||
                        $detail->type !== 'COST'
                    ) {
                        continue;
                    }
                    $positions[] = [
                        'type' => $detail->sumMoneySource->linked_type,
                        'value' => $costSum,
                        'subPositionName' => "",
                        'mainPositionName' => "",
                        'project' => [
                            'id' => $detail->column->table->project->id,
                            'name' => $detail->column->table->project->name,
                        ],
                        'created_at' => date('d.m.Y', strtotime($detail->created_at))
                    ];
                    if ($detail->sumMoneySource->linked_type === 'EARNING') {
                        $amount += $this->parseCellAmount($costSum);
                    } else {
                        $amount -= $this->parseCellAmount($costSum);
                    }
                }

                foreach ($detail->column->table->earningSums as $columnId => $earningSum) {
                    if (
                        $columnId !== $detail->column_id ||
                        $detail->type !== 'EARNING'
                    ) {
                        continue;
                    }
                    $positions[] = [
                        'type' => $detail->sumMoneySource->linked_type,
                        'value' => $earningSum,
                        'subPositionName' => "",
                        'mainPositionName' => "",
                        'project' => [
                            'id' => $detail->column->table->project->id,
                            'name' => $detail->column->table->project->name,
                        ],
                        'created_at' => date('d.m.Y', strtotime($detail->created_at))
                    ];
                    if ($detail->sumMoneySource->linked_type === 'EARNING') {
                        $amount += $this->parseCellAmount($earningSum);
                    } else {
                        $amount -= $this->parseCellAmount($earningSum);
                    }
                }
            }

            foreach ($subPositionSumDetails as $detail) {
                foreach ($detail->subPosition->columnSums as $columnId => $columnSum) {
                    if ($columnId !== $detail->column_id) {
                        continue;
                    }
                    $positions[] = [
                        'type' => $detail->sumMoneySource->linked_type,
                        'value' => $columnSum['sum'],
                        'subPositionName' => 'Summe von ' . $detail->subPosition->name,
                        'mainPositionName' => $detail->subPosition->mainPosition->name,
                        'project' => [
                            'id' => $detail->subPosition->mainPosition->table->project->id,
                            'name' => $detail->subPosition->mainPosition->table->project->name,
                        ],
                        'is_sum' => true,
                        'created_at' => date('d.m.Y', strtotime($detail->created_at))
                    ];
                    if ($detail->sumMoneySource->linked_type === 'EARNING') {
                        $amount += $this->parseCellAmount($columnSum['sum']);
                    } else {
                        $amount -= $this->parseCellAmount($columnSum['sum']);
                    }
                }
            }

            foreach ($mainPositionSumDetails as $detail) {
                foreach ($detail->mainPosition->columnSums as $columnId => $columnSum) {
                    if ($columnId !== $detail->column_id) {
                        continue;
                    }
                    $positions[] = [
                        'type' => $detail->sumMoneySource->linked_type,
                        'value' => $columnSum['sum'],
                        'subPositionName' => "",
                        'mainPositionName' => "Summe von " . $detail->mainPosition->name,
                        'project' => [
                            'id' => $detail->mainPosition->table->project->id,
                            'name' => $detail->mainPosition->table->project->name,
                        ],
                        'is_sum' => true,
                        'created_at' => date('d.m.Y', strtotime($detail->created_at))
                    ];
                    if ($detail->sumMoneySource->linked_type === 'EARNING') {
                        $amount += $this->parseCellAmount($columnSum['sum']);
                    } else {
                        $amount -= $this->parseCellAmount($columnSum['sum']);
                    }
                }
            }

            // Eager load the relationship chain to avoid N+1 queries
            $columns->load(['subPositionRow.subPosition.mainPosition.table.project.users']);

            foreach ($columns as $column) {
                $subPositionRow = $column->subPositionRow;
                $subPosition = $subPositionRow->subPosition;
                $mainPosition = $subPosition->mainPosition;
                $table = $mainPosition->table;
                $project = $table->project;

                foreach ($project->users as $user) {
                    if (!$user->pivot->is_manager) {
                        continue;
                    }
                    $usersWithAccess[] = $user->id;
                }
                $linked_projects[] = [
                    'id' => $project->id,
                    'name' => $project->name,
                ];
                $positions[] = [
                    'type' => $column->linked_type,
                    'value' => $column->value,
                    'subPositionName' => $subPosition->name,
                    'mainPositionName' => $mainPosition->name,
                    'project' => [
                        'id' => $project->id,
                        'name' => $project->name,
                    ],
                    'column_name' => $column->column->name,
                    'created_at' => date('d.m.Y', strtotime($column->created_at))
                ];

                if ($column->linked_type === 'EARNING') {
                    $amount += $this->parseCellAmount($column->value);
                } else {
                    $amount -= $this->parseCellAmount($column->value);
                }
            }
        }

        $historyArray = $this->changeService->historyForFrontend($moneySource);

        return inertia('MoneySources/Show', [
            'moneySource' => [
                'id' => $moneySource->id,
                'creator' => User::find($moneySource->creator_id) ?? null,
                'name' => $moneySource->name,
                'amount' => $moneySource->amount,
                'amount_available' => $amount,
                'source_name' => $moneySource->source_name,
                'start_date' => $moneySource->start_date,
                'end_date' => $moneySource->end_date,
                'funding_start_date' => $moneySource->funding_start_date,
                'funding_end_date' => $moneySource->funding_end_date,
                'users' => $moneySource->users()->get(),
                'group_id' => $moneySource->group_id,
                'money_source_files' => MoneySourceFileResource::collection($moneySource->moneySourceFiles),
                'moneySourceGroup' => MoneySource::find($moneySource->group_id),
                'subMoneySources' => $subMoneySources->map(fn($source) => [
                    'id' => $source->id,
                    'name' => $source->name,
                ]),
                'description' => $moneySource->description,
                'is_group' => $moneySource->is_group,
                'icon' => $moneySource->icon,
                'created_at' => $moneySource->created_at,
                'updated_at' => $moneySource->updated_at,
                'tasks' => MoneySourceTask::with('money_source_task_users')
                    ->where('money_source_id', $moneySource->id)
                    ->get()
                    ->map(
                        fn($task) => [
                            'id' => $task->id,
                            'money_source_id' => $task->money_source_id,
                            'name' => $task->name,
                            'description' => $task->description,
                            'deadline' => $task->deadline,
                            'done' => (bool)$task->done,
                            'money_source_task_users' => $task->money_source_task_users,
                            'pivot' => $task->pivot
                        ]
                    ),
                'positions' => $positions,
                'subMoneySourcePositions' => $subMoneySourcePositions,
                'linked_projects' => array_unique($linked_projects, SORT_REGULAR),
                'usersWithAccess' => array_unique($usersWithAccess, SORT_NUMERIC),
                'history' => $historyArray,
                'categories' => $moneySource->categories,
                'hasSentExpirationReminderNotification' => $moneySource->reminder()
                    ->where('type', '=', MoneySourceReminder::MONEY_SOURCE_REMINDER_TYPE_EXPIRATION)
                    ->where('notification_created', '=', true)
                    ->count() > 0,
                'hasSentThresholdReminderNotification' => $moneySource->reminder()
                    ->where('type', '=', MoneySourceReminder::MONEY_SOURCE_REMINDER_TYPE_THRESHOLD)
                    ->where('notification_created', '=', true)
                    ->count() > 0
            ],
            'moneySourceGroups' => MoneySource::where('is_group', true)->get(),
            // money_sources_count: Zahl der zugeordneten Finanzierungsquellen für Zeile und Löschdialog
            'moneySourceCategories' => MoneySourceCategory::query()
                ->withCount('moneySources')
                ->orderBy('name')
                ->get(),
            'moneySources' => MoneySource::where('is_group', false)->get(),
            'linkedProjects' => $moneySource->projects()->get(),
            'first_project_budget_tab_id' => $projectTabService
                ->getFirstProjectTabWithTypeIdOrFirstProjectTabId(ProjectTabComponentEnum::BUDGET)
        ]);
    }

    public function edit(): void
    {
    }

    public function update(UpdateMoneySourceRequest $request, MoneySource $moneySource): void
    {
        $this->authorize('update', $moneySource);
        $this->authorizeLinkedMoneySources($request, $moneySource);

        $oldName = $moneySource->name;
        $oldDescription = $moneySource->description;

        $oldUsers = $moneySource->users()->get();
        $oldAmount = $moneySource->amount;

        if (!empty($request->amount)) {
            $amount = str_replace(',', '.', $request->amount);
        } else {
            $amount = 0.00;
        }

        $beforeSubMoneySources = MoneySource::where('group_id', $moneySource->id)->get();
        foreach ($beforeSubMoneySources as $beforeSubMoneySource) {
            $beforeSubMoneySource->update(['group_id' => null]);
        }

        $moneySource->users()->sync($this->validatedUserPivotData($request));

        $moneySource->update([
            'name' => $request->name,
            'amount' => $amount,
            'start_date' => $request->start_date,
            'end_date' => $request->end_date,
            'source_name' => $request->source_name,
            'description' => $request->description,
            'is_group' => $request->boolean('is_group'),
            'icon' => $request->boolean('is_group') ? $request->icon : null,
            'group_id' => $request->boolean('is_group') ? null : $request->group_id,
            'funding_start_date' => $request->funding_start_date,
            'funding_end_date' => $request->funding_end_date,
        ]);

        $newName = $moneySource->name;
        $newDescription = $moneySource->description;

        $newUsers = $moneySource->users()->get();
        $this->checkUserChanges($moneySource, $oldUsers, $newUsers);

        $newAmount = $moneySource->amount;

        if ($request->boolean('is_group')) {
            foreach ($request->input('sub_money_source_ids', []) ?? [] as $sub_money_source_id) {
                $money_source = MoneySource::find($sub_money_source_id);
                $money_source->update(['group_id' => $moneySource->id]);
            }
        }

        if ($oldName !== $newName) {
            $this->changeService->saveFromBuilder(
                $this->changeService
                    ->createBuilder()
                    ->setModelClass(MoneySource::class)
                    ->setModelId($moneySource->id)
                    ->setTranslationKey('Money source name changed')
            );
        }

        if ($oldDescription !== $newDescription && !empty($newDescription) && !empty($oldDescription)) {
            $this->changeService->saveFromBuilder(
                $this->changeService
                    ->createBuilder()
                    ->setModelClass(MoneySource::class)
                    ->setModelId($moneySource->id)
                    ->setTranslationKey('Description changed')
            );
        }

        if (empty($oldDescription) && !empty($newDescription)) {
            $this->changeService->saveFromBuilder(
                $this->changeService
                    ->createBuilder()
                    ->setModelClass(MoneySource::class)
                    ->setModelId($moneySource->id)
                    ->setTranslationKey('Description added')
            );
        }

        if (!empty($oldDescription) && empty($newDescription)) {
            $this->changeService->saveFromBuilder(
                $this->changeService
                    ->createBuilder()
                    ->setModelClass(MoneySource::class)
                    ->setModelId($moneySource->id)
                    ->setTranslationKey('Description deleted')
            );
        }

        if (floatval($oldAmount) !== floatval($newAmount)) {
            $this->changeService->saveFromBuilder(
                $this->changeService
                    ->createBuilder()
                    ->setModelClass(MoneySource::class)
                    ->setModelId($moneySource->id)
                    ->setTranslationKey('Changed original volume')
            );
        }
    }

    /**
     * group_id und sub_money_source_ids dürfen nur Quellen referenzieren, auf die schreibend
     * zugegriffen werden darf.
     *
     * @throws AuthorizationException
     */
    private function authorizeLinkedMoneySources(Request $request, ?MoneySource $self = null): void
    {
        $linkedIds = collect($request->input('sub_money_source_ids', []) ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->when($request->filled('group_id'), static fn ($ids) => $ids->push($request->integer('group_id')))
            ->unique()
            ->values();

        if ($linkedIds->isEmpty()) {
            return;
        }

        if ($self !== null && $linkedIds->contains((int) $self->getKey())) {
            throw new AuthorizationException('A money source cannot be linked to itself.');
        }

        foreach (MoneySource::query()->findMany($linkedIds) as $linked) {
            $this->authorize('update', $linked);
        }
    }

    public function updateUsers(Request $request, MoneySource $moneySource): void
    {
        $this->authorize('update', $moneySource);

        $moneySource->users()->sync($this->validatedUserPivotData($request));
        $tasks = $moneySource->moneySourceTasks()->get();
        foreach ($tasks as $task) {
            $task->money_source_task_users()->sync($moneySource->competent()->get());
        }
    }

    public function destroy(MoneySource $moneySource): RedirectResponse
    {
        $this->authorize('delete', $moneySource);

        $beforeSubMoneySources = MoneySource::where('group_id', $moneySource->id)->get();
        foreach ($beforeSubMoneySources as $beforeSubMoneySource) {
            $beforeSubMoneySource->update(['group_id' => null]);
        }
        $users = $moneySource->users()->get();
        if ($users) {
            foreach ($users as $user) {
                $notificationTitle = __(
                    'notification.moneySource.deleted',
                    ['moneySource' => $moneySource->name],
                    $user->language
                );
                $broadcastMessage = [
                    'id' => Str::uuid()->toString(),
                    'type' => 'success',
                    'message' => $notificationTitle
                ];
                $this->notificationService->setTitle($notificationTitle);
                $this->notificationService->setIcon('red');
                $this->notificationService->setPriority(2);
                $this->notificationService->setNotificationConstEnum(
                    NotificationEnum::NOTIFICATION_BUDGET_MONEY_SOURCE_AUTH_CHANGED
                );
                $this->notificationService->setBroadcastMessage($broadcastMessage);
                $this->notificationService->setNotificationTo($user);
                $this->notificationService->createNotification();
            }
        }

        $cells = ColumnCell::where('linked_money_source_id', $moneySource->id)->get();

        $cells->each(function ($cell): void {
            $cell->update(['linked_money_source_id' => null]);
        });

        $moneySource->delete();
        return Redirect::route('money_sources.index');
    }

    public function duplicate(MoneySource $moneySource): RedirectResponse
    {
        $this->authorize('create', MoneySource::class);

        $user = Auth::user();
        $newMoneySource = $user->money_sources()->create([
            'name' => __('(Copy)') . ' ' . $moneySource->name,
            'amount' => $moneySource->amount,
            'start_date' => $moneySource->start_date,
            'end_date' => $moneySource->end_date,
            'funding_start_date' => $moneySource->funding_start_date,
            'funding_end_date' => $moneySource->funding_end_date,
            'source_name' => $moneySource->source_name,
            'description' => $moneySource->description,
            'is_group' => $moneySource->is_group,
            'icon' => $moneySource->icon,
            'group_id' => $moneySource->group_id,
        ]);

        // Personen samt ihrer Rechte und die Kategorien gehören zur Kopie (Wunsch 16.11.2026)
        $newMoneySource->users()->sync(
            $moneySource->users()->get()->mapWithKeys(static fn (User $user): array => [
                $user->id => [
                    'competent' => (bool) $user->getRelation('pivot')->getAttribute('competent'),
                    'write_access' => (bool) $user->getRelation('pivot')->getAttribute('write_access'),
                ],
            ])->all()
        );
        $newMoneySource->categories()->sync($moneySource->categories()->get()->modelKeys());

        return Redirect::route('money_sources.index');
    }

    public function pin(MoneySource $moneySource): \Illuminate\Http\RedirectResponse
    {
        $user = Auth::user();
        $pinnedByUsers = $moneySource->pinned_by_users;

        if (is_null($pinnedByUsers)) {
            $pinnedByUsers = [];
        }
        if (in_array($user->id, $pinnedByUsers)) {
            // array_values: array_diff behält die Schlüssel, aus [5, 7] würde sonst {"1": 7} – das
            // Frontend erwartet eine Liste und zeigte die Quelle bei den übrigen Personen als nicht angepinnt.
            $pinnedByUsers = array_values(array_diff($pinnedByUsers, [$user->id]));
        } else {
            $pinnedByUsers[] = $user->id;
        }
        $moneySource->update(['pinned_by_users' => $pinnedByUsers]);
        return Redirect::route('money_sources.index');
    }

    private function checkUserChanges($moneySource, $oldUsers, $newUsers): void
    {
        $oldUserIds = [];
        $newUserIds = [];

        foreach ($oldUsers as $oldUser) {
            $oldUserIds[] = $oldUser->id;
        }

        foreach ($newUsers as $newUser) {
            $newUserIds[] = $newUser->id;
            if (!in_array($newUser->id, $oldUserIds)) {
                $user = User::find($newUser->id);
                if ($user === null) {
                    continue;
                }
                $notificationTitle = __(
                    'notification.moneySource.add_permission',
                    ['moneySource' => $moneySource->name],
                    $user->language
                );
                $broadcastMessage = [
                    'id' => Str::uuid()->toString(),
                    'type' => 'success',
                    'message' => $notificationTitle
                ];
                $this->notificationService->setTitle($notificationTitle);
                $this->notificationService->setIcon('green');
                $this->notificationService->setPriority(3);
                $this->notificationService->setNotificationConstEnum(
                    NotificationEnum::NOTIFICATION_BUDGET_MONEY_SOURCE_AUTH_CHANGED
                );
                $this->notificationService->setBroadcastMessage($broadcastMessage);
                $this->notificationService->setNotificationTo($user);
                $this->notificationService->createNotification();

                $this->changeService->saveFromBuilder(
                    $this->changeService
                        ->createBuilder()
                        ->setModelClass(MoneySource::class)
                        ->setModelId($moneySource->id)
                        ->setTranslationKey('User access to money source added')
                );
            }
        }

        foreach ($oldUserIds as $oldUserId) {
            if (!in_array($oldUserId, $newUserIds)) {
                $user = User::find($oldUserId);
                if ($user === null) {
                    continue;
                }
                $notificationTitle = __(
                    'notification.moneySource.remove_permission',
                    ['moneySource' => $moneySource->name],
                    $user->language
                );
                $broadcastMessage = [
                    'id' => Str::uuid()->toString(),
                    'type' => 'error',
                    'message' => $notificationTitle
                ];
                $this->notificationService->setTitle($notificationTitle);
                $this->notificationService->setIcon('red');
                $this->notificationService->setPriority(2);
                $this->notificationService->setNotificationConstEnum(
                    NotificationEnum::NOTIFICATION_BUDGET_MONEY_SOURCE_AUTH_CHANGED
                );
                $this->notificationService->setBroadcastMessage($broadcastMessage);
                $this->notificationService->setNotificationTo($user);
                $this->notificationService->createNotification();

                $this->changeService->saveFromBuilder(
                    $this->changeService
                        ->createBuilder()
                        ->setModelClass(MoneySource::class)
                        ->setModelId($moneySource->id)
                        ->setTranslationKey('User access to money source removed')
                );
            }
        }
    }

    public function updateProjects(MoneySource $moneySource, Request $request): void
    {
        $this->authorize('update', $moneySource);

        // Fehlte die Liste, löste sync(null) still alle Projektverknüpfungen
        $validated = $request->validate([
            'linkedProjectIds' => ['present', 'array'],
            'linkedProjectIds.*' => ['integer', 'exists:projects,id'],
        ]);

        $moneySource->projects()->sync($validated['linkedProjectIds']);
    }

    public function syncCategories(MoneySource $moneySource, Request $request): void
    {
        $this->authorize('update', $moneySource);

        $validated = $request->validate([
            'categoryIds' => ['present', 'array'],
            'categoryIds.*' => ['integer', 'exists:money_source_categories,id'],
        ]);

        $moneySource->categories()->sync($validated['categoryIds']);
    }

    /**
     * Zellwerte sind mit Dezimalkomma gespeichert („1234,56“); wie in
     * MoneySourceCalculationService parsen, damit die Detailseite dieselben
     * Restbeträge zeigt wie Übersicht und Schwellwert-Warnung.
     */
    private function parseCellAmount(mixed $value): float
    {
        return (float) str_replace(',', '.', (string) $value);
    }

    /**
     * Personen einer Finanzierungsquelle: nur die beiden Rechte-Felder in den Pivot übernehmen. Rohe
     * Request-Daten konnten z. B. money_source_id überschreiben und so Rechte an einer fremden Quelle anlegen.
     *
     * @return array<int, array{competent: bool, write_access: bool}>
     */
    private function validatedUserPivotData(Request $request): array
    {
        $validated = $request->validate([
            'users' => ['nullable', 'array'],
            'users.*.user_id' => ['required', 'integer', 'exists:users,id'],
            'users.*.competent' => ['nullable', 'boolean'],
            'users.*.write_access' => ['nullable', 'boolean'],
        ]);

        return collect($validated['users'] ?? [])
            ->mapWithKeys(fn (array $user): array => [
                (int) $user['user_id'] => [
                    'competent' => (bool) ($user['competent'] ?? false),
                    'write_access' => (bool) ($user['write_access'] ?? false),
                ],
            ])
            ->all();
    }
}
