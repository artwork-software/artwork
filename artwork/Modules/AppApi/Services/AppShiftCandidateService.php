<?php

namespace Artwork\Modules\AppApi\Services;

use Artwork\Modules\AppApi\Enums\WorkerType;
use Artwork\Modules\AppApi\Support\CraftPayload;
use Artwork\Modules\Craft\Models\Craft;
use Artwork\Modules\Freelancer\Models\Freelancer;
use Artwork\Modules\ServiceProvider\Models\ServiceProvider;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\Shift\Models\ShiftQualification;
use Artwork\Modules\Shift\Models\ShiftWorker;
use Artwork\Modules\Shift\Services\ShiftWorkerAvailability;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Collection as SupportCollection;

/**
 * Candidates for staffing a shift: who may work in its craft, which of their functions count there,
 * whether they are marked unavailable (ShiftWorkerAvailability, as the web's list view shows it) and
 * what else they are booked for that day.
 */
class AppShiftCandidateService
{
    // Maximum picker entries per response — the app narrows via filters instead
    // of receiving (and silently truncating) the whole directory.
    private const LIMIT = 30;

    /**
     * @return array{
     *     crafts: list<array{id: int, name: string, abbreviation: string, color: string}>,
     *     workers: list<array<string, mixed>>,
     *     has_more: bool,
     * }
     */
    public function candidates(Shift $shift, string $search, ?int $qualificationId, bool $freeOnly): array
    {
        $craft = $shift->craft;
        $universalCrafts = Craft::query()->where('universally_applicable', true)->orderBy('name')->get();
        $universalCraftIds = $universalCrafts->map(static fn (Craft $universal): int => $universal->id)->all();
        $origins = $this->origins($craft, $universalCrafts);

        $groups = array_map(
            fn (Collection $people): Collection => $people
                ->filter(static fn (User|Freelancer|ServiceProvider $person): bool => $search === ''
                    || mb_stripos(WorkerType::displayName($person), $search) !== false)
                ->filter(fn (User|Freelancer|ServiceProvider $person): bool => $qualificationId === null
                    || in_array(
                        $qualificationId,
                        $this->qualificationIds($person, $craft?->id, $universalCraftIds),
                        true,
                    ))
                ->values(),
            $this->peopleFor($craft, $universalCrafts),
        );

        [$shiftStart, $shiftEnd] = $shift->workWindow()
            ?? [Carbon::parse($shift->start_date)->startOfDay(), Carbon::parse($shift->start_date)->endOfDay()];
        $dayStart = $shiftStart->copy()->startOfDay();
        $dayEnd = $shiftStart->copy()->endOfDay()->max($shiftEnd);

        $bookings = $this->bookingsOf($groups, $shift, [$shiftStart, $shiftEnd], [$dayStart, $dayEnd]);

        $candidates = collect($groups)
            ->flatMap(fn (Collection $people): Collection => $this->withVacations($people, $dayStart, $dayEnd))
            ->map(function (User|Freelancer|ServiceProvider $person) use (
                $shift,
                $craft,
                $universalCraftIds,
                $bookings,
                $origins,
            ): array {
                $isUnavailable = ShiftWorkerAvailability::isWorkerUnavailable($shift, $person);
                $personBookings = $bookings[$this->key($person)] ?? [];

                return [
                    'id' => $person->id,
                    'type' => WorkerType::of($person)->value,
                    'name' => WorkerType::displayName($person),
                    'craft_abbreviation' => $origins[$this->key($person)] ?? null,
                    'qualification_ids' => $this->qualificationIds($person, $craft?->id, $universalCraftIds),
                    'is_unavailable' => $isUnavailable,
                    'is_free' => !$isUnavailable && !in_array(true, array_column($personBookings, 'overlaps'), true),
                    'bookings' => $personBookings,
                ];
            })
            ->filter(static fn (array $candidate): bool => !$freeOnly || $candidate['is_free'])
            ->values();

        return [
            'crafts' => $craft !== null && !$craft->universally_applicable
                ? (new Collection([$craft]))->concat($universalCrafts)->map(CraftPayload::of(...))->values()->all()
                : [],
            'workers' => $candidates->take(self::LIMIT)->all(),
            'has_more' => $candidates->count() > self::LIMIT,
        ];
    }

