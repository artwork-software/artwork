<?php

namespace Artwork\Modules\Event\Services;

use App\Settings\EventSettings;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\EventStatus;
use Artwork\Modules\Event\Repositories\EventStatusRepository;
use Artwork\Modules\User\Models\UserCalendarSettings;
use Artwork\Modules\User\Models\UserDailyViewCalendarSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

readonly class EventStatusService
{
    public function __construct(
        private EventStatusRepository $eventStatusRepository
    ) {
    }


    /**
     * Legt einen Status am Ende der Reihenfolge an. Der erste Status überhaupt wird immer Standard.
     *
     * @param array{name: string, color: string, default: bool} $data
     */
    public function create(array $data): EventStatus
    {
        return DB::transaction(function () use ($data): EventStatus {
            $data['default'] = (bool) $data['default'] || !$this->eventStatusRepository->hasDefaultStatus();
            if ($data['default']) {
                $this->eventStatusRepository->removeDefaultStatus();
            }

            $data['order'] = ((int) $this->eventStatusRepository->getNewModelQuery()->max('order')) + 1;

            $status = $this->eventStatusRepository->getNewModelInstance($data);
            $this->eventStatusRepository->save($status);

            return $status;
        });
    }

    /**
     * Der Standard wechselt nur, indem ein anderer Status Standard wird: abwählen allein geht nicht.
     *
     * @param array{name: string, color: string, default: bool} $data
     * @throws ValidationException
     */
    public function update(EventStatus $eventStatus, array $data): EventStatus
    {
        if (!$data['default'] && $eventStatus->default) {
            throw ValidationException::withMessages([
                'default' => __('There is always one default status. Set another status as default instead.'),
            ]);
        }

        return DB::transaction(function () use ($eventStatus, $data): EventStatus {
            if ($data['default']) {
                $this->eventStatusRepository->removeDefaultStatus();
            }

            $eventStatus->fill(Arr::only($data, ['name', 'color', 'default']));
            $this->eventStatusRepository->save($eventStatus);

            return $eventStatus;
        });
    }

    /**
     * Macht den Status zum einzigen Standardstatus.
     */
    public function setDefault(EventStatus $eventStatus): EventStatus
    {
        return DB::transaction(function () use ($eventStatus): EventStatus {
            $this->eventStatusRepository->removeDefaultStatus();
            $eventStatus->default = true;
            $this->eventStatusRepository->save($eventStatus);

            return $eventStatus;
        });
    }

    /**
     * Löscht einen Status und stellt seine Termine (auch die im Papierkorb) auf den Standardstatus um.
     * Gibt es keinen Standard (Altbestand), übernimmt der erste verbleibende Status.
     */
    public function deleteAndMoveEvents(EventStatus $eventStatus): void
    {
        $replacementStatusId = EventStatus::query()
            ->whereKeyNot($eventStatus->id)
            ->orderByDesc('default')
            ->orderBy('order')
            ->value('id');

        DB::transaction(function () use ($eventStatus, $replacementStatusId): void {
            // Auch Termine im Papierkorb umhängen, sonst blockiert der Fremdschlüssel das Löschen.
            // eachById: each() blättert per Offset und überspringt Termine,
            // weil die Schleife die Filterspalte ändert
            Event::withTrashed()
                ->where('event_status_id', $eventStatus->id)
                ->eachById(function (Event $event) use ($replacementStatusId): void {
                    $event->update(['event_status_id' => $replacementStatusId]);
                });
            $this->delete($eventStatus);
        });
    }

    public function updateSettings(Request $request): void
    {
        $settings = app(EventSettings::class);
        $settings->enable_status = $request->boolean('enable_status');
        $settings->save();

        if ($request->boolean('enable_status')) {
            // Standardstatus, sonst der erste: fest "1" scheiterte am Fremdschlüssel, wenn Status 1 gelöscht ist
            $statusIdForEventsWithoutStatus = EventStatus::query()
                ->orderByDesc('default')
                ->orderBy('order')
                ->value('id');

            if ($statusIdForEventsWithoutStatus !== null) {
                // eachById: each() blättert per Offset und überspringt Termine, weil die Schleife die Filterspalte ändert
                Event::whereNull('event_status_id')->eachById(function (Event $event) use (
                    $statusIdForEventsWithoutStatus
                ): void {
                    $event->update(['event_status_id' => $statusIdForEventsWithoutStatus]);
                });
            }
        } else {
            // Statusfarbe in allen Einstellungszeilen abschalten (Kalender und Planungskalender, je auch Tagesansicht)
            UserCalendarSettings::query()->update(['use_event_status_color' => false]);
            UserDailyViewCalendarSettings::query()->update(['use_event_status_color' => false]);
        }
    }

    public function delete(EventStatus $eventStatus): void
    {
        $this->eventStatusRepository->delete($eventStatus);
    }
}
