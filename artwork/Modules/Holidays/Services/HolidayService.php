<?php

namespace Artwork\Modules\Holidays\Services;

use Artwork\Modules\Calendar\DTO\CalendarHolidayDTO;
use Artwork\Modules\Holidays\Api\ApiDto;
use Artwork\Modules\Holidays\Api\OpenHolidaysApi;
use Artwork\Modules\Holidays\Models\Holiday;
use Artwork\Modules\Holidays\Models\Subdivision;
use Artwork\Modules\Holidays\Repository\HolidayRepository;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

class HolidayService
{
    public function __construct(
        private readonly HolidayRepository $holidayRepository,
        private readonly OpenHolidaysApi $holidayApi
    ) {
    }

    public function create(
        string $name,
        Subdivision|array $subdivision,
        Carbon $date,
        Carbon $endDate,
        string $countryCode,
        bool $yearly,
        ?int $rota = 0,
        ?string $remote_identifier = null,
        ?bool $from_api = false,
        ?string $color = null,
        ?bool $treatAsSpecialDay = false,
        ?string $type = null
    ): Holiday {
        return $this->holidayRepository->create(
            name: $name,
            subdivision: $subdivision,
            date: $date,
            endDate: $endDate,
            countryCode: $countryCode,
            yearly: $yearly,
            rota: $rota,
            remote_identifier: $remote_identifier,
            from_api: $from_api,
            color: $color,
            treatAsSpecialDay: $treatAsSpecialDay,
            type: $type
        );
    }

    /**
     * OpenHolidays-Typ -> Feiertagstyp: "Public" -> public, "School" -> school, alles andere
     * (Bank, Optional, ...) wird wie ein gesetzlicher Feiertag geführt, aber nicht als Sondertag.
     */
    public static function typeFromApi(?string $apiType): string
    {
        return match (strtolower((string) $apiType)) {
            'school' => Holiday::TYPE_SCHOOL,
            default => Holiday::TYPE_PUBLIC,
        };
    }

    /**
     * OpenHolidays-Typ, der beim Import als Sondertag gilt: nur "Public" (gesetzlicher Feiertag).
     * Schulferien ("School"), Bank-/optionale Feiertage bleiben ohne Flag.
     */
    public static function isSpecialDayType(?string $type): bool
    {
        return strcasecmp((string) $type, 'Public') === 0;
    }

    public function getAllImported(): Collection
    {
        return $this->holidayRepository->findAllBy('from_api', true);
    }

    public function getAll(
        int $paginate,
        array $with = [],
        ?string $type = null
    ): \Illuminate\Contracts\Pagination\LengthAwarePaginator {
        return $this->holidayRepository->findAll($paginate, $with, $type);
    }

    public function deleteAllFromApi(): void
    {
        $holidays = $this->getAllImported();

        foreach ($holidays as $holiday) {
            $holiday->subdivisions()->detach();
            $holiday->delete();
        }
    }

    /**
     * @param \Illuminate\Support\Collection $selectedSubdivisions
     * @param bool $publicHolidays
     * @param bool $schoolHolidays
     * @return string[]
     */
    /**
     * Feiertagsnamen in der Instanzsprache (gespeichert wird einmal für alle Nutzer:innen).
     */
    private function holidayLanguage(): string
    {
        return strtoupper((string) config('app.instance_locale', 'de'));
    }

    public function getHolidaysFromAPI(
        \Illuminate\Support\Collection $selectedSubdivisions,
        bool $publicHolidays,
        bool $schoolHolidays,
    ): array {
        $responses = [];
        foreach ($selectedSubdivisions as $subdivision) {
            $subdivisionModel = Subdivision::find($subdivision['id']);
            if ($publicHolidays) {
                $data = $this->holidayApi->getRawHolidays(
                    now()->startOfYear(),
                    now()->addYears(2)->endOfYear(),
                    $subdivisionModel,
                    $this->holidayLanguage(),
                );
                $data['country'] = $subdivisionModel->country_code;
                $responses[] = $data;
            }

            if ($schoolHolidays) {
                $data = $this->holidayApi->getRawSchoolHolidays(
                    now()->startOfYear(),
                    now()->addYears(2)->endOfYear(),
                    $subdivisionModel,
                    $this->holidayLanguage(),
                );
                $data['country'] = $subdivisionModel->country_code;
                $responses[] = $data;
            }
        }
        return $responses;
    }

