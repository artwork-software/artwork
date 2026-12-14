<?php

namespace App\Http\Controllers;

use App\Settings\HolidaySettings;
use Artwork\Core\Validation\Rules\HexColorRule;
use Artwork\Modules\Holidays\Models\Holiday;
use Artwork\Modules\Holidays\Models\Subdivision;
use Artwork\Modules\Holidays\Requests\HolidayRequest;
use Artwork\Modules\Holidays\Services\HolidayFrontendService;
use Artwork\Modules\Holidays\Services\HolidayService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class HolidayController extends Controller
{
    public function __construct(
        private readonly HolidayFrontendService $holidayFrontendService,
        private readonly HolidayService $holidayService
    ) {
    }

    public function index(Request $request): \Inertia\Response
    {
        $typeFilter = (string) $request->input('type', '');
        if (!in_array($typeFilter, Holiday::TYPES, true)) {
            $typeFilter = null;
        }

        return inertia('Settings/Holidays/Index', [
            // Vollständige Liste: Suche und Filter (Jahr, Art, Region) laufen im Browser
            'holidays' => $this->holidayService->getSettingsList(),
            'subdivisions' => Subdivision::query()
                ->orderBy('country_code')
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'country_code'])
                ->toArray(),
            'settings' => app(HolidaySettings::class),
            // Vorauswahl des Typfilters (z. B. aus einem Link)
            'typeFilter' => $typeFilter,
            'holidayTypes' => Holiday::TYPES,
            'instanceCountry' => strtoupper((string) config('app.country')),
            'importColor' => Holiday::query()->where('from_api', true)->value('color'),
        ]);
    }

    public function destroy(Holiday $holiday): void
    {
        $holiday->subdivisions()->detach();
        $holiday->delete();
    }

    public function show(Holiday $holiday): JsonResponse
    {
        return response()->json($this->holidayFrontendService->createShowDto($holiday)->toArray());
    }

    public function store(HolidayRequest $request): void
    {
        $selected = $request->collect('selectedSubdivisions')->pluck('id')->toArray();
        $type = Holiday::normalizeType($request->input('type'));
        // Land aus der gewählten Region, sonst Instanz-Land (vorher immer 'DE', auch für Kantone)
        $countryCode = Subdivision::query()->whereKey($selected)->value('country_code') ?? config('app.country');
        $this->holidayService->create(
            name: $request->input('name'),
            subdivision: $selected,
            date: Carbon::parse($request->input('date')),
            endDate: Carbon::parse($request->input('end_date') ?: $request->input('date')),
            countryCode: $countryCode,
            yearly: $request->boolean('yearly'),
            color: $request->input('color') ?: '#1c77d7',
            // Ohne explizite Angabe gilt der Typ-Default (nur gesetzliche Feiertage sind Sondertage)
            treatAsSpecialDay: $request->has('treatAsSpecialDay')
                ? $request->boolean('treatAsSpecialDay')
                : Holiday::defaultTreatAsSpecialDayFor($type),
            type: $type
        );
    }

    public function update(HolidayRequest $request, Holiday $holiday): void
    {
        $subdivisions = $request->collect('selectedSubdivisions')->pluck('id')->toArray();
        $holiday->fill($request->only(['name', 'date', 'end_date', 'yearly', 'color', 'treatAsSpecialDay']));
        if ($request->filled('type')) {
            $holiday->type = Holiday::normalizeType($request->input('type'));
        }
        $holiday->subdivisions()->sync($subdivisions);
        $holiday->save();
    }

    /**
     * Nur das Sondertag-Flag eines Eintrags ändern (Dienstplaner:innen mit "can plan shifts").
     * Name/Datum/Typ bleiben unberührt; das Flag ist die einzige Wahrheit für den SpecialDayService.
     */
    public function updateTreatAsSpecialDay(Request $request, Holiday $holiday): JsonResponse
    {
        $validated = $request->validate([
            'treatAsSpecialDay' => ['required', 'boolean'],
        ]);

        $holiday->treatAsSpecialDay = (bool) $validated['treatAsSpecialDay'];
        $holiday->save();

        return response()->json([
            'id' => $holiday->id,
            'treatAsSpecialDay' => (bool) $holiday->treatAsSpecialDay,
        ]);
    }

    /**
     * Sammelaktion: Sondertag-Haken mehrerer Einträge setzen ({id: bool}).
     */
    public function batchUpdateTreatAsSpecialDay(Request $request): void
    {
        $validated = $request->validate([
            'holidays' => ['required', 'array'],
            'holidays.*' => ['required', 'boolean'],
        ]);

        foreach ($validated['holidays'] as $holidayId => $treatAsSpecialDay) {
            $holiday = Holiday::find($holidayId);
            if ($holiday) {
                $holiday->treatAsSpecialDay = (bool) $treatAsSpecialDay;
                $holiday->save();
            }
        }
    }

    /**
     * Vorschau des Imports: ruft die Schnittstelle ab und zählt, was ein Import anlegen,
     * aktualisieren und entfernen würde. Ändert nichts.
     */
    public function previewImport(Request $request): JsonResponse
    {
        $plan = $this->buildImportPlan($request);
        if ($plan instanceof JsonResponse) {
            return $plan;
        }

        return response()->json($this->holidayService->importCounts($plan));
    }

    /**
     * Import über die Schnittstelle. Bisher importierte Einträge werden abgeglichen statt gelöscht
     * und neu angelegt, damit gesetzte Sondertag-Haken erhalten bleiben.
     */
    public function create(Request $request): JsonResponse
    {
        $plan = $this->buildImportPlan($request);
        if ($plan instanceof JsonResponse) {
            return $plan;
        }

        $counts = $this->holidayService->applyImport($plan, $request->input('color'));

        // Auswahl erst nach erfolgreichem Import merken (der jährliche Lauf nutzt sie)
        $settings = app(HolidaySettings::class);
        $settings->subdivisions = $request->collect('selectedSubdivisions')->pluck('id')->toArray();
        $settings->public_holidays = $request->boolean('public_holidays');
        $settings->school_holidays = $request->boolean('school_holidays');
        $settings->save();

        return response()->json($counts);
    }

    /**
     * Prüft die Auswahl, ruft die Schnittstelle ab und gleicht das Ergebnis mit dem Bestand ab.
     * Bei einem Ausfall der Schnittstelle kommt eine Fehlerantwort zurück und nichts wird geändert.
     *
     * @return array{
     *     create: array<int, array<string, mixed>>,
     *     update: array<int, array{holiday: Holiday, data: array<string, mixed>}>,
     *     delete: array<int, Holiday>
     * }|JsonResponse
     */
    private function buildImportPlan(Request $request): array|JsonResponse
    {
        $request->validate([
            'selectedSubdivisions' => ['required', 'array', 'min:1'],
            'selectedSubdivisions.*.id' => ['required', 'integer', 'exists:subdivisions,id'],
            'public_holidays' => ['nullable', 'boolean'],
            'school_holidays' => ['nullable', 'boolean'],
            'color' => ['nullable', 'string', new HexColorRule()],
        ]);

        if (!$request->boolean('public_holidays') && !$request->boolean('school_holidays')) {
            throw ValidationException::withMessages([
                'public_holidays' => __('Select public holidays, school vacations or both.'),
            ]);
        }

        $selectedSubdivisions = $request->collect('selectedSubdivisions');

        try {
            $responses = $this->holidayService->getHolidaysFromAPI(
                selectedSubdivisions: $selectedSubdivisions,
                publicHolidays: $request->boolean('public_holidays'),
                schoolHolidays: $request->boolean('school_holidays')
            );
        } catch (RuntimeException | ConnectionException $exception) {
            report($exception);

            return response()->json([
                'message' => __('The holiday interface could not be reached. Nothing was changed.'),
            ], Response::HTTP_BAD_GATEWAY);
        }

        return $this->holidayService->planImport(
            $this->holidayService->mergeHolidays(
                responses: $responses,
                selectedSubdivisions: $selectedSubdivisions,
            )
        );
    }
}
