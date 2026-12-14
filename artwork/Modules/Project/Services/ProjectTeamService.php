<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Modules\Change\Services\ChangeService;
use Artwork\Modules\Department\Models\Department;
use Artwork\Modules\Notification\Enums\NotificationEnum;
use Artwork\Modules\Notification\Services\NotificationService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Events\ProjectTeamUpdated;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectUserPivot;
use Artwork\Modules\User\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Artwork\Modules\Shift\Support\SafeBroadcast;

/**
 * Der eine Schreibpfad für die Projekt-Teamzusammensetzung — Web (Roster-Sync)
 * und App (Einzeländerungen) laufen beide hierüber und erhalten damit
 * dieselben Verlaufseinträge, Benachrichtigungen und Broadcasts.
 */
class ProjectTeamService
{
    /**
     * Pivot für implizite Teamaufnahmen (Aufgaben, Checklisten, Schichten): nur Lesemitglied.
     * Die Spalte project_user.can_write steht standardmäßig auf true – ein attach() ohne Pivot
     * würde über eine Aufgabe sonst Schreibrecht im fremden Projekt verschaffen.
     */
    public const array IMPLICIT_MEMBER_PIVOT = [
        'can_write' => false,
        'access_budget' => false,
        'is_manager' => false,
        'delete_permission' => false,
    ];

    public function __construct(
        private readonly ChangeService $changeService,
        private readonly NotificationService $notificationService,
    ) {
    }

    /**
     * Nimmt die Personen einer Aufgabe/Checkliste als Lesemitglieder ins Projekt auf – nur wenn die
     * handelnde Person im Projekt schreiben darf. Sonst holt ein Lesemitglied (oder wer global
     * "To-dos verwalten" hat) beliebige Personen in fremde Projekte.
     *
     * @param iterable<int|string> $userIds
     * @return list<int> neu aufgenommene Personen
     */
    public static function addImplicitMembers(Project $project, iterable $userIds): array
    {
        if (Gate::denies('update', $project)) {
            return [];
        }

        $addedUserIds = [];
        foreach ($userIds as $userId) {
            $userId = (int) $userId;
            if (!in_array($userId, $addedUserIds, true) && !$project->users->contains($userId)) {
                $project->users()->attach($userId, self::IMPLICIT_MEMBER_PIVOT);
                $addedUserIds[] = $userId;
            }
        }

        return $addedUserIds;
    }

    /**
     * Darf eine Schicht- oder Projektzuordnung im Dienstplan die Person implizit als Lesemitglied ins
     * Projekt holen? Für eingeplante Kolleg:innen ja: das ist die Planungsfunktion, deren Recht die
     * Aufrufer prüfen (Gewerk, Planungsrecht). Teilt sich die planende Person aber selbst ein, nur
     * wenn sie das Projekt ohnehin sehen darf (wie die App-API mit authorize('view')); sonst
     * verschafft sie sich über die eigene Zuweisung Lesezugriff auf ein fremdes Projekt.
     * Ohne angemeldete Person (Konsole, Jobs) bleibt das bisherige Verhalten.
     */
    public static function actorMayAddImplicitMember(Project $project, int $userId): bool
    {
        $actor = auth()->user();
        if ($actor === null || (int) $actor->getAuthIdentifier() !== $userId) {
            return true;
        }

        return Gate::forUser($actor)->allows('view', $project);
    }

    /**
     * Projektleitung hat laut ProjectPolicy::update immer Schreibrecht — der Pivot spiegelt das,
     * damit Listen/Exports (writeUsers) nicht vom Frontend-Häkchen abhängen.
     *
     * @template TPivot of array<string, mixed>
     * @param TPivot $pivot
     * @return TPivot
     */
    public static function withManagerWriteRight(array $pivot): array
    {
        if (!empty($pivot['is_manager'])) {
            $pivot['can_write'] = true;
        }

        return $pivot;
    }

