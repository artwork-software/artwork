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
            $this->sourcesByUser[$userId] = $this->load($userId);
        }

        return $this->sourcesByUser[$userId];
    }

    public function flush(): void
    {
        $this->sourcesByUser = [];
    }

    /**
     * @return array<string, list<array{id: int, name: string}>>
     */
    private function load(int $userId): array
    {
        $rows = DB::table('department_user')
            ->join('department_permission', 'department_permission.department_id', '=', 'department_user.department_id')
            ->join('permissions', 'permissions.id', '=', 'department_permission.permission_id')
            ->join('departments', 'departments.id', '=', 'department_user.department_id')
            ->where('department_user.user_id', $userId)
            ->orderBy('departments.name')
            ->get(['permissions.name as permission', 'departments.id as department_id', 'departments.name']);

        $sources = [];
        foreach ($rows as $row) {
            $sources[$row->permission][] = ['id' => (int) $row->department_id, 'name' => (string) $row->name];
        }

        return $sources;
    }
}
