<?php

namespace Artwork\Modules\IndividualTimes\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Freelancer\Models\Freelancer;
use Artwork\Modules\IndividualTimes\Events\IndividualTimeChanged;
use Artwork\Modules\IndividualTimes\Http\Requests\StoreIndividualTimeSeriesRequest;
use Artwork\Modules\IndividualTimes\Http\Requests\UpdateIndividualTimeSeriesRequest;
use Artwork\Modules\IndividualTimes\Models\IndividualTime;
use Artwork\Modules\IndividualTimes\Models\IndividualTimeSeries;
use Artwork\Modules\IndividualTimes\Services\IndividualTimeSeriesService;
use Artwork\Modules\IndividualTimes\Support\OwnIndividualTimeAccess;
use Artwork\Modules\ServiceProvider\Models\ServiceProvider;
use Artwork\Modules\Shift\Services\LegalBreakCalculator;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Services\WorkingHourCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Auth\AuthManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Artwork\Modules\Shift\Support\SafeBroadcast;

class IndividualTimeSeriesController extends Controller
{
    public function __construct(
        protected readonly IndividualTimeSeriesService $individualTimeSeriesService,
        protected readonly AuthManager $auth,
        protected readonly WorkingHourCacheService $workingHourCacheService,
    ) {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(): void
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): void
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreIndividualTimeSeriesRequest $request): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validated();

        // subjects: [{type: "user"|"freelancer"|"service_provider", id: 123}, ...]
        $subjectsInput = collect(StoreIndividualTimeSeriesRequest::uniqueSubjects($data['subjects']));

        $this->authorize(
            'createForSubjects',
            [IndividualTimeSeries::class, $subjectsInput->all(), (string) $data['start_date']]
        );

        // Zeit-Subjekte aus DB laden
        $timeables = $this->resolveTimeables($subjectsInput);

        // created_by (optional)
        $data['created_by'] = $this->auth->id();

        $series = $this->individualTimeSeriesService->createSeriesForTimeables($data, $timeables);

        foreach ($subjectsInput as $subject) {
            SafeBroadcast::send(new IndividualTimeChanged(
                $subject['id'],
                $this->resolveWorkerTypeFromSubjectType($subject['type']),
            ));
        }

        return back()->with('success', __('Individual time series created successfully.'));
    }

    /**
     * Display the specified resource.
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException
     */
    public function show(IndividualTimeSeries $series, Request $request)
    {
        $this->authorize('view', $series);

        $subjectType = $request->query('subject_type'); // 'user' | 'freelancer' | 'service_provider'
        $subjectId   = $request->query('subject_id');

        $timeQuery = IndividualTime::query()
            ->where('series_uuid', $series->uuid);

        if ($subjectType && $subjectId) {
            $timeableClass = $this->resolveTimeableClassFromSubjectType($subjectType);

            $timeQuery
                ->where('timeable_type', $timeableClass)
                ->where('timeable_id', $subjectId);
        }

        /** @var IndividualTime|null $sample */
        $sample = $timeQuery->orderBy('start_date')->first();

        // Alle Personen der Serie, damit das Frontend im Edit-Modus die komplette
        // Teilnehmerliste vorbelegen kann (nicht nur die angeklickte Person).
        $subjects = IndividualTime::query()
            ->where('series_uuid', $series->uuid)
            ->select('timeable_type', 'timeable_id')
            ->distinct()
            ->get()
            ->map(function (IndividualTime $row) {
                $timeable = $row->timeable_type::query()->find($row->timeable_id);
                if (!$timeable) {
                    return null;
                }

                return [
                    'id'           => $row->timeable_id,
                    'type'         => match ($row->timeable_type) {
                        Freelancer::class      => 'freelancer',
                        ServiceProvider::class => 'service_provider',
                        default                => 'user',
                    },
                    'display_name' => $timeable->provider_name
                        ?? trim(($timeable->first_name ?? '') . ' ' . ($timeable->last_name ?? '')),
                ];
            })
            ->filter()
            ->values();

        return response()->json([
            'data' => [
                'uuid'                 => $series->uuid,
                'title'                => $series->title,
                'start_date'           => optional($series->start_date)?->toDateString(),
                'end_date'             => optional($series->end_date)?->toDateString(),
                'frequency'            => $series->frequency,
                'interval'             => $series->interval,
                'weekdays'             => $series->weekdays ?? [],
                'full_day'             => (bool) optional($sample)->full_day,
                'start_time'           => optional($sample)->start_time,
                'end_time'             => optional($sample)->end_time,
                'working_time_minutes' => optional($sample)->working_time_minutes,
                'break_minutes'        => optional($sample)->break_minutes ?? 0,
                'subjects'             => $subjects,
            ],
        ]);
    }


    /**
     * Show the form for editing the specified resource.
     */
    public function edit(IndividualTimeSeries $individualTimeSeries): void
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateIndividualTimeSeriesRequest $request, IndividualTimeSeries $series): void
    {
        $data = $this->validatePayload($request);
        // Doppelte Personen legten je Kopie alle Serientage erneut an (N × 731 Zeilen)
        $data['subjects'] = StoreIndividualTimeSeriesRequest::uniqueSubjects($data['subjects']);

        $this->authorize('update', [$series, $data['subjects'], (string) $data['start_date']]);

        // Wer bearbeitet?
        $createdBy = $this->auth->id();

        // Neue Serie anlegen (Kopie mit neuen Werten)
        $newSeries = IndividualTimeSeries::create([
            // uuid: falls im Model auto-generiert, weglassen – sonst:
            'uuid'      => (string) \Illuminate\Support\Str::uuid(),
            'title'      => $data['title'] ?? $series->title,
            'start_date' => Carbon::parse($data['start_date'])->startOfDay(),
            'end_date'   => Carbon::parse($data['end_date'])->endOfDay(),
            'frequency'  => $data['frequency'],
            'interval'   => $data['interval'],
            'weekdays'   => $data['weekdays'],
            'created_by' => $createdBy,
        ]);

        // Für die übergebenen Subjects: vorhandene Einträge per Tag abgleichen (aktualisieren), fehlende
        // anlegen, wegfallende löschen
        $this->regenerateIndividualTimesForSubjects(
            sourceSeries: $series,     // alte
            targetSeries: $newSeries,  // neue
            data: $data
        );

        foreach ($data['subjects'] as $subject) {
            SafeBroadcast::send(new IndividualTimeChanged(
                $subject['id'],
                $this->resolveWorkerTypeFromSubjectType($subject['type']),
            ));
        }
    }

    /**
     * Entfernt die Serie und alle zugehörigen IndividualTimes.
     */
    public function destroy(IndividualTimeSeries $series): void
    {
        $this->authorize('delete', $series);

        // Collect affected workers before deleting
        $affectedWorkers = $series->individualTimes()
            ->select('timeable_id', 'timeable_type')
            ->distinct()
            ->get();

        // Alle IndividualTimes der Serie einzeln löschen: die Model-Events erfassen freigegebene Zeiten
        // als Änderung nach Freigabe und schreiben den Schichtverlauf
        // In einer Transaktion: bei langen Serien deutlich schneller und bei einem Fehler nichts halb gelöscht
        DB::transaction(fn () => $series->individualTimes()->get()
            ->each(fn (IndividualTime $individualTime) => $individualTime->delete()));
        // Serie selbst löschen
        $series->delete();

        foreach ($affectedWorkers as $worker) {
            $workerType = match ($worker->timeable_type) {
                Freelancer::class => 1,
                ServiceProvider::class => 2,
                default => 0,
            };
            SafeBroadcast::send(new IndividualTimeChanged($worker->timeable_id, $workerType));
        }
    }

    /**
     * Entfernt die Zeiten der Serie für genau eine Person, optional erst ab einem Tag. Andere Personen
     * derselben Serie bleiben unberührt; die Serie selbst fällt weg, sobald sie keine Zeiten mehr hat.
     *
     * Wer eigene Zeiten nur ab heute pflegen darf, löscht die eigene Serie immer erst ab heute:
     * vergangene Tage können bereits ins Stundenkonto gebucht sein.
     */
    public function destroyForSubject(Request $request, IndividualTimeSeries $series): JsonResponse
    {
        $data = $request->validate([
            'subject_type' => ['required', Rule::in(['user', 'freelancer', 'service_provider'])],
            'subject_id'   => ['required', 'integer'],
            'from'         => ['nullable', 'date'],
        ]);

        $subjectType = (string) $data['subject_type'];
        $subjectId = (int) $data['subject_id'];
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : null;

        /** @var User $actor */
        $actor = $this->auth->user();
        $isSelf = $subjectType === 'user' && $subjectId === (int) $actor->id;
        if ($isSelf && !OwnIndividualTimeAccess::managesOwnTimesOnAnyDay($actor)) {
            $today = Carbon::today();
            $from = ($from === null || $from->lt($today)) ? $today : $from;
        }

        $this->authorize('deleteForSubject', [$series, $subjectType, $subjectId, $from?->toDateString()]);

        $timeableClass = $this->resolveTimeableClassFromSubjectType($subjectType);
        $individualTimes = $series->individualTimes()
            ->where('timeable_type', $timeableClass)
            ->where('timeable_id', $subjectId)
            ->when($from !== null, fn ($query) => $query->whereDate('start_date', '>=', $from->toDateString()))
            ->get();

        // Einzeln löschen: die Model-Events erfassen freigegebene Zeiten als Änderung nach Freigabe
        DB::transaction(function () use ($individualTimes, $series): void {
            $individualTimes->each(fn (IndividualTime $individualTime) => $individualTime->delete());

            if (!$series->individualTimes()->exists()) {
                $series->delete();
            }
        });

        $owner = $timeableClass::query()->find($subjectId);
        if ($owner !== null) {
            $this->workingHourCacheService->forgetForEntity(WorkingHourCacheService::entityType($owner), $owner->id);
        }

        SafeBroadcast::send(new IndividualTimeChanged(
            $subjectId,
            $this->resolveWorkerTypeFromSubjectType($subjectType),
        ));

        return response()->json(['deleted' => $individualTimes->count()]);
    }

    protected function resolveTimeables(Collection $subjects): Collection
    {
        $users           = $subjects->where('type', 'user')->pluck('id')->all();
        $freelancers     = $subjects->where('type', 'freelancer')->pluck('id')->all();
        $serviceProvider = $subjects->where('type', 'service_provider')->pluck('id')->all();

        $collection = collect();

        if (! empty($users)) {
            $collection = $collection->merge(
                User::query()->whereIn('id', $users)->get()
            );
        }

        if (! empty($freelancers)) {
            $collection = $collection->merge(
                Freelancer::query()->whereIn('id', $freelancers)->get()
            );
        }

        if (! empty($serviceProvider)) {
            $collection = $collection->merge(
                ServiceProvider::query()->whereIn('id', $serviceProvider)->get()
            );
        }

        return $collection;
    }

    protected function validatePayload(Request $request): array
    {
        return $request->validate([
            'title'                 => ['nullable', 'string', 'max:255'],
            'start_date'            => ['required', 'date'],
            'end_date'              => [
                'required',
                'date',
                'after_or_equal:start_date',
                StoreIndividualTimeSeriesRequest::maxSpanRule($request),
            ],
            'full_day'              => ['sometimes', 'boolean'],
            'start_time'            => [
                'nullable',
                'date_format:H:i',
                // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Laravel-Validierungs-Closure (attribute, value, fail) – Signatur vorgegeben
                function ($attribute, $value, $fail) use ($request): void {
                    if (!$request->boolean('full_day') && empty($value)) {
                        $fail(__('Start time is required if not full day.'));
                    }
                },
            ],
            'end_time'              => [
                'nullable',
                'date_format:H:i',
                // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Laravel-Validierungs-Closure (attribute, value, fail) – Signatur vorgegeben
                function ($attribute, $value, $fail) use ($request): void {
                    if (!$request->boolean('full_day') && empty($value)) {
                        $fail(__('End time is required if not full day.'));
                    }
                },
            ],
            'working_time_minutes'  => ['nullable', 'integer', 'min:0'],
            'break_minutes'         => ['nullable', 'integer', 'min:0'],
            'frequency'             => ['required', Rule::in(['weekly'])],
            'interval'              => ['required', 'integer', 'min:1'],
            'weekdays'              => ['required', 'array', 'min:1'],
            'weekdays.*'            => ['integer', 'between:1,7'],
            'subjects'              => [
                'required',
                'array',
                'min:1',
                'max:' . StoreIndividualTimeSeriesRequest::MAX_SUBJECTS,
            ],
            'subjects.*.id'         => ['required', 'integer'],
            'subjects.*.type'       => ['required', Rule::in(['user', 'freelancer', 'service_provider'])],
            // optional für store: series_uuid (wenn du z. B. im Frontend schon eine UUID erzeugst)
            'series_uuid'           => ['nullable', 'uuid'],
        ]);
    }

    /**
     * Erzeugt alle Occurrences und gleicht die IndividualTimes der übergebenen Subjects damit ab: gleicher Tag →
     * aktualisieren (Freigabe bleibt), neuer Tag → anlegen, weggefallener Tag → löschen.
     *
     * Wichtig: Nur diese Subjects werden angefasst – andere Personen mit derselben series_uuid bleiben
     * unangetastet.
     */
    protected function regenerateIndividualTimesForSubjects(
        IndividualTimeSeries $sourceSeries,
        IndividualTimeSeries $targetSeries,
        array $data
    ): void {
        $start   = Carbon::parse($data['start_date'])->startOfDay();
        $end     = Carbon::parse($data['end_date'])->endOfDay();
        $fullDay = (bool) ($data['full_day'] ?? false);

        $occurrences = $this->generateOccurrences(
            $start,
            $end,
            $data['weekdays'],
            $data['frequency'],
            (int) $data['interval']
        );

        foreach ($data['subjects'] as $subject) {
            $subjectId   = $subject['id'];
            $subjectType = $subject['type'];

            $timeableClass = $this->resolveTimeableClassFromSubjectType($subjectType);

            // 1) Vorhandene Zeiten NUR dieses Subjects + der alten Serie, nach Tag. Sie werden abgeglichen statt
            //    ersetzt: so bleiben Freigabe und Anfrage-Zugehörigkeit erhalten, und nur echte Änderungen
            //    erscheinen als Änderung nach Freigabe (Model-Events).
            $existingByDate = IndividualTime::query()
                ->where('series_uuid', $sourceSeries->uuid)
                ->where('timeable_type', $timeableClass)
                ->where('timeable_id', $subjectId)
                ->orderBy('id')
                ->get()
                ->groupBy(fn (IndividualTime $individualTime) => Carbon::parse($individualTime->start_date)
                    ->toDateString());

            // 2) Zeiten für dieses Subject + neue Serie anlegen bzw. aktualisieren
            foreach ($occurrences as $date) {
                // Arbeitszeit wie bei Einzelzeit berechnen
                $startTime = $fullDay ? null : Arr::get($data, 'start_time');
                $endTime = $fullDay ? null : Arr::get($data, 'end_time');
                // Ohne Pause → gesetzliche Mindestpause (ArbZG); ein gesetzter Wert (auch 0) bleibt.
                $breakMinutes = ($startTime && $endTime)
                    ? LegalBreakCalculator::resolveBreakMinutes(Arr::get($data, 'break_minutes'), $startTime, $endTime)
                    : (int) Arr::get($data, 'break_minutes', 0);
                $entryEndDate = $date->toDateString();
                if ($startTime && $endTime) {
                    $startDateForConvert = Carbon::parse($date->toDateString() . ' ' . $startTime);
                    $startTimeConverted = Carbon::parse($date->toDateString() . ' ' . $startTime);
                    $endTimeConverted = Carbon::parse($date->toDateString() . ' ' . $endTime);
                    if ($endTimeConverted->lte($startTimeConverted)) {
                        $endTimeConverted->addDay(); // über Mitternacht (z. B. 22:00–04:00)
                    }
                    $entryEndDate = $endTimeConverted->toDateString();
                    $totalMinutes = $startTimeConverted->diffInMinutes($endTimeConverted);
                    $workingTimeInMinutes = max(0, $totalMinutes - $breakMinutes);
                } else {
                    $workingTimeInMinutes = 1440;
                }
                $attributes = [
                    'series_uuid'             => $targetSeries->uuid,
                    'timeable_type'           => $timeableClass,
                    'timeable_id'             => $subjectId,
                    'title'                   => $data['title'] ?? null,
                    'start_date'              => $date->toDateString(),
                    'end_date'                => $entryEndDate,
                    'start_time'              => $startTime,
                    'end_time'                => $endTime,
                    'full_day'                => $fullDay,
                    'working_time_minutes'    => $workingTimeInMinutes,
                    'break_minutes'           => $breakMinutes,
                ];

                $existing = $existingByDate->get($date->toDateString())?->shift();
                if ($existing !== null) {
                    $existing->update($attributes);
                } else {
                    IndividualTime::create($attributes);
                }
            }

            // 3) Was die neue Serie nicht mehr enthält, einzeln löschen (Model-Events wie oben)
            $existingByDate->flatten()->each(fn (IndividualTime $individualTime) => $individualTime->delete());
        }
    }



    /**
     * Erzeugt alle Occurrence-Daten (Carbon) innerhalb [start, end],
     * die zu den gewünschten Wochentagen + Intervall passen.
     *
     * Aktuell nur 'weekly' unterstützt.
     */
    protected function generateOccurrences(
        Carbon $start,
        Carbon $end,
        array $weekdays,
        string $frequency,
        int $interval
    ): array {
        $results = [];

        // Sicherstellen, dass Weekdays unique & sortiert sind
        $weekdays = array_values(array_unique($weekdays));
        sort($weekdays);

        // Use the ISO week start (Monday) of the start date as reference
        // so that all days within the same week share the same week number.
        $weekReference = $start->copy()->startOfWeek(Carbon::MONDAY);
        $cursor = $start->copy();

        while ($cursor->lessThanOrEqualTo($end)) {
            $weekday = (int) $cursor->dayOfWeekIso; // 1 = Mo, 7 = So

            if (in_array($weekday, $weekdays, true)) {
                if ($frequency === 'weekly') {
                    $cursorWeekStart = $cursor->copy()->startOfWeek(Carbon::MONDAY);
                    $weeksDiff = (int) round($weekReference->floatDiffInWeeks($cursorWeekStart));
                    if ($weeksDiff % $interval === 0) {
                        $results[] = $cursor->copy();
                    }
                }
            }

            $cursor->addDay();
        }

        return $results;
    }

    protected function resolveTimeableClassFromSubjectType(string $subjectType): string
    {
        return match ($subjectType) {
            'user'            => User::class,
            'freelancer'      => Freelancer::class,
            'service_provider'=> ServiceProvider::class,
            default           => User::class, // Fallback, sollte eigentlich nie passieren
        };
    }

    private function resolveWorkerTypeFromSubjectType(string $subjectType): int
    {
        return match ($subjectType) {
            'freelancer' => 1,
            'service_provider' => 2,
            default => 0,
        };
    }
}