    /**
     * Budget- und Löschrecht im Projekt vergeben nur Projektleitung, Ersteller:in und Personen mit
     * den passenden globalen Rechten (Admins über Gate::before). Projektleitung bekommt nur, wer
     * „Projekte verwalten“ hat – wie im Team-Dropdown. Ernennen und Absetzen der Projektleitung
     * darf nur, wer mayChangeManagers() erfüllt. Unzulässige Änderungen behalten den gespeicherten
     * Wert; neue Mitglieder starten ohne diese Rechte.
     *
     * @param array<string, mixed> $pivot
     * @return array<string, mixed>
     */
    public function restrictPrivilegedRights(
        Project $project,
        User $actor,
        int $memberId,
        array $pivot,
        ?ProjectUserPivot $current
    ): array {
        $isLeadOrCreator = $this->isLeadOrCreator($project, $actor);
        $mayGrant = [
            'access_budget' => $this->mayGrantBudgetAccess($project, $actor),
            'delete_permission' => $isLeadOrCreator
                || $actor->canAny([PermissionEnum::PROJECT_DELETE->value, PermissionEnum::PROJECT_MANAGEMENT->value]),
        ];

        foreach ($mayGrant as $right => $allowed) {
            if (!$allowed && array_key_exists($right, $pivot)) {
                $pivot[$right] = (bool) ($current?->getAttribute($right) ?? false);
            }
        }

        if (array_key_exists('is_manager', $pivot) && !$this->mayChangeManagers($project, $actor)) {
            $pivot['is_manager'] = (bool) ($current?->getAttribute('is_manager') ?? false);
        }

        $becomesManager = !empty($pivot['is_manager']) && !$current?->getAttribute('is_manager');
        if ($becomesManager && !$this->mayBecomeManager($memberId)) {
            $pivot['is_manager'] = false;
        }

        return $pivot;
    }

    /**
     * Wer ein Projekt nur über „Schreibrechte für alle Projekte“ bearbeitet (weder Leitung noch
     * Ersteller:in, kein eigenes Schreibrecht im Team, kein „Projekte verwalten“), ändert an
     * bestehenden Teammitgliedern nur die eigenen Projektrollen. Schreibrecht und Rollen anderer
     * behalten den gespeicherten Wert; neu hinzugefügte Mitglieder bleiben unberührt.
     *
     * @param array<string, mixed> $pivot
     * @return array<string, mixed>
     */
    public function restrictToOwnRoles(
        Project $project,
        User $actor,
        int $memberId,
        array $pivot,
        ?ProjectUserPivot $current,
        ?ProjectUserPivot $actorPivot
    ): array {
        if ($current === null || !$this->actsOnGlobalWriteRightOnly($project, $actor, $actorPivot)) {
            return $pivot;
        }

        if (array_key_exists('can_write', $pivot)) {
            $pivot['can_write'] = (bool) $current->getAttribute('can_write');
        }

        if ($memberId !== $actor->id) {
            $pivot['roles'] = $current->getAttribute('roles') ?? [];
        }

        return $pivot;
    }

    private function actsOnGlobalWriteRightOnly(Project $project, User $actor, ?ProjectUserPivot $actorPivot): bool
    {
        if ($actorPivot?->getAttribute('can_write') || $actorPivot?->getAttribute('is_manager')) {
            return false;
        }

        return $project->user_id !== $actor->id
            && !$actor->can(PermissionEnum::PROJECT_MANAGEMENT->value)
            && $actor->can(PermissionEnum::WRITE_PROJECTS->value);
    }

    public function mayGrantBudgetAccess(Project $project, User $actor): bool
    {
        return $this->isLeadOrCreator($project, $actor)
            || $actor->canAny([
                PermissionEnum::GLOBAL_PROJECT_BUDGET_ADMIN->value,
                PermissionEnum::PROJECT_MANAGEMENT->value,
            ]);
    }

    public function isLeadOrCreator(Project $project, User $actor): bool
    {
        return $project->user_id === $actor->id
            || $project->users()->whereKey($actor->id)->wherePivot('is_manager', true)->exists();
    }

    public function mayBecomeManager(int $userId): bool
    {
        return (bool) User::query()->find($userId)?->can(PermissionEnum::PROJECT_MANAGEMENT->value);
    }

    /**
     * Die Projektleitung ändern nur Projektleitung, Ersteller:in und Personen mit „Projekte
     * verwalten“ (Admins über Gate::before) – Schreibrecht im Projekt reicht nicht.
     */
    public function mayChangeManagers(Project $project, User $actor): bool
    {
        return $this->isLeadOrCreator($project, $actor)
            || $actor->can(PermissionEnum::PROJECT_MANAGEMENT->value);
    }

