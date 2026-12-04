<?php

namespace Artwork\Modules\AiAssistant\Support;

use Artwork\Modules\AiAssistant\DTOs\AiRefData;
use Artwork\Modules\AiAssistant\DTOs\AiShiftScopeData;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ausschnitt des Dienstplans, auf den sich ein KI-Werkzeug bezieht: Zeitraum (ganze Tage), optional
 * ein Raum und optional ein Projekt.
 *
 * Schichten sind eigenstaendig und haengen nicht an Terminen. „Die Schichten zu einer Vorstellung"
 * sind deshalb die Schichten im Raum des Termins an dessen Tagen, oder die Schichten des Projekts
 * an diesen Tagen. Gelesen werden nur eigenstaendige Schichten (`event_id IS NULL`), wie im
 * Dienstplan der Oberflaeche.
 */
final readonly class AiShiftScope
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public ?Room $room,
        public ?Project $project,
    ) {
    }

    /**
     * Unbekannter Raum oder unbekanntes Projekt → 404. Welche Schichten jemand sieht, regelt
     * `Shift::visibleFor()`; der Dienstplan zeigt deren Projektnamen ohnehin, deshalb wird beim
     * Projekt (wie in der Oberflaeche) nur verlangt, dass es existiert.
     */
    public static function resolve(
        User $user,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $roomId,
        ?int $projectId
    ): self {
        $room = $roomId === null ? null : Room::query()->visibleFor($user)->find($roomId);
        abort_if($roomId !== null && $room === null, Response::HTTP_NOT_FOUND);

        $project = $projectId === null ? null : Project::query()->find($projectId);
        abort_if($projectId !== null && $project === null, Response::HTTP_NOT_FOUND);

        return new self($from->startOfDay(), $to->endOfDay(), $room, $project);
    }

    /**
     * @param Builder<\Artwork\Modules\Shift\Models\Shift> $builder
     * @return Builder<\Artwork\Modules\Shift\Models\Shift>
     */
    public function apply(Builder $builder): Builder
    {
        return $builder
            ->whereNull('event_id')
            ->whereDate('start_date', '<=', $this->to->toDateString())
            ->whereRaw('COALESCE(end_date, start_date) >= ?', [$this->from->toDateString()])
            ->when($this->room !== null, fn (Builder $query) => $query->where('room_id', $this->room?->id))
            ->when(
                $this->project !== null,
                fn (Builder $query) => $query->where('project_id', $this->project?->id)
            );
    }

    public function toData(): AiShiftScopeData
    {
        return new AiShiftScopeData(
            from: $this->from->toDateString(),
            to: $this->to->toDateString(),
            room: $this->room === null ? null : AiRefData::make($this->room->id, $this->room->name),
            project: $this->project === null ? null : AiRefData::make($this->project->id, $this->project->name),
        );
    }
}
