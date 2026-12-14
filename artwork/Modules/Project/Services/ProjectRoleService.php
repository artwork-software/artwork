<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Modules\Project\Models\ProjectRole;
use Artwork\Modules\Project\Repositories\ProjectRoleRepository;
use Illuminate\Support\Facades\DB;

class ProjectRoleService
{
    /**
     * Tabellen, deren JSON-Spalte `roles` Projektrollen-IDs einer Teamzuordnung hält.
     */
    private const TEAM_PIVOT_TABLES = ['project_user', 'crm_contact_project_team'];

    public function __construct(
        private ProjectRoleRepository $projectRoleRepository
    ) {
    }

    /**
     * Neue Rollen stehen am Ende der Liste.
     *
     * @param array{name: string} $data
     */
    public function createByRequest(array $data): void
    {
        $newRole = new ProjectRole();
        $newRole->name = $data['name'];
        $newRole->position = ((int) DB::table('project_roles')->max('position')) + 1;
        $this->projectRoleRepository->save($newRole);
    }

    /**
     * @param array{name: string} $data
     */
    public function updateByRequest(ProjectRole $role, array $data): void
    {
        $role->name = $data['name'];
        $this->projectRoleRepository->save($role);
    }

    /**
     * Speichert die Reihenfolge: Die Stelle einer Rolle ist ihr Platz in der Liste, beginnend bei 1.
     *
     * @param array<int, int> $orderedIds
     */
    public function reorder(array $orderedIds): void
    {
        DB::transaction(static function () use ($orderedIds): void {
            foreach (array_values($orderedIds) as $index => $id) {
                ProjectRole::query()->whereKey($id)->update(['position' => $index + 1]);
            }
        });
    }

    /**
     * Zahl der Teamzuordnungen (Personen und CRM-Kontakte in nicht gelöschten Projekten) je Rolle.
     * Zwei Abfragen für alle Rollen; Zeilen ohne Rollen werden schon in der Datenbank übersprungen.
     *
     * @return array<int, int> Rollen-ID => Zahl der Zuordnungen
     */
    public function usageCounts(): array
    {
        $counts = [];

        foreach (self::TEAM_PIVOT_TABLES as $pivotTable) {
            $rolesOfAssignments = DB::table($pivotTable)
                ->join('projects', 'projects.id', '=', $pivotTable . '.project_id')
                ->whereNull('projects.deleted_at')
                ->whereJsonLength($pivotTable . '.roles', '>', 0)
                ->pluck($pivotTable . '.roles');

            foreach ($rolesOfAssignments as $roles) {
                $roleIds = array_unique(array_map('intval', (array) json_decode((string) $roles, true)));
                foreach ($roleIds as $roleId) {
                    $counts[$roleId] = ($counts[$roleId] ?? 0) + 1;
                }
            }
        }

        return $counts;
    }

    public function delete(ProjectRole $role): void
    {
        DB::transaction(function () use ($role): void {
            foreach (self::TEAM_PIVOT_TABLES as $pivotTable) {
                DB::table($pivotTable)
                    ->whereJsonContains('roles', $role->id)
                    ->lockForUpdate()
                    ->get(['id', 'roles'])
                    ->each(function ($row) use ($role, $pivotTable): void {
                        $remainingRoleIds = array_values(
                            array_diff(json_decode($row->roles, true) ?? [], [$role->id])
                        );

                        DB::table($pivotTable)
                            ->where('id', $row->id)
                            ->update(['roles' => json_encode($remainingRoleIds)]);
                    });
            }

            $this->projectRoleRepository->delete($role);
        });
    }
}
