<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Modules\Budget\Http\Middleware\EnsureUserCanAccessProjectBudget;
use Artwork\Modules\ExternalAccess\Models\ExternalAccess;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Projektverlauf: "zuletzt geändert" im Projektkopf und die Einträge des Verlaufsfensters.
 *
 * Einträge tragen ihren Typ unter properties[0] (Liste) oder properties."0" (Objekt mit Herkunft "via").
 * Budget-Einträge (alte und neue Zellwerte) sehen nur Personen mit Budgetzugriff.
 */
class ProjectHistoryService
{
    public const TAB_PROJECT = 'project';

    public const TAB_BUDGET = 'budget';

    public const PAGE_SIZE = 150;

    /**
     * Einträge derselben Person, die höchstens so viele Minuten auseinanderliegen, bilden eine Gruppe.
     */
    private const GROUP_GAP_MINUTES = 10;

    private const TYPE_PATHS = ['properties->[0]->type', 'properties->0->type'];

    private const TAB_TYPES = [
        self::TAB_PROJECT => ['project', 'public_changes'],
        self::TAB_BUDGET => ['budget'],
    ];

    public function canSeeBudget(User $viewer, Project $project): bool
    {
        return EnsureUserCanAccessProjectBudget::canAccessProjectBudget($viewer, $project);
    }

    /**
     * Jüngster Verlaufseintrag, den die Person sehen darf.
     * Exporte (Projektinhalte-Export) stehen im Verlauf, sind aber keine Änderung am Projekt.
     */
    public function latestActivity(Project $project, User $viewer): ?Activity
    {
        return $project->activities()
            ->where(fn ($query) => $query->whereNull('event')->orWhere('event', '!=', 'exported'))
            ->when(!$this->canSeeBudget($viewer, $project), function ($query): void {
                foreach (self::TYPE_PATHS as $typePath) {
                    $query->where(
                        fn ($typeQuery) => $typeQuery->whereNull($typePath)->orWhere($typePath, '!=', 'budget')
                    );
                }
            })
            ->latest()
            ->latest('id')
            ->first();
    }

    /**
     * "Zuletzt geändert" für den Projektkopf.
     *
     * @return array{changes: mixed, created_at: string, changer: User|array<string, mixed>|null}|null
     */
    public function latestChange(Project $project, User $viewer): ?array
    {
        $activity = $this->latestActivity($project, $viewer);
        if ($activity === null) {
            return null;
        }

        $properties = $activity->properties;

        return [
            'changes' => $properties instanceof Collection ? $properties->all() : ($properties ?? null),
            'created_at' => $this->formatTimestamp($activity->created_at),
            'changer' => $this->changers(collect([$activity]))[$this->changerKey($activity)] ?? null,
        ];
    }

    /**
     * Eine Seite des Verlaufs, neueste zuerst, dichte Folgen derselben Person als Gruppe.
     *
     * @return array{
     *     tab: string,
     *     can_see_budget: bool,
     *     counts: array<string, int>,
     *     groups: list<array<string, mixed>>,
     *     next_before: int|null
     * }
     */
    public function page(Project $project, User $viewer, string $tab, ?int $beforeId = null): array
    {
        $canSeeBudget = $this->canSeeBudget($viewer, $project);
        if (!isset(self::TAB_TYPES[$tab]) || ($tab === self::TAB_BUDGET && !$canSeeBudget)) {
            $tab = self::TAB_PROJECT;
        }

        $activities = $this->tabQuery($project, $tab)
            ->when($beforeId !== null, fn ($query) => $query->where('id', '<', $beforeId))
            ->latest('id')
            ->limit(self::PAGE_SIZE + 1)
            ->get();
        $hasMore = $activities->count() > self::PAGE_SIZE;
        $activities = $activities->take(self::PAGE_SIZE)->values();

        $counts = [self::TAB_PROJECT => $this->tabQuery($project, self::TAB_PROJECT)->count()];
        if ($canSeeBudget) {
            $counts[self::TAB_BUDGET] = $this->tabQuery($project, self::TAB_BUDGET)->count();
        }

        return [
            'tab' => $tab,
            'can_see_budget' => $canSeeBudget,
            'counts' => $counts,
            'groups' => $this->group($activities),
            'next_before' => $hasMore ? $activities->last()?->id : null,
        ];
    }

