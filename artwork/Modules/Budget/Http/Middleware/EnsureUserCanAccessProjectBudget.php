<?php

namespace Artwork\Modules\Budget\Http\Middleware;

use Artwork\Modules\Budget\Models\BudgetSumDetails;
use Artwork\Modules\Budget\Models\CellCalculation;
use Artwork\Modules\Budget\Models\CellComment;
use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\MainPosition;
use Artwork\Modules\Budget\Models\MainPositionDetails;
use Artwork\Modules\Budget\Models\RowComment;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageAssignedDataComment;
use Artwork\Modules\Budget\Models\SubPosition;
use Artwork\Modules\Budget\Models\SubPositionRow;
use Artwork\Modules\Budget\Models\SubPositionSumDetail;
use Artwork\Modules\Budget\Models\SumComment;
use Artwork\Modules\Budget\Models\SumMoneySource;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Budget\Services\BudgetModelProjectResolverService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\Role\Enums\RoleEnum;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;

/**
 * Backend-Autorisierung für alle Budget-Endpunkte: Mutationen erfordern
 * Admin-Rolle, globale Budget-Berechtigung oder Budgetzugriff (access_budget)
 * auf dem betroffenen Projekt. Vorlagen-/globale Endpunkte erfordern die
 * Template- bzw. globale Budget-Berechtigung.
 */
class EnsureUserCanAccessProjectBudget
{
    /**
     * Request-Schlüssel (Body oder Query) => Model-Klasse zur Projekt-Auflösung.
     */
    /**
     * Erlaubte Morph-Ziele der Budgetsummen (sourceable_type/commentable_type); andere Klassen werden nie aufgelöst.
     */
    public const SUM_MORPH_ALLOWLIST = [
        BudgetSumDetails::class,
        MainPositionDetails::class,
        SubPositionSumDetail::class,
    ];

    private const INPUT_KEY_MODEL_MAP = [
        'table_id' => Table::class,
        'column_id' => Column::class,
        'columnId' => Column::class,
        'first_column_id' => Column::class,
        'second_column_id' => Column::class,
        'cell_id' => ColumnCell::class,
        'selectedCell' => ColumnCell::class,
        'sub_position_id' => SubPosition::class,
        'subPosition_id' => SubPosition::class,
        'subPositionId' => SubPosition::class,
        'main_position_id' => MainPosition::class,
        'mainPosition_id' => MainPosition::class,
        'mainPositionId' => MainPosition::class,
        'sub_position_row_id' => SubPositionRow::class,
        'selectedRow' => SubPositionRow::class,
        'sageAssignedDataId' => SageAssignedData::class,
        'sage_assigned_data_id' => SageAssignedData::class,
    ];

    /**
     * Listen-Ids (Reorder-Endpunkte): jedes Element muss zu einem Projekt mit Budgetzugriff gehören.
     */
    private const INPUT_ARRAY_KEY_MODEL_MAP = [
        'main_position_ids' => MainPosition::class,
        'sub_position_ids' => SubPosition::class,
    ];

    /**
     * Routen, die die Position als generisches "id" senden (Prüfanfragen).
     */
    private const ROUTE_ID_MODEL_MAP = [
        'project.budget.verified.main-position.request' => MainPosition::class,
        'project.budget.verified.sub-position.request' => SubPosition::class,
    ];

    /**
     * Budget-Models, die immer an einer Tabelle hängen: löst eines davon auf kein Projekt auf, ist es
     * Teil einer Vorlage. SageNotAssignedData fehlt bewusst – projektlose Datensätze sind globale
     * Sage-Daten und laufen über die SageNotAssignedDataPolicy.
     */
    private const TABLE_BOUND_MODELS = [
        Table::class,
        Column::class,
        ColumnCell::class,
        MainPosition::class,
        SubPosition::class,
        SubPositionRow::class,
        SageAssignedData::class,
        BudgetSumDetails::class,
        MainPositionDetails::class,
        SubPositionSumDetail::class,
    ];

    /**
     * Route-gebundene Models, die unwrap() erst auf ihr Budget-Model zurückführt.
     */
    private const WRAPPED_MODELS = [
        CellComment::class,
        CellCalculation::class,
        RowComment::class,
        SageAssignedDataComment::class,
        SumMoneySource::class,
        SumComment::class,
    ];

