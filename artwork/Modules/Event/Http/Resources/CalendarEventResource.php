<?php

namespace Artwork\Modules\Event\Http\Resources;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Project\Http\Resources\ProjectInCalendarResource;
use Artwork\Modules\Event\Http\Resources\SubEventResource;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Shift\Models\Shift;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Models\UserCalendarSettings;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

/** @mixin Event */
class CalendarEventResource extends JsonResource
{
    public function toArray($request): array
    {
        $projectId = $this->getAttribute('project_id');
        [$projectName, $projectArtists, $projectStateColor, $projectLeaders] = $projectId
            ? $this->aggregateProjectRelevantData()
            : [null, null, null, null];

        $creator   = $this->getAttribute('creator');
        $eventType = $this->getAttribute('event_type');
        $eventName = $this->getAttribute('eventName');
        $startTime = $this->getAttribute('start_time');

        return [
            'id'          => $this->getAttribute('id'),
            'description' => $this->getAttribute('description'),
            'projectId'   => $projectId,
            'projectArtists' => $projectArtists,
            'roomId'      => $this->getAttribute('room_id'),
            'roomName'    => $this->getAttribute('room')?->getAttribute('name'),
            // events.user_id wird beim Löschen der Person NULL → vorher 500 bei Absagen/Bearbeiten/Verlauf
            'created_by'  => $creator === null ? null : [
                'id'               => $creator->getAttribute('id'),
                'profile_photo_url' => $creator->getAttribute('profile_photo_url'),
                'deactivated_at' => User::deactivatedAtFor($creator),
                'first_name'       => $creator->getAttribute('first_name'),
                'last_name'        => $creator->getAttribute('last_name'),
            ],
            // Nur, was Termin-Dialog/Absage-Dialog lesen (project.id/.name) – vorher das volle Modell samt
            // geladener managerUsers (work_time_balance, auth_provider_id, Beschäftigungsdaten …)
            'project'     => $this->projectSummary(),
            'start'       => $startTime->utc()->toIso8601String(),
            'startTime'   => $startTime,
            'end'         => $this->getAttribute('end_time')->utc()->toIso8601String(),
            // TIME-Spalte ("HH:mm:ss") → "HH:mm"
            'admission_time' => $this->getAttribute('admission_time')
                ? substr($this->getAttribute('admission_time'), 0, 5)
                : null,
            'allDay'      => (bool)$this->getAttribute('allDay'),
            'is_series'   => (bool)$this->getAttribute('is_series'),
            'series'      => $this->aggregateSeriesEvents(),
            'option_string'    => $this->getAttribute('option_string'),
            'occupancy_option' => $this->getAttribute('occupancy_option'),
            'isPlanning'       => (bool) $this->getAttribute('is_planning'),
            'declinedRoomId'   => $this->getAttribute('declined_room_id'),
            // Herkunft aus einer Terminkette (Prozessbaukasten): Position 0 = Ausgangstermin
            'processRuleName'  => $this->getAttribute('process_rule_name'),
            'processChainId'   => $this->getAttribute('process_chain_id'),
            'processChainPosition' => $this->getAttribute('process_chain_position'),
            'alwaysEventName'  => $eventName,
            'eventName'        => $eventName,
            'title'            => $projectName ?: $eventName ?: $eventType->getAttribute('name'),
            'eventTypeId'      => $eventType->getAttribute('id'),
            'eventStatusId'    => $this->getAttribute('event_status_id'),
            'eventStatusColor' => $this->getAttribute('eventStatus')?->getAttribute('color'),
            'event_type_color' => $eventType->getAttribute('hex_code'),
            'eventTypeColorBackground' => $eventType->getAttribute('hex_code') . '33',
            'eventTypeName'    => $eventType->getAttribute('name'),
            'eventTypeAbbreviation' => $eventType->getAttribute('abbreviation'),
            'audience'         => $this->getAttribute('audience'),
            'isLoud'           => $this->getAttribute('is_loud'),
            'projectName'      => $projectName,
            'projectStateColor' => $projectStateColor,
            'projectLeaders'   => $projectLeaders,
            'subEvents'        => SubEventResource::collection($this->getAttribute('subEvents'))->resolve(),
            'shifts'           => $this->aggregateEventShifts($this->getAttribute('shifts')->all()),
            'start_hour'       => $this->getAttribute('start_hour') . ':00',
            'event_length_in_hours' => $this->getAttribute('event_length_in_hours'),
            'hours_to_next_day' => $this->getAttribute('hours_to_next_day'),
            'minutes_form_start_hour_to_start' => $this->getAttribute('minutes_form_start_hour_to_start'),
            'eventProperties'  => $this->getAttribute('eventProperties'),
            'status'           => $this->getAttribute('eventStatus'),
        ];
    }

    private function aggregateProjectRelevantData(): array
    {
        /** @var Project|null $project */
        $project = $this->getAttribute('project');
        if (!$project) {
            return [null, null, null, null];
        }

        $projectStateColor = $project->status?->getAttribute('color');

        return [
            $project->getAttribute('name'),
            // Freitext plus verknüpfte CRM-Künstler*innen
            $project->artistDisplayText(),
            $projectStateColor,
            $this->determineProjectLeaders($project->getAttribute('managerUsers')->all())
        ];
    }

    /**
     * Schlanke Projektangaben statt des Eloquent-Modells.
     *
     * @return array{id: int, name: string|null}|null
     */
    private function projectSummary(): ?array
    {
        $project = $this->getAttribute('project');
        if (!$project instanceof Project) {
            return null;
        }

        return [
            'id'   => $project->getAttribute('id'),
            'name' => $project->getAttribute('name'),
        ];
    }

    private function aggregateEventShifts(array $shifts): array
    {
        return array_map(function (Shift $shift): array {
            return [
                'id' => $shift->getAttribute('id'),
                'craft' => [
                    'id' => $shift->getAttribute('craft')->getAttribute('id'),
                    'name' => $shift->getAttribute('craft')->getAttribute('name'),
                    'abbreviation' => $shift->getAttribute('craft')->getAttribute('abbreviation'),
                ],
                'worker_count' => $shift->getAttribute('users')->count()
                    + $shift->getAttribute('freelancer')->count()
                    + $shift->getAttribute('serviceProvider')->count(),
                'max_worker_count' => (int)$shift->getAttribute('shiftsQualifications')->sum('value'),
            ];
        }, $shifts);
    }

    private function determineProjectLeaders(array $managerUsers): array
    {
        return count($managerUsers) > 0
            ? array_map(fn(User $u) => [
                'id'                => $u->getAttribute('id'),
                'profile_photo_url' => $u->getAttribute('profile_photo_url'),
                'deactivated_at' => User::deactivatedAtFor($u),
                'first_name'        => $u->getAttribute('first_name'),
                'last_name'         => $u->getAttribute('last_name'),
            ], $managerUsers)
            : [];
    }

    private function aggregateSeriesEvents(): array
    {
        $series = $this->getAttribute('series');
        if (!($series instanceof \Artwork\Modules\Event\Models\SeriesEvents)) {
            return [];
        }

        return $series->toDefinitionArray();
    }
}
