<?php

namespace Artwork\Modules\AppApi\Services;

use App\Settings\EventSettings;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\EventProperty;
use Artwork\Modules\Event\Models\SeriesEvents;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Ticketing\Exceptions\TicketingConnectionException;
use Artwork\Modules\Ticketing\Services\TicketingReleaseService;
use Artwork\Modules\User\Models\User;

/**
 * What the web event dialog shows of a date beyond the calendar tile: description, admission
 * (with the instance's admission field), status, properties, the series it belongs to, an open
 * room request and, for people who see its project, the ticket sales from Artwork-Tickets.
 */
class AppEventDetailsService
{
    private const FREQUENCIES = [
        SeriesEvents::FREQUENCY_DAILY => 'daily',
        SeriesEvents::FREQUENCY_WEEKLY => 'weekly',
        SeriesEvents::FREQUENCY_BIWEEKLY => 'biweekly',
        SeriesEvents::FREQUENCY_MONTHLY => 'monthly',
    ];

    public function __construct(
        private readonly EventSettings $eventSettings,
        private readonly TicketingReleaseService $releases,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function details(User $viewer, Event $event): array
    {
        $event->loadMissing([
            'eventStatus:id,name,color',
            'eventProperties:id,name,icon',
            'series',
            'ticketingRelease',
        ]);

        return [
            'description' => $event->description,
            'admission_time' => $this->eventSettings->enable_admission && $event->admission_time !== null
                ? substr((string) $event->admission_time, 0, 5)
                : null,
            'status' => $event->eventStatus === null ? null : [
                'id' => $event->eventStatus->id,
                'name' => $event->eventStatus->name,
                'color' => $event->eventStatus->color,
            ],
            'properties' => $event->eventProperties
                ->map(static fn (EventProperty $property): array => [
                    'id' => $property->id,
                    'name' => $property->name,
                    'icon' => $property->icon,
                ])
                ->values()
                ->all(),
            'series' => $event->is_series && $event->series instanceof SeriesEvents ? [
                // Like SeriesEventsService: an unknown frequency counts as weekly
                'frequency' => self::FREQUENCIES[(int) $event->series->frequency_id] ?? 'weekly',
                'end_date' => $event->series->end_date?->format('Y-m-d'),
                'occurrence_count' => $event->series->occurrence_count,
                'weekdays' => array_values(array_map('intval', $event->series->weekdays ?? [])),
            ] : null,
            'is_room_request' => $event->occupancy_option && !$event->is_planning,
            'ticket_sales' => $this->ticketSales($viewer, $event),
        ];
    }

    /**
     * Sold and places of a date on sale, for people who see its project (TicketingCalendarController).
     * Like the move confirmation (TicketingReleaseService::onSale), the numbers are an extra: without
     * Artwork-Tickets in reach the date shows without them.
     *
     * @return array{sold: int, capacity: int, cancelled: bool, checked_in: int}|null
     */
    private function ticketSales(User $viewer, Event $event): ?array
    {
        if (
            !$event->project instanceof Project
            || !$this->releases->isReleased($event)
            || $event->ticketingRelease?->tickets_date_id === null
            || !$viewer->can('view', $event->project)
        ) {
            return null;
        }

        try {
            return $this->releases->summaries(collect([$event]))[$event->id] ?? null;
        } catch (TicketingConnectionException) {
            return null;
        }
    }
}