    public function formatTimestamp(CarbonInterface $timestamp): string
    {
        return $timestamp->diffInHours() < 24
            ? $timestamp->diffForHumans()
            : $timestamp->format('d.m.Y, H:i');
    }

    /**
     * @return MorphMany<Activity, Project>
     */
    private function tabQuery(Project $project, string $tab): MorphMany
    {
        return $project->activities()->where(function ($query) use ($tab): void {
            foreach (self::TYPE_PATHS as $typePath) {
                $query->orWhereIn($typePath, self::TAB_TYPES[$tab]);
            }
        });
    }

    /**
     * @param Collection<int, Activity> $activities neueste zuerst
     * @return list<array<string, mixed>>
     */
    private function group(Collection $activities): array
    {
        $changers = $this->changers($activities);
        $groups = [];

        foreach ($activities as $activity) {
            $changerKey = $this->changerKey($activity);
            $entry = $this->entry($activity);
            $last = array_key_last($groups);

            if (
                $last !== null
                && $groups[$last]['changer_key'] === $changerKey
                && $groups[$last]['oldest']->isSameDay($activity->created_at)
                && $groups[$last]['oldest']->diffInMinutes($activity->created_at, true) <= self::GROUP_GAP_MINUTES
            ) {
                $groups[$last]['entries'][] = $entry;
                $groups[$last]['oldest'] = $activity->created_at;
                continue;
            }

            $groups[] = [
                'id' => $activity->id,
                'changer_key' => $changerKey,
                'changer' => $changers[$changerKey] ?? null,
                'at' => $activity->created_at->toIso8601String(),
                'oldest' => $activity->created_at,
                'entries' => [$entry],
            ];
        }

        return array_map(static function (array $group): array {
            unset($group['changer_key'], $group['oldest']);

            return $group;
        }, $groups);
    }

    /**
     * @return array{id: int, key: string, values: list<mixed>, at: string}
     */
    private function entry(Activity $activity): array
    {
        $change = $activity->properties[0] ?? [];

        return [
            'id' => $activity->id,
            'key' => (string) ($change['translationKey'] ?? ''),
            'values' => array_values((array) ($change['translationKeyPlaceholderValues'] ?? [])),
            'at' => $activity->created_at->toIso8601String(),
        ];
    }

    private function changerKey(Activity $activity): string
    {
        return $activity->causer_type . ':' . $activity->causer_id;
    }

    /**
     * Lädt die Urheber aller Einträge in zwei Abfragen statt je Eintrag einer.
     *
     * @param Collection<int, Activity> $activities
     * @return array<string, User|array<string, mixed>>
     */
    private function changers(Collection $activities): array
    {
        $userMorph = (new User())->getMorphClass();
        $externalMorph = (new ExternalAccess())->getMorphClass();
        $causerIds = fn (string $morph) => $activities->where('causer_type', $morph)
            ->pluck('causer_id')
            ->filter()
            ->unique()
            ->values();

        $changers = [];
        if ($causerIds($userMorph)->isNotEmpty()) {
            User::query()
                ->without(['roles', 'departments', 'calendar_settings', 'calendarAbo', 'shiftCalendarAbo'])
                ->whereIn('id', $causerIds($userMorph))
                ->get()
                ->each(function (User $user) use (&$changers, $userMorph): void {
                    $changers[$userMorph . ':' . $user->id] = $user->setVisible(User::AVATAR_FIELDS);
                });
        }

        if ($causerIds($externalMorph)->isNotEmpty()) {
            ExternalAccess::query()
                ->with('crmContact:id,display_name')
                ->whereIn('id', $causerIds($externalMorph))
                ->get()
                ->each(function (ExternalAccess $external) use (&$changers, $externalMorph): void {
                    $name = $external->displayName();
                    $changers[$externalMorph . ':' . $external->id] = [
                        'id' => 'external-' . $external->id,
                        'type' => 'external',
                        'is_external' => true,
                        'first_name' => $name,
                        'last_name' => '',
                        'email' => $external->email,
                        'position' => __('External access'),
                        'profile_photo_url' => route(
                            'generate-avatar-image',
                            ['letters' => mb_substr($name, 0, 1)]
                        ),
                    ];
                });
        }

        return $changers;
    }
}