    /**
     * Routen, die eine Vorlage nur als Quelle lesen und in ein Projekt übernehmen.
     */
    private const TEMPLATE_SOURCE_ROUTES = [
        'project.budget.template.use',
    ];

    /**
     * Wurde im aktuellen Request ein Vorlagen-Objekt (Budget-Model ohne Projekt) referenziert?
     */
    private bool $referencesTemplateModel = false;

    public function __construct(
        private readonly BudgetModelProjectResolverService $projectResolverService,
    ) {
    }

    /**
     * Budgetzugriff irgendwo (Admin, globale Budgetrechte, Vorlagen-Rechte, access_budget an einem
     * Projekt); für projektlose Hilfsendpunkte wie die Konten-/Kostenstellen-Suche.
     */
    public static function hasAnyBudgetAccess(?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        if (
            $user->hasRole(RoleEnum::ARTWORK_ADMIN->value)
            || $user->canAny([
                PermissionEnum::GLOBAL_PROJECT_BUDGET_ADMIN->value,
                PermissionEnum::BUDGET_SETTINGS_UPDATE->value,
                PermissionEnum::UPDATE_BUDGET_TEMPLATES->value,
                PermissionEnum::VIEW_BUDGET_TEMPLATES->value,
            ])
        ) {
            return true;
        }

        return Project::query()
            ->whereHas('access_budget', fn ($query) => $query->where('users.id', $user->id))
            ->exists();
    }

    /**
     * Budgetzugriff auf genau dieses Projekt: Admin, globale Budgetrechte oder access_budget im Team.
     */
    public static function canAccessProjectBudget(?User $user, Project $project): bool
    {
        if ($user === null) {
            return false;
        }

        if (
            $user->hasRole(RoleEnum::ARTWORK_ADMIN->value)
            || $user->can(PermissionEnum::GLOBAL_PROJECT_BUDGET_ADMIN->value)
        ) {
            return true;
        }

        if ($project->relationLoaded('access_budget')) {
            return $project->access_budget->contains('id', $user->id);
        }

        return $project->access_budget()->where('users.id', $user->id)->exists();
    }

    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        abort_unless((bool) $user, 401);

        if (
            $user->hasRole(RoleEnum::ARTWORK_ADMIN->value)
            || $user->canAny([
                PermissionEnum::GLOBAL_PROJECT_BUDGET_ADMIN->value,
            ])
        ) {
            return $next($request);
        }

        $this->referencesTemplateModel = false;
        $projectIds = $this->resolveProjectIds($request);

        // Vorlagen-Objekte gehören zu keinem Projekt: eine zusätzlich mitgeschickte eigene project_id
        // darf sie nicht freischalten – sonst ließen sich Vorlagen mit Budgetzugriff auf irgendein
        // Projekt bearbeiten oder löschen.
        if ($this->referencesTemplateModel && !$this->mayTouchTemplates($request, $user)) {
            abort(403);
        }

        if ($projectIds !== []) {
            // JEDES referenzierte Projekt muss freigegeben sein — sonst ließe
            // sich mit einer eigenen project_id/table_id im Body eine fremde
            // column_id/row_id am Zugriffscheck vorbeischleusen (Cross-Projekt-IDOR).
            $accessibleCount = Project::query()
                ->whereIn('id', $projectIds)
                ->whereHas('access_budget', fn ($query) => $query->where('users.id', $user->id))
                ->count();
            abort_unless($accessibleCount === count($projectIds), 403);

            return $next($request);
        }

        // Kein Projektbezug auflösbar: Vorlagen-Endpunkte (und deren Papierkorb)
        // brauchen die Template-Berechtigung, alles andere (z. B. globale
        // Sage-Aufräumaktionen) bleibt den globalen Rollen oben vorbehalten.
        $routeName = (string) $request->route()?->getName();
        if (
            $this->referencesTemplateModel
            || str_contains($routeName, 'template')
            || str_contains($routeName, 'trashed')
        ) {
            abort_unless($this->hasTemplatePermission($request, $user), 403);

            return $next($request);
        }

