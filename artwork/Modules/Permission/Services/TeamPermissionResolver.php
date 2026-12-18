<?php

namespace Artwork\Modules\Permission\Services;

use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Berechtigungs-Gruppen: welche Rechte eine Person über ihre Teams erbt und aus welchen Teams sie stammen.
 *
 * Wird bei jeder Rechteprüfung gefragt (User::hasPermissionTo) und merkt sich das Ergebnis deshalb je Person
 * für die Dauer einer Anfrage (scoped Binding im AuthServiceProvider, zusätzlich nach jeder Antwort geleert).
 * Nichts wird dauerhaft gespeichert: wer ein Team verlässt, verliert die geerbten Rechte mit der nächsten
 * Anfrage. Stellen, die Mitgliedschaft oder Team-Rechte ändern, rufen flush() über
 * User::forgetCachedShareDataForIds().
 */
final class TeamPermissionResolver
{
    /** @var array<int, array<string, list<array{id: int, name: string}>>> */
    private array $sourcesByUser = [];

    private ?bool $anyTeamCarriesPermissions = null;

    /**
     * @return list<string> Namen der über Teams geerbten Rechte
     */
    public function permissionNamesFor(User|int $user): array
    {
        return array_keys($this->sourcesFor($user));
    }

    /**
     * @return array<string, list<array{id: int, name: string}>> Rechtename => Teams, die es vergeben
     */
    public function sourcesFor(User|int $user): array
    {
        $userId = $user instanceof User ? (int) $user->getKey() : $user;
        if ($userId <= 0) {
            return [];
        }

        if (!array_key_exists($userId, $this->sourcesByUser)) {
            $this->preloadFor([$userId]);
        }

        return $this->sourcesByUser[$userId];
    }

    /**
     * Lädt die geerbten Rechte vieler Personen in einer Abfrage. Listen, die je Person ein Recht prüfen
     * (Dienstplan, Personensuche), rufen das vorab auf, sonst kostet jede Person eine eigene Abfrage.
     *
     * @param iterable<int|string> $userIds
     */
    public function preloadFor(iterable $userIds): void
    {
        $missing = [];
        foreach ($userIds as $userId) {
            $userId = (int) $userId;
            if ($userId > 0 && !array_key_exists($userId, $this->sourcesByUser)) {
                $missing[$userId] = true;
            }
        }
        if ($missing === []) {
            return;
        }

        foreach (array_keys($missing) as $userId) {
            $this->sourcesByUser[$userId] = [];
        }
        if (!$this->anyTeamCarriesPermissions()) {
            return;
        }

        foreach (array_chunk(array_keys($missing), 1000) as $chunk) {
            foreach ($this->load($chunk) as $userId => $sources) {
                $this->sourcesByUser[$userId] = $sources;
            }
        }
    }

    public function flush(): void
    {
        $this->sourcesByUser = [];
        $this->anyTeamCarriesPermissions = null;
    }

    /**
     * Die meisten Häuser vergeben keine Rechte über Teams: dann kostet die Prüfung je Anfrage eine Abfrage,
     * egal für wie viele Personen gefragt wird.
     */
    private function anyTeamCarriesPermissions(): bool
    {
        return $this->anyTeamCarriesPermissions ??= DB::table('department_permission')->exists();
    }

    /**
     * @param list<int> $userIds
     * @return array<int, array<string, list<array{id: int, name: string}>>>
     */
    private function load(array $userIds): array
    {
        $rows = DB::table('department_user')
            ->join('department_permission', 'department_permission.department_id', '=', 'department_user.department_id')
            ->join('permissions', 'permissions.id', '=', 'department_permission.permission_id')
            ->join('departments', 'departments.id', '=', 'department_user.department_id')
            ->whereIn('department_user.user_id', $userIds)
            ->orderBy('departments.name')
            ->get([
                'department_user.user_id',
                'permissions.name as permission',
                'departments.id as department_id',
                'departments.name',
            ]);

        $sources = [];
        foreach ($rows as $row) {
            $sources[(int) $row->user_id][$row->permission][] = [
                'id' => (int) $row->department_id,
                'name' => (string) $row->name,
            ];
        }

        return $sources;
    }
}