    /**
     * The shift craft's workers followed by those of the universally applicable crafts, or everyone when
     * the shift's craft is universally applicable or unset — the web planner's staffing dropdown.
     *
     * @param Collection<int, Craft> $universalCrafts
     * @return array{0: Collection<int, User>, 1: Collection<int, Freelancer>, 2: Collection<int, ServiceProvider>}
     */
    private function peopleFor(?Craft $craft, Collection $universalCrafts): array
    {
        if ($craft !== null && !$craft->universally_applicable) {
            $crafts = (new Collection([$craft]))->concat($universalCrafts);

            return [
                // Deaktivierte Accounts werden nicht mehr eingeplant
                $this->membersOf(
                    $crafts,
                    static fn (Craft $member): Collection => $member->users
                        ->filter(static fn (User $user): bool => $user->deactivated_at === null)
                        ->values()
                ),
                $this->membersOf($crafts, static fn (Craft $member): Collection => $member->freelancers),
                $this->membersOf($crafts, static fn (Craft $member): Collection => $member->serviceProviders),
            ];
        }

        return [
            User::query()->active()->canWorkShifts()->with('shiftQualifications')->orderBy('last_name')->get(),
            Freelancer::query()->canWorkShifts()->with('shiftQualifications')->orderBy('last_name')->get(),
            ServiceProvider::query()->canWorkShifts()->with('shiftQualifications')->orderBy('provider_name')->get(),
        ];
    }

    /**
     * @template TPerson of User|Freelancer|ServiceProvider
     * @param SupportCollection<int, Craft> $crafts
     * @param callable(Craft): Collection<int, TPerson> $members
     * @return Collection<int, TPerson>
     */
    private function membersOf(SupportCollection $crafts, callable $members): Collection
    {
        return new Collection($crafts->flatMap($members)->unique('id')->values()->all());
    }

    /**
     * The universally applicable craft each person comes from, as the web's dropdown names it next to
     * them; the shift craft's own people have none.
     *
     * @param Collection<int, Craft> $universalCrafts
     * @return array<string, string>
     */
    private function origins(?Craft $craft, Collection $universalCrafts): array
    {
        if ($craft === null || $craft->universally_applicable) {
            return [];
        }

        $origins = [];
        foreach ($universalCrafts as $universal) {
            foreach ([$universal->users, $universal->freelancers, $universal->serviceProviders] as $people) {
                foreach ($people as $person) {
                    $origins[$this->key($person)] ??= $universal->abbreviation;
                }
            }
        }
        foreach ([$craft->users, $craft->freelancers, $craft->serviceProviders] as $people) {
            foreach ($people as $person) {
                unset($origins[$this->key($person)]);
            }
        }

        return $origins;
    }