    /**
     * Roster-Sync (sync()-Format: Liste von IDs oder ID => Pivot): Wer die Projektleitung nicht ändern
     * darf, entfernt bisherige Leitungen auch nicht durch Weglassen. Fehlende Leitungen bleiben im Team.
     *
     * @param SupportCollection<int, ProjectUserPivot> $currentPivots
     * @param SupportCollection<int|string, mixed> $assignedUsers
     * @return SupportCollection<int|string, mixed>
     */
    public function keepManagersInRoster(
        Project $project,
        User $actor,
        SupportCollection $currentPivots,
        SupportCollection $assignedUsers
    ): SupportCollection {
        if ($this->mayChangeManagers($project, $actor)) {
            return $assignedUsers;
        }

        $assignedIds = $assignedUsers
            ->map(static fn ($pivotData, $key): int => is_array($pivotData) ? (int) $key : (int) $pivotData)
            ->values();

        foreach ($currentPivots as $memberId => $pivot) {
            if ($pivot?->getAttribute('is_manager') && !$assignedIds->contains((int) $memberId)) {
                $assignedUsers->put((int) $memberId, self::withManagerWriteRight(['is_manager' => true]));
            }
        }

        return $assignedUsers;
    }

    /**
     * Gewünschte Projektleitung auf zulässige Personen beschränken: bisherige Leitungen bleiben,
     * neu ernannt wird nur, wer „Projekte verwalten“ hat (wie in restrictPrivilegedRights).
     *
     * @param iterable<int|string> $userIds
     * @return array<int, int>
     */
    public function allowedManagerIds(Project $project, iterable $userIds): array
    {
        $currentManagerIds = $project->managerUsers()->pluck('users.id')->map(fn ($id): int => (int) $id);

        return collect($userIds)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->filter(fn (int $id): bool => $currentManagerIds->contains($id) || $this->mayBecomeManager($id))
            ->values()
            ->all();
    }

    /**
     * Runs a roster mutation with the full set of side effects the web team
     * editor performs: history entries for department changes, notifications
     * for gained/lost roles and the live team-updated broadcast.
     */
    public function applyRosterChange(Project $project, Closure $mutation): void
    {
        $managersBefore = $project->managerUsers()->get();
        $budgetAccessBefore = $project->access_budget()->get();
        $usersBefore = $project->users()->get();
        $departmentsBefore = $project->departments()->get();

        $mutation($project);

        $this->checkDepartmentChanges($project->id, $departmentsBefore, $project->departments()->get());
        $this->createNotificationProjectMemberChanges(
            $project,
            $managersBefore,
            $usersBefore,
            $project->users()->get(),
            $project->managerUsers()->get(),
            $budgetAccessBefore,
            $project->access_budget()->get(),
        );

        SafeBroadcast::send(new ProjectTeamUpdated($project->id));
    }

    /**
     * @param Collection<int, Department> $oldDepartments
     * @param Collection<int, Department> $newDepartments
     */
    private function checkDepartmentChanges(
        int $projectId,
        Collection $oldDepartments,
        Collection $newDepartments,
    ): void {
        $oldDepartmentIds = [];
        $newDepartmentIds = [];
        $oldDepartmentNames = [];
        foreach ($oldDepartments as $oldDepartment) {
            $oldDepartmentIds[] = $oldDepartment->id;
            $oldDepartmentNames[$oldDepartment->id] = $oldDepartment->name;
        }

        foreach ($newDepartments as $newDepartment) {
            $newDepartmentIds[] = $newDepartment->id;
            if (!in_array($newDepartment->id, $oldDepartmentIds)) {
                $this->changeService->saveFromBuilder(
                    $this->changeService
                        ->createBuilder()
                        ->setModelClass(Project::class)
                        ->setModelId($projectId)
                        ->setTranslationKey('Department added to project team')
                        ->setTranslationKeyPlaceholderValues([$newDepartment->name])
                );
            }
        }

        foreach ($oldDepartmentIds as $oldDepartmentId) {
            if (!in_array($oldDepartmentId, $newDepartmentIds)) {
                $this->changeService->saveFromBuilder(
                    $this->changeService
                        ->createBuilder()
                        ->setModelClass(Project::class)
                        ->setModelId($projectId)
                        ->setTranslationKey('Department removed from project team')
                        ->setTranslationKeyPlaceholderValues([$oldDepartmentNames[$oldDepartmentId]])
                );
            }
        }
    }