        abort(403);
    }

    /**
     * Lesen genügt "Budgetvorlagen einsehen"; jede Mutation braucht "Budgetvorlagen bearbeiten".
     */
    private function hasTemplatePermission(Request $request, User $user): bool
    {
        return $request->isMethodSafe()
            ? $user->canAny([
                PermissionEnum::UPDATE_BUDGET_TEMPLATES->value,
                PermissionEnum::VIEW_BUDGET_TEMPLATES->value,
            ])
            : $user->can(PermissionEnum::UPDATE_BUDGET_TEMPLATES->value);
    }

    /**
     * Vorlage als Quelle in ein Projekt übernehmen braucht nur den Budgetzugriff aufs Zielprojekt.
     */
    private function mayTouchTemplates(Request $request, User $user): bool
    {
        return in_array($request->route()?->getName(), self::TEMPLATE_SOURCE_ROUTES, true)
            || $this->hasTemplatePermission($request, $user);
    }

    /**
     * Sammelt ALLE aus dem Request auflösbaren Projekt-Ids (Route-Bindings,
     * project_id, Body-Ids, verschachtelte Payloads). Kein First-Match: jede
     * referenzierte Id zählt, damit gemischte Payloads nicht am Check vorbeikommen.
     *
     * @return array<int, int>
     */
    private function resolveProjectIds(Request $request): array
    {
        $projectIds = [];

        // 1) Route-Model-Bindings (project, column, table, columnCell, subPosition, ...)
        foreach ($request->route()?->parameters() ?? [] as $parameter) {
            if (!$parameter instanceof Model) {
                continue;
            }

            if ($parameter instanceof Project) {
                $projectIds[] = $parameter->id;
                continue;
            }

            $unwrapped = $this->unwrap($parameter);
            // Kommentar/Kalkulation ohne auflösbares Budget-Model: nie über eine mitgeschickte eigene
            // project_id freischalten (fail closed).
            abort_if($unwrapped === $parameter && in_array($parameter::class, self::WRAPPED_MODELS, true), 403);

            $projectId = $this->resolveFromModel($unwrapped);
            if ($projectId !== null) {
                $projectIds[] = $projectId;
            }
        }

        // 1b) Prüfanfragen senden die Position als "id"
        $routeModelClass = self::ROUTE_ID_MODEL_MAP[$request->route()?->getName()] ?? null;
        // Wie der Controller als Integer lesen – sonst träfe "5.9" hier nichts, dort aber Position 5.
        if ($routeModelClass !== null) {
            $this->abortIfNotScalar($request->input('id'));
        }
        if ($routeModelClass !== null && $request->filled('id')) {
            $projectId = $this->resolveFromModelId($routeModelClass, $request->integer('id'));
            if ($projectId !== null) {
                $projectIds[] = $projectId;
            }
        }

        // 2) Direkte project_id im Request (z. B. Vorlage in Projekt importieren)
        $directProjectId = $request->input('project_id');
        $this->abortIfNotScalar($directProjectId);
        if ($directProjectId !== null) {
            $projectIds[] = (int) $directProjectId;
        }

        // 2b) Vorlage aus fremdem Projekt kopieren: das Quellprojekt braucht ebenfalls Budgetzugriff
        $templateProjectId = $request->input('template_project_id');
        $this->abortIfNotScalar($templateProjectId);
        if ($templateProjectId !== null) {
            $projectIds[] = (int) $templateProjectId;
        }

        // 3) Ids im Body/Query (table_id, column_id, cell_id, ...)
        foreach (self::INPUT_KEY_MODEL_MAP as $key => $modelClass) {
            $id = $request->input($key);
            $this->abortIfNotScalar($id);
            if ($id === null) {
                continue;
            }

            $projectId = $this->resolveFromModelId($modelClass, $id);
            if ($projectId !== null) {
                $projectIds[] = $projectId;
            }
        }

        // 3b) Id-Listen (Reorder von Haupt-/Unterpositionen)
        foreach (self::INPUT_ARRAY_KEY_MODEL_MAP as $key => $modelClass) {
            foreach ((array) $request->input($key, []) as $id) {
                if ($id === null || is_array($id)) {
                    continue;
                }

                $projectId = $this->resolveFromModelId($modelClass, $id);
                if ($projectId !== null) {
                    $projectIds[] = $projectId;
                }
            }
        }

        // 4) Festschreibungs-Endpunkte senden {position: {id}, type: main|sub}
        $positionId = $request->input('position.id');
        if ($positionId !== null && !is_array($positionId)) {
            $positionClass = $request->input('type') === 'main' ? MainPosition::class : SubPosition::class;
            $projectId = $this->resolveFromModelId($positionClass, $positionId);
            if ($projectId !== null) {
                $projectIds[] = $projectId;
            }
        }

        // 5) Zeilen-Reorder sendet verschachtelt {updates: [{sub_position_id, row_ids}]}
        foreach ((array) $request->input('updates', []) as $update) {
            if (!is_array($update)) {
                continue;
            }

            $subPositionId = $update['sub_position_id'] ?? null;
            if ($subPositionId !== null && !is_array($subPositionId)) {
                $projectId = $this->resolveFromModelId(SubPosition::class, $subPositionId);
                if ($projectId !== null) {
                    $projectIds[] = $projectId;
                }
            }

            foreach ((array) ($update['row_ids'] ?? []) as $rowId) {
                if ($rowId === null || is_array($rowId)) {
                    continue;
                }

                $projectId = $this->resolveFromModelId(SubPositionRow::class, $rowId);
                if ($projectId !== null) {
                    $projectIds[] = $projectId;
                }
            }
        }

        // 6) Budgetsummen-Endpunkte senden Morph-Paare {sourceable_type, sourceable_id} bzw. {commentable_*}
        foreach (['sourceable', 'commentable'] as $morph) {
            $type = $request->input($morph . '_type');
            $id = $request->input($morph . '_id');
            if (!is_string($type) || $id === null || is_array($id)) {
                continue;
            }

            $model = $this->resolveSumMorph($type, $id);
            $projectId = $model !== null ? $this->resolveFromModel($model) : null;
            if ($projectId !== null) {
                $projectIds[] = $projectId;
            }
        }

        return array_values(array_unique($projectIds));
    }

    /**
     * Bekannte Id-Schlüssel müssen skalar sein. Eine Id als Array würde hier keinem Projekt zugeordnet,
     * der Query Builder im Controller nähme aber deren erstes Element: so ließe sich mit einer eigenen
     * project_id ein fremdes Objekt an der Prüfung vorbeischleusen.
     */
    private function abortIfNotScalar(mixed $id): void
    {
        abort_if($id !== null && !is_scalar($id), 422);
    }

    /**
     * Nur Klassen aus der Allowlist, nie beliebige Model-Namen.
     */
    private function resolveSumMorph(?string $type, mixed $id): ?Model
    {
        if ($type === null || $id === null || !in_array($type, self::SUM_MORPH_ALLOWLIST, true)) {
            return null;
        }

        return $type::withTrashed()->find($id);
    }

    /**
     * @param class-string<Model> $modelClass
     */
    private function resolveFromModelId(string $modelClass, mixed $id): ?int
    {
        $query = in_array(SoftDeletes::class, class_uses_recursive($modelClass), true)
            ? $modelClass::withTrashed()
            : $modelClass::query();

        $model = $query->find($id);
        if ($model === null) {
            return null;
        }

        return $this->resolveFromModel($model);
    }

    /**
     * Projekt eines Budget-Models; merkt sich Vorlagen-Objekte (an einer Tabelle, aber ohne Projekt).
     */
    private function resolveFromModel(Model $model): ?int
    {
        $projectId = $this->projectResolverService->resolveProjectId($model);

        if ($projectId === null && in_array($model::class, self::TABLE_BOUND_MODELS, true)) {
            $this->referencesTemplateModel = true;
        }

        return $projectId;
    }

    /**
     * Kommentare/Kalkulationen auf ihr Budget-Model zurückführen, damit der
     * Projekt-Resolver sie auflösen kann.
     */
    private function unwrap(Model $model): Model
    {
        return match (true) {
            $model instanceof CellComment => ColumnCell::withTrashed()->find($model->column_cell_id) ?? $model,
            $model instanceof CellCalculation => ColumnCell::withTrashed()->find($model->cell_id) ?? $model,
            $model instanceof RowComment =>
                SubPositionRow::withTrashed()->find($model->sub_position_row_id) ?? $model,
            $model instanceof SageAssignedDataComment => $model->sageAssignedData ?? $model,
            $model instanceof SumMoneySource =>
                $this->resolveSumMorph($model->sourceable_type, $model->sourceable_id) ?? $model,
            $model instanceof SumComment =>
                $this->resolveSumMorph($model->commentable_type, $model->commentable_id) ?? $model,
            default => $model,
        };
    }
}