    /**
     * The person's functions that count in the craft: held for no craft in particular, for this craft,
     * or for a universally applicable one — the web planner's rule (ShiftDropElement,
     * AiShiftPlanningService::eligibleQualificationIds).
     *
     * @param array<int, int> $universalCraftIds
     * @return list<int>
     */
    private function qualificationIds(
        User|Freelancer|ServiceProvider $person,
        ?int $craftId,
        array $universalCraftIds,
    ): array {
        return $person->shiftQualifications
            ->filter(static function (ShiftQualification $qualification) use ($craftId, $universalCraftIds): bool {
                $pivot = $qualification->getRelation('pivot');
                $pivotCraftId = $pivot instanceof Pivot ? $pivot->getAttribute('craft_id') : null;

                return $pivotCraftId === null
                    || (int) $pivotCraftId === $craftId
                    || in_array((int) $pivotCraftId, $universalCraftIds, true);
            })
            ->map(static fn (ShiftQualification $qualification): int => $qualification->id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Availability entries of the day for every person in one query per kind, so the availability
     * check does not load them one by one.
     *
     * @template TPerson of User|Freelancer|ServiceProvider
     * @param Collection<int, TPerson> $people
     * @return Collection<int, TPerson>
     */
    private function withVacations(Collection $people, Carbon $dayStart, Carbon $dayEnd): Collection
    {
        return $people->load([
            'vacations' => static fn ($query) => $query
                ->without(['series', 'conflicts'])
                ->whereBetween('date', [$dayStart->toDateString(), $dayEnd->toDateString()]),
        ]);
    }

    /**
     * The people's other shifts whose working window touches the day, by person, earliest first.
     *
     * @param array<int, Collection<int, User|Freelancer|ServiceProvider>> $groups
     * @param array{0: Carbon, 1: Carbon} $shiftWindow
     * @param array{0: Carbon, 1: Carbon} $day
     * @return array<string, list<array<string, mixed>>>
     */
    private function bookingsOf(array $groups, Shift $shift, array $shiftWindow, array $day): array
    {
        [$dayStart, $dayEnd] = $day;
        $people = collect($groups)->flatten(1);
        if ($people->isEmpty()) {
            return [];
        }

        $bookings = ShiftWorker::withoutTrashed()
            ->with(['shift.room:id,name', 'shift.project:id,name'])
            ->where('shift_id', '!=', $shift->id)
            ->whereHas('shift', static function (Builder $query) use ($dayStart, $dayEnd): void {
                // A shift without end_date ends on its start day; one day of margin catches overnight shifts.
                $query->where('shifts.start_date', '<=', $dayEnd->toDateString())
                    ->whereRaw(
                        'COALESCE(shifts.end_date, shifts.start_date) >= ?',
                        [$dayStart->copy()->subDay()->toDateString()],
                    );
            })
            ->where(static function (Builder $query) use ($people): void {
                $people
                    ->groupBy(static fn (User|Freelancer|ServiceProvider $person): string => $person->getMorphClass())
                    ->each(static function (SupportCollection $ofType, string $morphClass) use ($query): void {
                        $query->orWhere(static fn (Builder $byType) => $byType
                            ->where('employable_type', $morphClass)
                            ->whereIn('employable_id', $ofType->pluck('id')));
                    });
            })
            ->get();

        $byPerson = [];
        foreach ($bookings as $booking) {
            $window = $booking->workWindow();
            if ($window === null || !$window[0]->lessThan($dayEnd) || !$window[1]->greaterThan($dayStart)) {
                continue;
            }

            $byPerson[$booking->employable_type . '#' . $booking->employable_id][] = [
                'shift_id' => $booking->shift_id,
                'start' => $window[0]->format('H:i'),
                'end' => $window[1]->format('H:i'),
                'overlaps' => $window[0]->lessThan($shiftWindow[1]) && $window[1]->greaterThan($shiftWindow[0]),
                'room' => $booking->shift->room === null
                    ? null
                    : ['id' => $booking->shift->room->id, 'name' => $booking->shift->room->name],
                'project' => $booking->shift->project === null
                    ? null
                    : ['id' => $booking->shift->project->id, 'name' => $booking->shift->project->name],
                'starts_at' => $window[0]->getTimestamp(),
            ];
        }

        return array_map(static function (array $personBookings): array {
            usort($personBookings, static fn (array $a, array $b): int => $a['starts_at'] <=> $b['starts_at']);

            return array_map(static function (array $booking): array {
                unset($booking['starts_at']);

                return $booking;
            }, $personBookings);
        }, $byPerson);
    }

    private function key(User|Freelancer|ServiceProvider $person): string
    {
        return $person->getMorphClass() . '#' . $person->id;
    }
}
