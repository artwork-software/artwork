<?php

namespace Artwork\Modules\Shift\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Shift\Http\Requests\StoreSingleShiftPresetRequest;
use Artwork\Modules\Shift\Http\Requests\UpdateSingleShiftPresetRequest;
use Artwork\Modules\Shift\Models\ShiftTimePreset;
use Artwork\Modules\Shift\Models\SingleShiftPreset;
use Artwork\Modules\Shift\Services\SingleShiftPresetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class SingleShiftPresetController extends Controller
{
    public function __construct(
        private readonly SingleShiftPresetService $service
    ) {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(): \Inertia\Response
    {
        $presets = SingleShiftPreset::with('shiftsQualifications')->get();
        $crafts = \Artwork\Modules\Craft\Models\Craft::all();
        $shiftQualifications = \Artwork\Modules\Shift\Models\ShiftQualification::all();
        return Inertia::render('Shift/SingleShiftPresetOverview', [
            'presets' => $presets,
            'crafts' => $crafts,
            'shiftQualifications' => $shiftQualifications,
            // Zeitvorlagen liegen im selben Reiter „Vorlagen“ (Ansicht ?tab=time-presets)
            'shiftTimePresets' => ShiftTimePreset::query()
                ->select(['id', 'name', 'start_time', 'end_time', 'break_time'])
                ->get(),
            // Anzahl Vorlagengruppen je Schichtvorlage für die Rückfrage beim Löschen
            'presetGroupCounts' => DB::table('shift_preset_group_assignments')
                ->selectRaw('single_shift_preset_id, COUNT(*) as group_count')
                ->groupBy('single_shift_preset_id')
                ->pluck('group_count', 'single_shift_preset_id'),
        ]);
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
    public function store(StoreSingleShiftPresetRequest $request): void
    {
        $preset = $this->service->createPreset($request->validated());
    }

    /**
     * Display the specified resource.
     */
    public function show(SingleShiftPreset $singleShiftPreset): void
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(SingleShiftPreset $singleShiftPreset): void
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateSingleShiftPresetRequest $request, SingleShiftPreset $singleShiftPreset): void
    {
        $preset = $this->service->updatePreset($singleShiftPreset, $request->validated());
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(SingleShiftPreset $singleShiftPreset): void
    {
        $success = $this->service->deletePreset($singleShiftPreset);
    }
}
