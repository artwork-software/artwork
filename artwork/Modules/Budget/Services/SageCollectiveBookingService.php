<?php

namespace Artwork\Modules\Budget\Services;

use Artwork\Modules\Budget\Http\Middleware\EnsureUserCanAccessProjectBudget;
use Artwork\Modules\Budget\Models\BudgetManagementAccount;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Artwork\Modules\Budget\Models\SageNotAssignedData;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Collection;

/**
 * Sammelbuchung = eine Rechnung, die in Sage auf mehrere Konten oder Kostenstellen aufgeteilt ist: mehrere
 * Zeilen mit derselben Sage-ID. Im Budget gibt es nur die Einzelbuchungen; die Sammelbuchung ist die Klammer
 * darum (Kennzeichen an jeder Einzelbuchung, Übersicht aller Einzelbuchungen mit ihrer Zuordnung).
 */
class SageCollectiveBookingService
{
    public const string STATUS_ASSIGNED = 'assigned';
    public const string STATUS_UNASSIGNED = 'unassigned';
    public const string STATUS_TRASHED = 'trashed';

    /**
     * Setzt an allen Buchungen einer Sage-ID, ob sie Teil einer Sammelbuchung sind. Kopien in
     * Projektgruppen zählen nicht als eigene Einzelbuchung.
     */
    public function refreshFlag(int|string $sageId): void
    {
        $assigned = SageAssignedData::query()->where('sage_id', $sageId)->get();
        $notAssigned = SageNotAssignedData::withTrashed()->where('sage_id', $sageId)->get();

        $partCount = $assigned->where('is_group_copy', false)->count() + $notAssigned->count();
        $isCollective = $partCount > 1;

        $assigned->concat($notAssigned)
            ->filter(static fn ($booking): bool => (bool) $booking->part_of_collective_booking !== $isCollective)
            ->each(static fn ($booking): bool => $booking->update(['part_of_collective_booking' => $isCollective]));
    }

    /**
     * Gehört mindestens eine Einzelbuchung der Sage-ID zum Projekt (zugeordnet in dessen Budgettabelle
     * oder projektbezogen nicht zugeordnet)? Global nicht zugeordnete zählen nur mit dem globalen Sage-Recht.
     */
    public function belongsToProject(int|string $sageId, Project $project, bool $includeGlobal): bool
    {
        $assignedInProject = SageAssignedData::query()
            ->where('sage_id', $sageId)
            ->whereHas(
                'columnCell.subPositionRow.subPosition.mainPosition.table',
                static fn ($query) => $query->where('project_id', $project->id)
            )
            ->exists();

        return $assignedInProject || SageNotAssignedData::query()
            ->where('sage_id', $sageId)
            ->where(static function ($query) use ($project, $includeGlobal): void {
                $query->where('project_id', $project->id);
                if ($includeGlobal) {
                    $query->orWhereNull('project_id');
                }
            })
            ->exists();
    }

    /**
     * Die ganze Sammelbuchung: Gesamtbetrag und alle Einzelbuchungen mit Konto, Kostenstelle, Betrag und
     * Zuordnung. Einzelbuchungen auf einen anderen Kostenträger als den des Projekts werden mitgeführt und
     * markiert.
     *
     * @return array{
     *     sage_id: int|string,
     *     total: float,
     *     reference_kst_traeger: string,
     *     has_foreign_kst_traeger: bool,
     *     parts: array<int, array<string, mixed>>
     * }
     */
    public function overview(int|string $sageId, Project $contextProject, ?User $viewer): array
    {
        return $this->overviews([$sageId], $contextProject, $viewer)[(string) $sageId];
    }

