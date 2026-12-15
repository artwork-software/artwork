<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Budget\Services\SageBookingAccountResolver;
use Artwork\Modules\Budget\Services\SageCollectiveBookingService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\SageApiSettings\Services\SageApiSettingsService;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;

/**
 * Liefert die Daten der Spezialkomponente "Sage-Rechnungsübersicht":
 * alle Sage-Buchungen des Projekts – sowohl die einer Budgetzelle zugeordneten (sage_assigned_data)
 * als auch die projektbezogenen, noch nicht zugeordneten (sage_not_assigned_data, Block
 * „Projektbezogene Sage-Daten" im Budget-Tab) – sortiert nach Kostenstelle, KTO und Belegdatum.
 * Soll-Buchungen stehen mit Plus, Haben-Buchungen mit Minus (signed_amount).
 */
class ProjectTabSageInvoiceOverviewService
{
    public const SOURCE_ASSIGNED = 'assigned';
    public const SOURCE_UNASSIGNED = 'unassigned';
    public const SOURCE_PARTLY_ASSIGNED = 'partly';

    public function __construct(
        private readonly SageApiSettingsService $sageApiSettingsService,
        private readonly SageCollectiveBookingService $sageCollectiveBookingService,
    ) {
    }

    /**
     * @return array{
     *     sage_enabled: bool,
     *     access: array{budget: bool, sage: bool},
     *     rows: array<int, array<string, mixed>>,
     *     total: float
     * }
     */
    public function buildPayload(Project $project, User $user): array
    {
        $sageEnabled = $this->sageApiSettingsService->isEnabled();
        $access = [
            'budget' => $this->hasBudgetAccess($project, $user),
            'sage' => $user->can(PermissionEnum::VIEW_PROJECT_SAGE_DATA->value),
        ];

        if (!$sageEnabled || !$access['budget'] || !$access['sage']) {
            return [
                'sage_enabled' => $sageEnabled,
                'access' => $access,
                'rows' => [],
                'total' => 0.0,
            ];
        }

        $bookings = $this->loadAssignedBookings($project)
            ->each(fn (SageAssignedData $booking) => $this->markSource($booking, self::SOURCE_ASSIGNED))
            ->toBase()
            ->concat(
                $this->loadUnassignedBookings($project)
                    ->each(fn (SageNotAssignedData $booking) => $this->markSource($booking, self::SOURCE_UNASSIGNED))
            );

        $this->attachAccountTitles($bookings);

        return [
            'sage_enabled' => true,
            'access' => $access,
            'rows' => $this->sortRows($this->buildRows($bookings, $project, $user)),
            // Soll-Buchungen zählen positiv, Haben-Buchungen negativ
            'total' => round(
                $bookings->sum(static fn (Model $booking): float => (float) $booking->signed_amount),
                2
            ),
        ];
    }

    /**
     * Eine Zeile je Buchung; die Einzelbuchungen einer Sammelbuchung (gleiche Sage-ID) werden zu einer
     * aufklappbaren Zeile zusammengefasst.
     *
     * @param SupportCollection<int, Model> $bookings
     * @return array<int, array<string, mixed>>
     */
    private function buildRows(SupportCollection $bookings, Project $project, User $user): array
    {
        [$collectiveParts, $singleBookings] = $bookings->partition(
            static fn (Model $booking): bool => (bool) $booking->part_of_collective_booking
        );

        $rows = $singleBookings->map(static fn (Model $booking): array => $booking->toArray())->values()->all();

        $overviews = $this->sageCollectiveBookingService->overviews(
            $collectiveParts->pluck('sage_id')->unique()->all(),
            $project,
            $user
        );

        $partsBySageId = $collectiveParts->groupBy(static fn (Model $booking): string => (string) $booking->sage_id);
        foreach ($partsBySageId as $sageId => $parts) {
            $rows[] = $this->collectiveRow((string) $sageId, $parts, $overviews[(string) $sageId] ?? []);
        }

        return $rows;
    }