    /**
     * Führt die Antworten der Schnittstelle je Name und Zeitraum zusammen. Regionen werden über
     * Land und Kürzel den gewählten Regionen zugeordnet ("DE-BE" Berlin, "CH-BE" Bern); ein reines
     * Kürzel reichte nicht, weil es in mehreren Ländern vorkommt.
     *
     * @param array<int, array<int|string, mixed>> $responses
     * @param \Illuminate\Support\Collection<int, mixed> $selectedSubdivisions
     * @return array<int, array<string, mixed>>
     */
    public function mergeHolidays(
        array $responses,
        \Illuminate\Support\Collection $selectedSubdivisions
    ): array {
        $mergedHolidays = [];
        $selected = Subdivision::query()
            ->whereKey($selectedSubdivisions->pluck('id')->filter()->all())
            ->get();

        foreach ($responses as $holidays) {
            $country = $holidays['country'] ?? null;
            foreach ($holidays as $holiday) {
                if (!is_array($holiday)) {
                    continue; //country information
                }
                $name = $holiday['name'][0]['text'];
                $startDate = $holiday['startDate'];
                $endDate = $holiday['endDate'];
                $key = $name . '-' . $startDate . '-' . $endDate;
                if (!isset($mergedHolidays[$key])) {
                    $mergedHolidays[$key] = [
                        'id' => $holiday['id'],
                        'startDate' => $holiday['startDate'],
                        'endDate' => $holiday['endDate'],
                        'type' => $holiday['type'],
                        'name' => $holiday['name'][0]['text'],
                        'regionalScope' => $holiday['regionalScope'],
                        'temporalScope' => $holiday['temporalScope'],
                        'nationwide' => $holiday['nationwide'],
                        'country' => $country,
                        'subdivisions' => [],
                    ];
                }

                foreach ($holiday['subdivisions'] ?? [] as $subdivision) {
                    $match = $this->findSelectedSubdivision($selected, $subdivision, $country);
                    if (
                        $match !== null
                        && !collect($mergedHolidays[$key]['subdivisions'])->contains('id', $match->id)
                    ) {
                        $mergedHolidays[$key]['subdivisions'][] = $match;
                    }
                }
            }
        }

        return array_values($mergedHolidays);
    }

    /**
     * @param Collection<int, Subdivision> $selected
     * @param array<string, mixed> $apiSubdivision
     */
    private function findSelectedSubdivision(
        Collection $selected,
        array $apiSubdivision,
        ?string $country
    ): ?Subdivision {
        $fullCode = strtoupper((string) ($apiSubdivision['code'] ?? ''));
        $shortName = strtoupper((string) ($apiSubdivision['shortName'] ?? ''));

        return $selected->first(
            static function (Subdivision $subdivision) use ($fullCode, $shortName, $country): bool {
                $code = strtoupper((string) $subdivision->code);
                $countryCode = strtoupper((string) $subdivision->country_code);
                if ($fullCode !== '' && $fullCode === $countryCode . '-' . $code) {
                    return true;
                }

                return $shortName !== ''
                    && $shortName === $code
                    && ($country === null || strtoupper($country) === $countryCode);
            }
        );
    }

    /**
     * Alle Einträge für die Einstellungsseite, nach Datum sortiert.
     *
     * @return array<int, array{
     *     id: int,
     *     name: string,
     *     date: string|null,
     *     end_date: string|null,
     *     type: string,
     *     from_api: bool,
     *     yearly: bool,
     *     treatAsSpecialDay: bool,
     *     color: string|null,
     *     subdivisions: array<int, array{id: int, name: string, code: string, country_code: string|null}>
     * }>
     */
    public function getSettingsList(): array
    {
        return Holiday::query()
            ->with('subdivisions')
            ->orderBy('date')
            ->orderBy('name')
            ->get()
            ->map(static fn (Holiday $holiday): array => [
                'id' => $holiday->id,
                'name' => $holiday->name,
                'date' => $holiday->date?->toDateString(),
                'end_date' => ($holiday->end_date ?? $holiday->date)?->toDateString(),
                'type' => Holiday::normalizeType($holiday->type),
                'from_api' => (bool) $holiday->from_api,
                'yearly' => (bool) $holiday->yearly,
                'treatAsSpecialDay' => (bool) $holiday->treatAsSpecialDay,
                'color' => $holiday->color,
                'subdivisions' => $holiday->subdivisions
                    ->map(static fn (Subdivision $subdivision): array => [
                        'id' => $subdivision->id,
                        'name' => $subdivision->name,
                        'code' => $subdivision->code,
                        'country_code' => $subdivision->country_code,
                    ])
                    ->values()
                    ->all(),
            ])
            ->all();
    }

