<?php

namespace Artwork\Modules\Change\Services;

use Artwork\Modules\Change\Builders\ChangeBuilder;
use Artwork\Modules\Change\DTO\ChangeDTO;
use Artwork\Modules\Change\Interfaces\Builder;
use Artwork\Modules\Change\Repositories\ChangeRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Spatie\Activitylog\Contracts\Activity;
use Artwork\Modules\AiAssistant\Listeners\AttachActivityOrigin;
use Artwork\Modules\AiAssistant\Services\AiAssistantAccess;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\Auth;

class ChangeService
{
    /**
     * Origin of an entry, attached to every activity by the AI module's AttachActivityOrigin.
     *
     * @var list<string>
     */
    private const ORIGIN_KEYS = ['via', 'via_detail'];

    public function __construct(
        private ChangeRepository $changeRepository
    ) {
    }

    public function createBuilder(): ChangeBuilder
    {
        return ChangeBuilder::newInstance();
    }

    /**
     * @throws InvalidArgumentException
     */
    public function saveFromBuilder(Builder $builder): Activity
    {
        return $this->changeRepository->save($builder->build());
    }

    /**
     * Activity history for arbitrary callers as typed DTOs.
     *
     * @return Collection<int, ChangeDTO>
     */
    public function historyFor(Model $model): Collection
    {
        return $this->activitiesFor($model)
            ->map(fn (Activity $activity): ChangeDTO => ChangeDTO::fromActivity($activity))
            ->values();
    }

    /**
     * Returns the legacy frontend payload expected by all `*_history`
     * Resource entries: an array of `{changes, change_by, created_at}` rows
     * ordered newest first. `changes` mirrors the array shape that the
     * Antonrom-backed `ChangeBuilder` produced, so the Vue side is
     * unchanged.
     *
     * @return array<int, array<string, mixed>>
     */
    public function historyForFrontend(Model $model): array
    {
        $viewer = Auth::user();
        $viewerSeesAi = $viewer instanceof User && app(AiAssistantAccess::class)->visibleTo($viewer);

        return $this->activitiesFor($model)
            ->map(fn (Activity $activity): array => [
                'id' => $activity->id,
                'changes' => $this->frontendChanges($activity),
                'change_by' => $activity->causer,
                'created_at' => $this->formatTimestamp($activity),
                // exakter Zeitpunkt: das Verlaufsfenster gliedert nach Tagen und bündelt dichte Folgen
                'at' => $activity->created_at?->toIso8601String(),
                ...$this->origin($activity, $viewerSeesAi),
            ])
            ->filter(fn (array $row): bool => $row['changes'] !== [])
            ->values()
            ->all();
    }

    /**
     * Herkunft des Eintrags (core-via-activity-log): ui | api | ai_assistant | system. Der Causer ist
     * immer der echte Mensch; `via` sagt, auf welchem Weg er gehandelt hat. Ohne KI-Freischaltung
     * der betrachtenden Person bleibt ein KI-Eintrag ohne Herkunftsangabe (ARTWORK-352).
     *
     * @return array{via: string|null, via_detail: string|null}
     */
    private function origin(Activity $activity, bool $viewerSeesAi): array
    {
        $via = $activity->properties['via'] ?? null;

        if ($via === AttachActivityOrigin::VIA_AI_ASSISTANT && !$viewerSeesAi) {
            return ['via' => null, 'via_detail' => null];
        }

        return ['via' => $via, 'via_detail' => $activity->properties['via_detail'] ?? null];
    }

    /**
     * Budget-Einträge (alte/neue Zellwerte) nur für Personen mit Budgetzugriff; der Verlauf selbst
     * ist für alle mit Projekt-Sichtrecht sichtbar.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public function withoutBudgetEntries(array $rows): array
    {
        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => !(is_array($row['changes'] ?? null)
                && ($row['changes'][0]['type'] ?? null) === 'budget')
        ));
    }

    /**
     * Variant for `RoomCalendarResource`: causer info is inlined into every
     * `changes` entry as `changed_by`, matching the legacy behaviour.
     *
     * @return array<int, array<string, mixed>>
     */
    public function historyForFrontendWithInlineCauser(Model $model): array
    {
        return $this->activitiesFor($model)
            ->map(function (Activity $activity): array {
                $causer = $activity->causer;
                $changerData = $causer ? [
                    'id' => $causer->id,
                    'first_name' => $causer->first_name ?? null,
                    'last_name' => $causer->last_name ?? null,
                    'profile_photo_url' => $causer->profile_photo_url ?? null,
                    'deactivated_at' => User::deactivatedAtFor($causer),
                ] : null;

                $changes = array_map(function ($item) use ($changerData) {
                    if (is_array($item)) {
                        $item['changed_by'] = $changerData;
                    }
                    return $item;
                }, $this->frontendChanges($activity));

                return [
                    'id' => $activity->id,
                    'changes' => $changes,
                    'created_at' => $this->formatTimestamp($activity),
                    'at' => $activity->created_at?->toIso8601String(),
                ];
            })
            ->filter(fn (array $row): bool => $row['changes'] !== [])
            ->values()
            ->all();
    }

    /**
     * The frontend history components only understand the numeric change
     * list produced by `ChangeBuilder` (`changes[0].translationKey`, …).
     * Spatie's automatic dirty-attribute logs store a keyed
     * `{attributes, old}` object instead — those entries are dropped here.
     * The origin keys (`via`, `via_detail`) that are attached to every entry
     * are read separately and removed before the list check.
     *
     * @return array<int, mixed>
     */
    private function frontendChanges(Activity $activity): array
    {
        $properties = array_diff_key($this->propertiesAsArray($activity), array_flip(self::ORIGIN_KEYS));

        return array_is_list($properties) ? $properties : [];
    }

    /**
     * @return Collection<int, Activity>
     */
    private function activitiesFor(Model $model): Collection
    {
        if ($model->relationLoaded('activities')) {
            return $model->activities->sortByDesc('created_at')->values();
        }

        return $model->activities()->latest()->get();
    }

    /**
     * @return array<int|string, mixed>
     */
    private function propertiesAsArray(Activity $activity): array
    {
        $properties = $activity->properties;

        if ($properties instanceof Collection) {
            return $properties->all();
        }

        return is_array($properties) ? $properties : (array) $properties;
    }

    private function formatTimestamp(Activity $activity): string
    {
        $createdAt = $activity->created_at;

        if ($createdAt === null) {
            return '';
        }

        return $createdAt->diffInHours() < 24
            ? $createdAt->diffForHumans()
            : $createdAt->format('d.m.Y, H:i');
    }
}