    /**
     * @param array<int, int|string> $sageIds
     * @return array<string, array<string, mixed>>
     */
    public function overviews(array $sageIds, Project $contextProject, ?User $viewer): array
    {
        $sageIds = array_values(array_unique(array_map('strval', $sageIds)));
        if ($sageIds === []) {
            return [];
        }

        $assigned = SageAssignedData::query()
            ->whereIn('sage_id', $sageIds)
            ->where('is_group_copy', false)
            ->with('columnCell.subPositionRow.subPosition.mainPosition.table.project')
            ->orderBy('id')
            ->get();
        $notAssigned = SageNotAssignedData::withTrashed()
            ->whereIn('sage_id', $sageIds)
            ->with('project')
            ->orderBy('id')
            ->get();

        $bookings = $assigned->concat($notAssigned);
        $accountTitles = $this->accountTitles($bookings);
        $referenceKstTraeger = trim((string) $contextProject->costCenter?->name);
        $projectAccess = [];

        $overviews = [];
        foreach ($sageIds as $sageId) {
            $parts = $bookings
                ->filter(static fn ($booking): bool => (string) $booking->sage_id === $sageId)
                ->values();
            $reference = $referenceKstTraeger !== ''
                ? $referenceKstTraeger
                : trim((string) $parts->first()?->kst_traeger);

            $partRows = $parts->map(fn ($booking): array => $this->partRow(
                $booking,
                $contextProject,
                $viewer,
                $reference,
                $accountTitles,
                $projectAccess
            ))->all();

            $overviews[$sageId] = [
                'sage_id' => $sageId,
                'total' => round(array_sum(array_column($partRows, 'signed_amount')), 2),
                'reference_kst_traeger' => $reference,
                'has_foreign_kst_traeger' => in_array(true, array_column($partRows, 'foreign_kst_traeger'), true),
                'parts' => $partRows,
            ];
        }

        return $overviews;
    }

    /**
     * @param Collection<int, string> $accountTitles
     * @param array<int, bool> $projectAccess
     * @return array<string, mixed>
     */
    private function partRow(
        SageAssignedData|SageNotAssignedData $booking,
        Project $contextProject,
        ?User $viewer,
        string $referenceKstTraeger,
        Collection $accountTitles,
        array &$projectAccess
    ): array {
        $isAssigned = $booking instanceof SageAssignedData;
        $mainPosition = $isAssigned ? $booking->columnCell?->subPositionRow?->subPosition?->mainPosition : null;
        $project = $isAssigned ? $mainPosition?->table?->project : $booking->project;

        $projectName = null;
        if ($project instanceof Project) {
            $projectAccess[$project->id] ??= $project->id === $contextProject->id
                || EnsureUserCanAccessProjectBudget::canAccessProjectBudget($viewer, $project);
            // Namen fremder Projekte nur mit Budgetzugriff auf das jeweilige Projekt
            $projectName = $projectAccess[$project->id] ? $project->name : null;
        }

        $kstTraeger = trim((string) $booking->kst_traeger);

        return [
            'key' => ($isAssigned ? 'assigned-' : 'unassigned-') . $booking->getKey(),
            'id' => $booking->getKey(),
            'kto' => $booking->kto,
            'kto_title' => $accountTitles->get(SageBookingAccountResolver::normalizeAccountNumber($booking->kto)),
            'kst_stelle' => $booking->kst_stelle,
            'kst_traeger' => $kstTraeger,
            'foreign_kst_traeger' => $kstTraeger !== $referenceKstTraeger,
            'kreditor' => $booking->kreditor,
            'buchungstext' => $booking->buchungstext,
            'belegdatum' => $booking->belegdatum,
            'buchungsbetrag' => (float) $booking->buchungsbetrag,
            'signed_amount' => $booking->signed_amount,
            'booking_type' => $booking->booking_type,
            'status' => match (true) {
                $isAssigned => self::STATUS_ASSIGNED,
                $booking->trashed() => self::STATUS_TRASHED,
                default => self::STATUS_UNASSIGNED,
            },
            'project_id' => $project?->id,
            'project_name' => $projectName,
            'in_context_project' => $project?->id === $contextProject->id,
            'main_position' => $mainPosition?->name,
            'sub_position' => $isAssigned ? $booking->columnCell?->subPositionRow?->subPosition?->name : null,
        ];
    }

    /**
     * Kontonamen aus der Kontenpflege, Schlüssel ohne führende Nullen.
     *
     * @param Collection<int, SageAssignedData|SageNotAssignedData> $bookings
     * @return Collection<string, string>
     */
    public function accountTitles(Collection $bookings): Collection
    {
        $wanted = $bookings
            ->map(static fn ($booking): string => SageBookingAccountResolver::normalizeAccountNumber($booking->kto))
            ->filter()
            ->unique();

        if ($wanted->isEmpty()) {
            return collect();
        }

        return BudgetManagementAccount::query()
            ->get(['account_number', 'title'])
            ->mapWithKeys(static fn (BudgetManagementAccount $account): array => [
                SageBookingAccountResolver::normalizeAccountNumber($account->account_number) => $account->title,
            ])
            ->only($wanted->all());
    }
}