    //@todo: fix phpcs error - refactor function because complexity exceeds allowed maximum
    //phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded
    private function createNotificationProjectMemberChanges(
        Project $project,
        $projectManagerBefore,
        $projectUsers,
        $projectUsersAfter,
        $projectManagerAfter,
        $projectBudgetAccessBefore,
        $projectBudgetAccessAfter
    ): void {
        $userIdsBefore = [];
        $managerIdsBefore = [];
        $budgetIdsBefore = [];
        $userIdsAfter = [];
        $managerIdsAfter = [];
        $budgetIdsAfter = [];

        foreach ($projectUsers as $projectUser) {
            $userIdsBefore[$projectUser->id] = $projectUser->id;
        }

        foreach ($projectManagerBefore as $managerBefore) {
            $managerIdsBefore[$managerBefore->id] = $managerBefore->id;
            if (in_array($managerBefore->id, $userIdsBefore)) {
                unset($userIdsBefore[$managerBefore->id]);
            }
        }
        foreach ($projectBudgetAccessBefore as $budgetBefore) {
            $budgetIdsBefore[$budgetBefore->id] = $budgetBefore->id;
            if (in_array($budgetBefore->id, $userIdsBefore)) {
                unset($userIdsBefore[$budgetBefore->id]);
            }
        }
        foreach ($projectUsersAfter as $projectUserAfter) {
            $userIdsAfter[$projectUserAfter->id] = $projectUserAfter->id;
        }

        foreach ($projectManagerAfter as $managerAfter) {
            $managerIdsAfter[$managerAfter->id] = $managerAfter->id;
            // if added a new project manager, send notification to this user
            if (!in_array($managerAfter->id, $managerIdsBefore)) {
                $notificationTitle = __('notification.project.leader.add', [
                    'project' => $project->name
                ], $managerAfter->language);
                $broadcastMessage = [
                    'id' => Str::uuid()->toString(),
                    'type' => 'success',
                    'message' => $notificationTitle
                ];
                $this->notificationService->setTitle($notificationTitle);
                $this->notificationService->setIcon('green');
                $this->notificationService->setPriority(3);
                $this->notificationService->setNotificationConstEnum(NotificationEnum::NOTIFICATION_PROJECT);
                $this->notificationService->setBroadcastMessage($broadcastMessage);
                $this->notificationService->setProjectId($project->id);
                $this->notificationService->setNotificationTo($managerAfter);
                $this->notificationService->createNotification();
            }
            if (in_array($managerAfter->id, $userIdsAfter)) {
                unset($userIdsAfter[$managerAfter->id]);
            }
        }

        foreach ($projectBudgetAccessAfter as $budgetAfter) {
            $budgetIdsAfter[$budgetAfter->id] = $budgetAfter->id;
            // if added a new project manager, send notification to this user
            if (!in_array($budgetAfter->id, $budgetIdsBefore)) {
                $notificationTitle = __('notification.project.budget.add', [
                    'project' => $project->name
                ], $budgetAfter->language);
                $broadcastMessage = [
                    'id' => Str::uuid()->toString(),
                    'type' => 'success',
                    'message' => $notificationTitle
                ];
                $this->notificationService->setTitle($notificationTitle);
                $this->notificationService->setIcon('green');
                $this->notificationService->setPriority(3);
                $this->notificationService->setNotificationConstEnum(NotificationEnum::NOTIFICATION_BUDGET_MONEY_SOURCE_AUTH_CHANGED);
                $this->notificationService->setBroadcastMessage($broadcastMessage);
                $this->notificationService->setProjectId($project->id);
                $this->notificationService->setNotificationTo($budgetAfter);
                $this->notificationService->createNotification();
            }
            if (in_array($budgetAfter->id, $userIdsAfter)) {
                unset($userIdsAfter[$budgetAfter->id]);
            }
        }

        foreach ($managerIdsBefore as $managerBefore) {
            if (!in_array($managerBefore, $managerIdsAfter)) {
                $user = User::find($managerBefore);
                if ($user === null) {
                    continue;
                }
                $notificationTitle = __('notification.project.leader.remove', [
                    'project' => $project->name
                ], $user->language);
                $broadcastMessage = [
                    'id' => Str::uuid()->toString(),
                    'type' => 'error',
                    'message' => $notificationTitle
                ];
                $this->notificationService->setTitle($notificationTitle);
                $this->notificationService->setIcon('red');
                $this->notificationService->setPriority(2);
                $this->notificationService->setNotificationConstEnum(NotificationEnum::NOTIFICATION_PROJECT);
                $this->notificationService->setBroadcastMessage($broadcastMessage);
                $this->notificationService->setProjectId($project->id);
                $this->notificationService->setNotificationTo($user);
                $this->notificationService->createNotification();
            }
        }
        foreach ($budgetIdsBefore as $budgetBefore) {
            if (!in_array($budgetBefore, $budgetIdsAfter)) {
                $user = User::find($budgetBefore);
                if ($user === null) {
                    continue;
                }
                $notificationTitle = __('notification.project.budget.remove', [
                    'project' => $project->name
                ], $user->language);
                $broadcastMessage = [
                    'id' => Str::uuid()->toString(),
                    'type' => 'error',
                    'message' => $notificationTitle
                ];
                $this->notificationService->setTitle($notificationTitle);
                $this->notificationService->setIcon('red');
                $this->notificationService->setPriority(2);
                $this->notificationService->setNotificationConstEnum(NotificationEnum::NOTIFICATION_BUDGET_MONEY_SOURCE_AUTH_CHANGED);
                $this->notificationService->setBroadcastMessage($broadcastMessage);
                $this->notificationService->setProjectId($project->id);
                $this->notificationService->setNotificationTo($user);
                $this->notificationService->createNotification();
            }
        }
        foreach ($userIdsAfter as $userIdAfter) {
            if (!in_array($userIdAfter, $userIdsBefore)) {
                $user = User::find($userIdAfter);
                if ($user === null) {
                    continue;
                }
                $notificationTitle = __('notification.project.member.add', [
                    'project' => $project->name
                ], $user->language);
                $broadcastMessage = [
                    'id' => Str::uuid()->toString(),
                    'type' => 'success',
                    'message' => $notificationTitle
                ];
                $this->notificationService->setTitle($notificationTitle);
                $this->notificationService->setIcon('green');
                $this->notificationService->setPriority(3);
                $this->notificationService->setNotificationConstEnum(NotificationEnum::NOTIFICATION_PROJECT);
                $this->notificationService->setBroadcastMessage($broadcastMessage);
                $this->notificationService->setProjectId($project->id);
                $this->notificationService->setNotificationTo($user);
                $this->notificationService->createNotification();

                $this->changeService->saveFromBuilder(
                    $this->changeService
                        ->createBuilder()
                        ->setModelClass(Project::class)
                        ->setModelId($project->id)
                        ->setTranslationKey('User added to project team')
                        ->setTranslationKeyPlaceholderValues([$user->first_name . ' ' . $user->last_name])
                );
            }
        }
        foreach ($userIdsBefore as $userIdBefore) {
            if (!in_array($userIdBefore, $userIdsAfter)) {
                $user = User::find($userIdBefore);
                if ($user === null) {
                    continue;
                }
                $notificationTitle = __('notification.project.member.remove', [
                    'project' => $project->name
                ], $user->language);
                $broadcastMessage = [
                    'id' => Str::uuid()->toString(),
                    'type' => 'success',
                    'message' => $notificationTitle
                ];
                $this->notificationService->setTitle($notificationTitle);
                $this->notificationService->setIcon('red');
                $this->notificationService->setPriority(2);
                $this->notificationService->setNotificationConstEnum(NotificationEnum::NOTIFICATION_PROJECT);
                $this->notificationService->setBroadcastMessage($broadcastMessage);
                $this->notificationService->setProjectId($project->id);
                $this->notificationService->setNotificationTo($user);
                $this->notificationService->createNotification();

                $this->changeService->saveFromBuilder(
                    $this->changeService
                        ->createBuilder()
                        ->setType('public_changes')
                        ->setModelClass(Project::class)
                        ->setModelId($project->id)
                        ->setTranslationKey('User removed from project team')
                        ->setTranslationKeyPlaceholderValues([$user->first_name . ' ' . $user->last_name])
                );
            }
        }
    }
}