    /**
     * Gleicht die zusammengeführten Einträge der Schnittstelle mit den bisher importierten ab.
     * Zuordnung über gleichen Namen, gleiches Startdatum und gleiche Region: zuerst mit genau
     * denselben Regionen, danach mit mindestens einer gemeinsamen Region (die Auswahl der Regionen
     * kann sich zwischen zwei Importen ändern). Manuell angelegte Einträge bleiben unberührt.
     *
     * @param array<int, array<string, mixed>> $mergedHolidays Ergebnis von mergeHolidays()
     * @return array{
     *     create: array<int, array<string, mixed>>,
     *     update: array<int, array{holiday: Holiday, data: array<string, mixed>}>,
     *     delete: array<int, Holiday>
     * }
     */
    public function planImport(array $mergedHolidays): array
    {
        $pool = [];
        foreach (Holiday::query()->where('from_api', true)->with('subdivisions')->get() as $existing) {
            $pool[$this->importKey($existing->name, $existing->date)][$existing->id] = [
                'holiday' => $existing,
                'subdivisionIds' => $this->sortedIds($existing->subdivisions->pluck('id')->all()),
            ];
        }

        $incoming = array_map(fn (array $holiday): array => $holiday + [
            'subdivisionIds' => $this->sortedIds(
                collect($holiday['subdivisions'] ?? [])->filter()->pluck('id')->all()
            ),
        ], array_values($mergedHolidays));

        $update = [];
        foreach ([true, false] as $exactRegionsOnly) {
            foreach ($incoming as $index => $holiday) {
                if (isset($update[$index])) {
                    continue;
                }
                $key = $this->importKey($holiday['name'], $holiday['startDate']);
                foreach ($pool[$key] ?? [] as $existingId => $candidate) {
                    $matches = $exactRegionsOnly
                        ? $candidate['subdivisionIds'] === $holiday['subdivisionIds']
                        : array_intersect($candidate['subdivisionIds'], $holiday['subdivisionIds']) !== [];
                    if ($matches) {
                        $update[$index] = ['holiday' => $candidate['holiday'], 'data' => $holiday];
                        unset($pool[$key][$existingId]);
                        break;
                    }
                }
            }
        }

        $delete = [];
        foreach ($pool as $candidates) {
            foreach ($candidates as $candidate) {
                $delete[] = $candidate['holiday'];
            }
        }

        ksort($update);

        return [
            'create' => array_values(array_diff_key($incoming, $update)),
            'update' => array_values($update),
            'delete' => $delete,
        ];
    }

    /**
     * Führt einen Abgleich aus planImport() aus. Bestehende Einträge behalten ihre ID und ihren
     * Sondertag-Haken; neue Einträge bekommen den Vorgabewert ihres Typs.
     *
     * @param array{
     *     create: array<int, array<string, mixed>>,
     *     update: array<int, array{holiday: Holiday, data: array<string, mixed>}>,
     *     delete: array<int, Holiday>
     * } $plan
     * @return array{created: int, updated: int, removed: int}
     */
    public function applyImport(array $plan, ?string $color): array
    {
        DB::transaction(function () use ($plan, $color): void {
            foreach ($plan['delete'] as $holiday) {
                $holiday->subdivisions()->detach();
                $holiday->delete();
            }

            foreach ($plan['update'] as $entry) {
                $holiday = $entry['holiday'];
                $data = $entry['data'];
                $holiday->fill([
                    'end_date' => Carbon::parse($data['endDate']),
                    'country' => $data['country'] ?? $holiday->country ?? config('app.country'),
                    'remote_identifier' => $data['id'] ?? $holiday->remote_identifier,
                    'type' => self::typeFromApi($data['type'] ?? null),
                    'color' => $color ?? $holiday->color,
                ]);
                $holiday->save();
                $holiday->subdivisions()->sync($data['subdivisionIds']);
            }

            foreach ($plan['create'] as $data) {
                $this->create(
                    name: $data['name'],
                    subdivision: $data['subdivisionIds'],
                    date: Carbon::parse($data['startDate']),
                    endDate: Carbon::parse($data['endDate']),
                    countryCode: $data['country'] ?? config('app.country'),
                    yearly: false,
                    rota: 0,
                    remote_identifier: $data['id'] ?? null,
                    from_api: true,
                    color: $color,
                    treatAsSpecialDay: self::isSpecialDayType($data['type'] ?? null),
                    type: self::typeFromApi($data['type'] ?? null)
                );
            }
        });

        return $this->importCounts($plan);
    }

    /**
     * @param array{create: array<int, mixed>, update: array<int, mixed>, delete: array<int, mixed>} $plan
     * @return array{created: int, updated: int, removed: int}
     */
    public function importCounts(array $plan): array
    {
        return [
            'created' => count($plan['create']),
            'updated' => count($plan['update']),
            'removed' => count($plan['delete']),
        ];
    }