    /**
     * @param SupportCollection<int, Model> $parts Einzelbuchungen der Sammelbuchung in diesem Projekt
     * @param array<string, mixed> $overview
     * @return array<string, mixed>
     */
    private function collectiveRow(string $sageId, SupportCollection $parts, array $overview): array
    {
        /** @var Model $first */
        $first = $parts->first();
        $assignedCount = $parts->where('source', self::SOURCE_ASSIGNED)->count();
        $uniform = static fn (string $attribute): bool => $parts
            ->map(static fn (Model $part): string => trim((string) $part->getAttribute($attribute)))
            ->unique()
            ->count() === 1;

        return [
            'row_key' => 'collective-' . $sageId,
            'is_collective_booking' => true,
            'sage_id' => $sageId,
            'source' => match (true) {
                $assignedCount === $parts->count() => self::SOURCE_ASSIGNED,
                $assignedCount === 0 => self::SOURCE_UNASSIGNED,
                default => self::SOURCE_PARTLY_ASSIGNED,
            },
            'kreditor' => $first->kreditor,
            'buchungstext' => $first->buchungstext,
            'belegdatum' => $first->belegdatum,
            'belegnummer' => $first->belegnummer,
            'kst_stelle' => $first->kst_stelle,
            'kst_is_mixed' => !$uniform('kst_stelle'),
            'kto' => $first->kto,
            'kto_title' => $first->kto_title,
            'kto_is_mixed' => !$uniform('kto'),
            'signed_amount' => round(
                $parts->sum(static fn (Model $part): float => (float) $part->signed_amount),
                2
            ),
            // Die Einzelbuchungen dieses Projekts mit allen Details (Buchungsdetails, Kommentare)
            'own_bookings' => $parts->map(static fn (Model $part): array => $part->toArray())->values()->all(),
            // Die ganze Sammelbuchung, auch Einzelbuchungen in anderen Projekten
            'parts' => $overview['parts'] ?? [],
            'collective_total' => $overview['total'] ?? null,
            'has_foreign_kst_traeger' => $overview['has_foreign_kst_traeger'] ?? false,
        ];
    }

    /**
     * Budgetzugriff spiegelt hasBudgetAccess() im Frontend: Admin/globale Budgetverwaltung
     * (via Gate::before bzw. Permission) oder Budgetrecht im Projektteam.
     */
    private function hasBudgetAccess(Project $project, User $user): bool
    {
        if ($user->can(PermissionEnum::GLOBAL_PROJECT_BUDGET_ADMIN->value)) {
            return true;
        }

        return $project->access_budget()->where('users.id', $user->id)->exists();
    }

    /**
     * Buchungen, die einer Zelle in der Budgettabelle des Projekts zugeordnet sind.
     *
     * @return Collection<int, SageAssignedData>
     */
    private function loadAssignedBookings(Project $project): Collection
    {
        return SageAssignedData::query()
            ->whereHas(
                'columnCell.subPositionRow.subPosition.mainPosition.table',
                static function (Builder $query) use ($project): void {
                    $query->where('project_id', $project->id);
                }
            )
            ->with([
                'comments' => static function ($query): void {
                    $query->orderBy('created_at', 'desc');
                },
                'comments.user',
            ])
            ->get();
    }

    /**
     * Projektbezogene Buchungen, die (noch) keiner Budgetzeile zugeordnet werden konnten –
     * dieselben Datensätze wie der Block „Projektbezogene Sage-Daten" im Budget-Tab.
     *
     * @return Collection<int, SageNotAssignedData>
     */
    private function loadUnassignedBookings(Project $project): Collection
    {
        return SageNotAssignedData::query()
            ->where('project_id', $project->id)
            ->get();
    }

    /**
     * Herkunft der Zeile plus ein tabellenübergreifend eindeutiger Schlüssel:
     * IDs aus sage_assigned_data und sage_not_assigned_data können kollidieren.
     */
    private function markSource(Model $booking, string $source): void
    {
        $booking->setAttribute('source', $source);
        $booking->setAttribute('row_key', $source . '-' . $booking->getKey());
    }

    /**
     * Namen zu Konten aus den Budget-Stammdaten (Konten) nachschlagen; führende Nullen zählen nicht.
     * Kein Treffer → kto_title bleibt null, das Frontend zeigt nur die Nummer.
     *
     * @param SupportCollection<int, Model> $bookings
     */
    private function attachAccountTitles(SupportCollection $bookings): void
    {
        $titles = $this->sageCollectiveBookingService->accountTitles($bookings);

        $bookings->each(static function (Model $booking) use ($titles): void {
            $booking->setAttribute(
                'kto_title',
                $titles->get(SageBookingAccountResolver::normalizeAccountNumber((string) $booking->kto))
            );
        });
    }

    /**
     * Kostenstelle → KTO → Belegdatum → Schlüssel. Nummern liegen als Text vor: erst numerisch,
     * dann textuell vergleichen, damit "4000" vor "12000" nicht lexikografisch verrutscht.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function sortRows(array $rows): array
    {
        usort($rows, static function (array $a, array $b): int {
            return self::compareNumber((string) $a['kst_stelle'], (string) $b['kst_stelle'])
                ?: self::compareNumber((string) $a['kto'], (string) $b['kto'])
                ?: strcmp((string) $a['belegdatum'], (string) $b['belegdatum'])
                ?: strcmp((string) $a['row_key'], (string) $b['row_key']);
        });

        return $rows;
    }

    private static function compareNumber(string $a, string $b): int
    {
        $a = trim($a);
        $b = trim($b);

        return ((int) $a <=> (int) $b) ?: strcmp($a, $b);
    }
}
