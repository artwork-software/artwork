<?php

namespace App\Http\Controllers;

use Artwork\Modules\ArtistResidency\Services\ArtistResidencyContactTypeService;
use Artwork\Modules\Category\Models\Category;
use Artwork\Modules\CompanyType\Models\CompanyType;
use Artwork\Modules\Contract\Models\ContractStatus;
use Artwork\Modules\Contract\Models\ContractType;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Currency\Models\Currency;
use Artwork\Modules\Genre\Models\Genre;
use Artwork\Modules\Project\Models\ProjectCreateSettings;
use Artwork\Modules\Project\Models\ProjectState;
use Artwork\Modules\Sector\Models\Sector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Artwork\Core\Validation\MasterDataName;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Inertia\Response;
use Inertia\ResponseFactory;

class CategoryController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Category::class);
    }

    /**
     * Reiter „Stammdaten“: jede Liste nach Name sortiert, je Eintrag mit `usage_count`
     * (Zahl der nicht gelöschten Projekte bzw. Verträge, die den Eintrag verwenden).
     */
    public function index(): Response|ResponseFactory
    {
        return inertia('Settings/ProjectSettings', [
            'categories' => $this->withProjectCount(Category::query()),
            'genres' => $this->withProjectCount(Genre::query()),
            'sectors' => $this->withProjectCount(Sector::query()),
            'contractTypes' => $this->withUsageCount(
                ContractType::query()->select(['id', 'name', 'color'])->orderBy('name')->get(),
                'contracts',
                'contract_type_id'
            ),
            'companyTypes' => $this->withUsageCount(
                CompanyType::query()->select(['id', 'name', 'color'])->orderBy('name')->get(),
                'contracts',
                'company_type_id'
            ),
            'currencies' => $this->withUsageCount(
                Currency::query()->select(['id', 'name', 'color'])->orderBy('name')->get(),
                'contracts',
                'currency_id'
            ),
            'contractStatuses' => $this->contractStatusesWithUsage(),
            'states' => $this->withUsageCount(
                ProjectState::query()->select(['id', 'name', 'color', 'is_planning'])->orderBy('name')->get(),
                'projects',
                'state'
            ),
        ]);
    }

    /**
     * Reiter „Projekterstellung“: Schalter und Regeln für das Anlegen von Projekten.
     */
    public function creationSettings(ProjectCreateSettings $projectCreateSettings): Response|ResponseFactory
    {
        $this->authorize('viewAny', Category::class);

        return inertia('Settings/ProjectCreationSettings', [
            'createSettings' => $projectCreateSettings->toArray(),
        ]);
    }

    /**
     * Genres, Kategorien und Bereiche: Zahl der zugeordneten, nicht gelöschten Projekte per Unterabfrage,
     * ohne die Projekte selbst zu laden.
     *
     * @param Builder<Category>|Builder<Genre>|Builder<Sector> $query
     * @return Collection<int, array{id: int, name: string, color: string|null, usage_count: int}>
     */
    private function withProjectCount(Builder $query): Collection
    {
        return $query
            ->select(['id', 'name', 'color'])
            ->withCount('projects')
            ->orderBy('name')
            ->get()
            ->map(static fn (Model $item): array => [
                'id' => $item->getKey(),
                'name' => $item->getAttribute('name'),
                'color' => $item->getAttribute('color'),
                'usage_count' => (int) $item->getAttribute('projects_count'),
            ])
            ->values();
    }

    /**
     * Hängt jedem Eintrag die Zahl der nicht gelöschten Zeilen an, die auf ihn zeigen. Eine Abfrage je Liste.
     *
     * @param Collection<int, Model> $items
     * @return Collection<int, Model>
     */
    private function withUsageCount(Collection $items, string $table, string $foreignKey): Collection
    {
        $counts = DB::table($table)
            ->whereNull('deleted_at')
            ->whereIn($foreignKey, $items->pluck('id'))
            ->groupBy($foreignKey)
            ->selectRaw($foreignKey . ' as item_id, count(*) as usage_count')
            ->pluck('usage_count', 'item_id');

        return $items->each(
            static fn (Model $item) => $item->setAttribute('usage_count', (int) ($counts[$item->getKey()] ?? 0))
        );
    }

    /**
     * Vertragsstatus: gespeichert wird am Vertrag der Name, die Verwendung zählt daher über den Text.
     *
     * @return Collection<int, ContractStatus>
     */
    private function contractStatusesWithUsage(): Collection
    {
        $statuses = ContractStatus::query()->select(['id', 'name', 'color'])->orderBy('name')->get();
        $counts = DB::table('contracts')
            ->whereNull('deleted_at')
            ->whereIn('contract_state', $statuses->pluck('name'))
            ->groupBy('contract_state')
            ->selectRaw('contract_state, count(*) as usage_count')
            ->pluck('usage_count', 'contract_state');

        return $statuses->each(
            static fn (ContractStatus $status) => $status->setAttribute(
                'usage_count',
                (int) ($counts[$status->name] ?? 0)
            )
        );
    }

    public function artistResidencySettings(
        ArtistResidencyContactTypeService $contactTypeService
    ): Response|ResponseFactory {
        $this->authorize('viewAny', Category::class);

        $generalSettings = app(\Artwork\Modules\GeneralSettings\Models\GeneralSettings::class);

        return inertia('Settings/ArtistResidencySettings', [
            'breakfastDeductionPerDay' => $generalSettings->breakfast_deduction_per_day,
            'artistResidencyDoNotSaveDefault' => $generalSettings->artist_residency_do_not_save_default,
            'artistResidencyDailyAllowanceDefault' => $generalSettings->artist_residency_daily_allowance_default,
            'artistResidencyNameColumns' => $generalSettings->artist_residency_name_columns,
            // Weitere Kontaktarten (Adressbücher) für Aufenthalte: Auswahl und aktueller Stand
            'artistResidencyContactTypes' => $contactTypeService->selectableTypes()
                ->map(static fn ($type): array => [
                    'id' => $type->id,
                    'name' => $type->name,
                    'mirrored' => CrmSystemContactTypeEnum::isMirrored($type->slug),
                ])
                ->values(),
            'artistResidencyContactTypeIds' => $contactTypeService->additionalTypeIds(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        MasterDataName::validate($request);

        Category::create([
            'name' => $request->name,
            'color' => $request->color
        ]);
        return Redirect::back();
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        MasterDataName::validate($request, updating: true);

        $category->update($request->only(['name', 'color']));

        return Redirect::back();
    }

    public function destroy(Category $category): RedirectResponse
    {
        $category->delete();
        return Redirect::back();
    }

    public function forceDelete(int $id): RedirectResponse
    {
        $category = Category::onlyTrashed()->findOrFail($id);

        $category->forceDelete();

        return Redirect::route('projects.settings.trashed');
    }

    public function restore(int $id): RedirectResponse
    {
        $category = Category::onlyTrashed()->findOrFail($id);

        $category->restore();

        return Redirect::route('projects.settings.trashed');
    }
}
