<?php

namespace Artwork\Modules\Event\Http\Requests;

use Artwork\Modules\Event\Models\Event;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class EventUpdateRequest extends EventStoreOrUpdateRequest
{
    /**
     * Event-Attribut => Request-Feld.
     */
    private const FIELDS = [
        'admission_time' => 'admissionTime',
        'room_id' => 'roomId',
        'declined_room_id' => 'declinedRoomId',
        'name' => 'title',
        'eventName' => 'eventName',
        'project_id_mandatory' => 'projectIdMandatory',
        'event_name_mandatory' => 'eventNameMandatory',
        'creating_project' => 'creatingProject',
        'description' => 'description',
        'audience' => 'audience',
        'is_loud' => 'isLoud',
        'project_id' => 'projectId',
        'event_type_id' => 'eventTypeId',
        'event_status_id' => 'eventStatusId',
        'is_series' => 'is_series',
        'frequency' => 'seriesFrequency',
        'seriesEnd' => 'seriesEndDate',
        'allSeriesEvents' => 'allSeriesEvents',
        'adminComment' => 'adminComment',
        'option_string' => 'optionString',
        'accept' => 'accept',
        'optionAccept' => 'optionAccept',
        'allDay' => 'allDay',
    ];

    /**
     * Retrieve data from the request.
     *
     * @param  string|null  $key
     * @param  mixed  $default
     * @return mixed
     */
    // phpcs:ignore SlevomatCodingStandard.TypeHints.ParameterTypeHint.MissingNativeTypeHint -- Signatur der Elternklasse erlaubt keinen Typ
    public function data($key = null, $default = null): mixed
    {
        $eventData = [
            'start_time' => Carbon::create($this->get('start'))->setTimezone(config('app.timezone')),
            'end_time' => Carbon::create($this->get('end'))->setTimezone(config('app.timezone')),
        ];

        // Nur übernehmen, was der Aufrufer mitschickt: Antwort-Dialog und „Termine ohne Raum“ senden
        // z. B. keinen Status, keinen Einlass und keine Eigenschaften – vorher wurden diese beim
        // Speichern auf null gesetzt bzw. geleert.
        foreach (self::FIELDS as $attribute => $input) {
            if ($this->has($input)) {
                $eventData[$attribute] = $this->get($input);
            }
        }
        if ($this->has('isOption')) {
            $eventData['occupancy_option'] = $this->booleanValue('isOption');
        }
        if ($this->has('event_properties')) {
            $eventData['event_properties'] = $this->input('event_properties');
        }

        if ($key === null) {
            return $eventData;
        }

        return $eventData[$key] ?? $default;
    }

    /**
     * Beschränkt die Anfrage auf Terminname, Termintyp und Uhrzeit (Recht „Name, Termintyp und Uhrzeit von
     * Terminen ändern“). Alle übrigen Felder werden verworfen und bleiben dadurch unverändert; das Datum von
     * Start und Ende muss dem gespeicherten entsprechen, bei ganztägigen Terminen bleibt auch die Uhrzeit.
     *
     * @throws ValidationException
     */
    public function restrictToBasics(Event $event): void
    {
        $timezone = config('app.timezone');
        $storedStart = Carbon::parse($event->start_time);
        $storedEnd = Carbon::parse($event->end_time);
        $requestedStart = Carbon::create($this->get('start'))->setTimezone($timezone);
        $requestedEnd = Carbon::create($this->get('end'))->setTimezone($timezone);

        if (!$requestedStart->isSameDay($storedStart) || !$requestedEnd->isSameDay($storedEnd)) {
            throw ValidationException::withMessages([
                'start' => __('With your permission you can change the time of this event, but not the date.'),
            ]);
        }

        if ($event->allDay) {
            $requestedStart = $storedStart;
            $requestedEnd = $storedEnd;
        }

        $basics = [
            'start' => $requestedStart->format('Y-m-d H:i:s'),
            'end' => $requestedEnd->format('Y-m-d H:i:s'),
            'eventTypeId' => $this->get('eventTypeId'),
            'seriesScope' => 'single',
        ];
        if ($this->has('eventName')) {
            $basics['eventName'] = $this->get('eventName');
        }

        // Alle Eingabequellen ersetzen: get() liest den Request-Bag und den Query-String, has()/input() den
        // JSON-Body. Bliebe eine davon stehen, kämen verworfene Felder (z. B. projectName, roomId) doch an.
        $this->query->replace([]);
        $this->request->replace($basics);
        $this->replace($basics);
    }
}