    private function importKey(string $name, Carbon|string|null $date): string
    {
        return mb_strtolower(trim($name)) . '|' . ($date === null ? '' : Carbon::parse($date)->toDateString());
    }

    /**
     * @param array<int, int|string> $ids
     * @return array<int, int>
     */
    private function sortedIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return $ids;
    }

    /**
     * Feiertage eines Zeitraums je Tag (Y-m-d); mehrtägige Einträge erscheinen an jedem ihrer Tage.
     * @return SupportCollection<string, SupportCollection<int, CalendarHolidayDTO>>
     */
    public function getCalendarHolidaysByDate(Carbon $start, Carbon $end): SupportCollection
    {
        $rangeStart = $start->copy()->startOfDay();
        $rangeEnd = $end->copy()->startOfDay();
        $holidaysByDate = collect();

        foreach ($this->getCalendarHolidaysForRange($rangeStart, $rangeEnd) as $holiday) {
            $first = Carbon::parse($holiday->date)->max($rangeStart);
            $last = Carbon::parse($holiday->end_date)->min($rangeEnd);
            foreach (CarbonPeriod::create($first, $last) as $day) {
                $key = $day->toDateString();
                if (!$holidaysByDate->has($key)) {
                    $holidaysByDate[$key] = collect();
                }
                $holidaysByDate[$key]->push($holiday);
            }
        }

        return $holidaysByDate;
    }

    /**
     * Feiertage eines Zeitraums für Kalenderansichten. Jährliche Einträge werden in jedes betroffene Jahr projiziert
     * (auch über den Jahreswechsel), damit sie unter dem Datum des angezeigten Jahres erscheinen.
     * @return SupportCollection<CalendarHolidayDTO>
     */
    public function getCalendarHolidaysForRange(Carbon $start, Carbon $end): SupportCollection
    {
        $rangeStart = $start->copy()->startOfDay();
        $rangeEnd = $end->copy()->startOfDay();

        $holidays = Holiday::select(['id','name','date','end_date','color','yearly','treatAsSpecialDay','from_api'])
            ->where(function (Builder $q) use ($rangeStart, $rangeEnd): void {
                $q->where('yearly', true)
                    ->orWhere(function (Builder $fixed) use ($rangeStart, $rangeEnd): void {
                        $fixed->where('date', '<=', $rangeEnd->toDateString())
                            ->where(function (Builder $ends) use ($rangeStart): void {
                                $ends->where('end_date', '>=', $rangeStart->toDateString())
                                    ->orWhere(function (Builder $single) use ($rangeStart): void {
                                        $single->whereNull('end_date')
                                            ->where('date', '>=', $rangeStart->toDateString());
                                    });
                            });
                    });
            })
            ->with(['subdivisions' => fn($q) => $q->select('name')])
            ->get();

        $result = collect();
        foreach ($holidays as $holiday) {
            $holidayStart = $holiday->date->copy()->startOfDay();
            $holidayEnd = ($holiday->end_date ?? $holiday->date)->copy()->startOfDay();
            if ($holidayEnd->lt($holidayStart)) {
                $holidayEnd = $holidayStart->copy();
            }

            if (!$holiday->yearly) {
                $result->push($this->toCalendarHolidayDto($holiday, $holidayStart, $holidayEnd));
                continue;
            }

            $lengthInDays = (int) $holidayStart->diffInDays($holidayEnd);
            // Vorjahr mitnehmen: ein Block ab z. B. 30.12. reicht in den Januar des Zeitraums hinein
            for ($year = $rangeStart->year - 1; $year <= $rangeEnd->year; $year++) {
                $projectedStart = Holiday::yearlyStartIn($holidayStart, $year);
                if ($projectedStart === null) {
                    continue;
                }
                $projectedEnd = $projectedStart->copy()->addDays($lengthInDays);
                if ($projectedStart->lte($rangeEnd) && $projectedEnd->gte($rangeStart)) {
                    $result->push($this->toCalendarHolidayDto($holiday, $projectedStart, $projectedEnd));
                }
            }
        }

        return $result;
    }

    private function toCalendarHolidayDto(Holiday $holiday, Carbon $start, Carbon $end): CalendarHolidayDTO
    {
        return new CalendarHolidayDTO(
            name: $holiday->name,
            date: $start->toDateString(),
            end_date: $end->toDateString(),
            color: $holiday->color,
            subdivisions: $holiday->subdivisions->pluck('name')->toArray(),
            treatAsSpecialDay: (bool) $holiday->treatAsSpecialDay,
            from_api: (bool) $holiday->from_api,
        );
    }
}
