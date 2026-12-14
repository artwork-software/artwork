<?php

namespace Artwork\Modules\Shift\Services;

use Artwork\Modules\Shift\Models\ShiftPresetTimeline;
use Artwork\Modules\Shift\Repositories\ShiftPresetTimelineRepository;
use Illuminate\Support\Facades\DB;

readonly class ShiftPresetTimelineService
{
    public function __construct(private ShiftPresetTimelineRepository $shiftPresetTimelineRepository)
    {
    }

    public function createFromExistingPresetTimeline(
        int $shiftPresetId,
        ShiftPresetTimeline $shiftPresetTimeline
    ): ShiftPresetTimeline {
        $duplicatedShiftPresetTimeline = new ShiftPresetTimeline([
            'shift_preset_id' => $shiftPresetId,
            'start' => $shiftPresetTimeline->start,
            'end' => $shiftPresetTimeline->end,
            'description' => $shiftPresetTimeline->description,
        ]);
        $this->shiftPresetTimelineRepository->save($duplicatedShiftPresetTimeline);

        return $duplicatedShiftPresetTimeline;
    }

    /**
     * Kopie „Name (Kopie)“ mit allen Zeiten; der Name bleibt innerhalb der Spaltenlänge.
     */
    public function duplicate(ShiftPresetTimeline $shiftPresetTimeline): ShiftPresetTimeline
    {
        return DB::transaction(function () use ($shiftPresetTimeline): ShiftPresetTimeline {
            $suffixLength = mb_strlen(__(':name (copy)', ['name' => '']));
            $duplicatedShiftPresetTimeline = ShiftPresetTimeline::create([
                'name' => __(':name (copy)', [
                    'name' => mb_substr((string) $shiftPresetTimeline->name, 0, 255 - $suffixLength),
                ]),
            ]);

            $shiftPresetTimeline->times()->orderBy('id')->get()->each(
                function ($time) use ($duplicatedShiftPresetTimeline): void {
                    $duplicatedShiftPresetTimeline->times()->create([
                        'start' => $time->start,
                        'end' => $time->end,
                        'description' => $time->description,
                    ]);
                }
            );

            return $duplicatedShiftPresetTimeline;
        });
    }

    /**
     * Löscht die Vorlage mit ihren Zeiten: alles oder nichts.
     */
    public function delete(ShiftPresetTimeline $shiftPresetTimeline): void
    {
        DB::transaction(function () use ($shiftPresetTimeline): void {
            $shiftPresetTimeline->times()->each(function ($time): void {
                $time->delete();
            });

            $shiftPresetTimeline->delete();
        });
    }

    /**
     * Update the timeline preset and associated times.
     *
     * @param ShiftPresetTimeline $shiftPresetTimeline
     * @param array $data
     * @return ShiftPresetTimeline
     */
    public function updateTimelinePreset(ShiftPresetTimeline $shiftPresetTimeline, array $data): ShiftPresetTimeline
    {
        // Atomar: scheitert das Anlegen der neuen Zeiten, bleiben die alten erhalten
        DB::transaction(function () use ($shiftPresetTimeline, $data): void {
            $shiftPresetTimeline->update([
                'name' => $data['name'],
            ]);

            $shiftPresetTimeline->times()->each(function ($time): void {
                $time->delete();
            });

            $this->attachTimes($shiftPresetTimeline, $data['dataset']);
        });

        return $shiftPresetTimeline;
    }

    /**
     * Store a new timeline preset and associated times.
     *
     * @param array $data
     * @return ShiftPresetTimeline
     */
    public function storeTimelinePreset(array $data): ShiftPresetTimeline
    {
        $timelinePreset = ShiftPresetTimeline::create([
            'name' => $data['name'],
        ]);

        $this->attachTimes($timelinePreset, $data['dataset']);

        return $timelinePreset;
    }

    /**
     * Attach times to a timeline preset.
     *
     * @param ShiftPresetTimeline $timelinePreset
     * @param array $times
     * @return void
     */
    private function attachTimes(ShiftPresetTimeline $timelinePreset, array $times): void
    {
        foreach ($times as $time) {
            // Schlüssel sind optional (z. B. "ab 18:00" ohne Ende oder ohne Beschreibung)
            $timelinePreset->times()->create([
                'start' => $time['start'] ?? null,
                'end' => $time['end'] ?? null,
                'description' => $time['description'] ?? null,
            ]);
        }
    }
}
