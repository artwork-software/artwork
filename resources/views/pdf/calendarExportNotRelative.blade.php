<!doctype html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>{{ __('Calendar') }}</title>
    @php
        $scaleFactor = match(strtolower($paperSize ?? 'a4')) {
            'a3' => 1.4,
            'a5' => 0.85,
            'a6' => 0.7,
            default => 1.0, // a4
        };
        $scaleFactor *= 0.9; // globally reduce font sizes by ~10%
        $s = fn(float $base) => round($base * $scaleFactor, 1) . 'px';
    @endphp
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;
            font-size: {{ $s(8) }};
            color: #111;
            -webkit-font-smoothing: antialiased;
        }

        .page {
            page-break-after: always;
            padding: 16px;
        }
        .page:last-child { page-break-after: auto; }

        /* HEADER ------------------------------------------------------*/
        .header-table {
            width: 100%;
            margin-bottom: 10px;
            padding-bottom: 6px;
            font-size: {{ $s(8) }};
            line-height: 1.3;
            border: none;
            border-collapse: collapse;
        }

        .header-table td {
            vertical-align: top;
            padding: 0;
            border: none;
        }

        .header-left {
            width: 60%;
            font-size: {{ $s(8) }};
            color: #111;
        }

        .header-right {
            width: 40%;
            text-align: right;
            font-size: {{ $s(7) }};
            color: #71717a;
            line-height: 1.4;
        }

        .title {
            font-size: {{ $s(12) }};
            font-weight: 600;
            color: #0a0a0a;
            line-height: 1.3;
        }
        .subtitle {
            font-size: {{ $s(8) }};
            color: #52525b;
            margin-top: 2px;
            line-height: 1.4;
        }
        .chunk-info {
            font-size: {{ $s(7) }};
            color: #71717a;
            line-height: 1.4;
            margin-top: 2px;
        }

        /* TABLE ------------------------------------------------------*/
        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            border: 1px solid #404040;
            font-size: {{ $s(6) }};
            font-weight: 500;
        }

        th, td {
            word-wrap: break-word;
        }

        /* Spaltenüberschriften (Räume/Tage) größer für bessere Lesbarkeit */
        thead th {
            border-bottom: 1px solid #404040;
            border-right: 1px solid #404040;
            background: #f9fafb;
            vertical-align: top;
            word-wrap: break-word;
            font-size: {{ $s(9) }};
            font-weight: 500;
        }

        /* Kopfspalten */
        .th-room-head {
            font-weight: 500;
            font-size: {{ $s(9) }};
            line-height: 1.3;
            text-align: left;
            padding: 4px;
            color: #111827;
            border-right: 1px solid #404040;
        }

        .th-daygroup {
            text-align: center;
            color: #111827;
            border-right: 1px solid #404040;
            line-height: 1.3;
            padding: 4px 2px;
            font-weight: 500;
            font-size: {{ $s(9) }};
        }
        .th-daygroup-meta {
            font-weight: 500;
            font-size: {{ $s(8) }};
            line-height: 1.2;
            color: #4b5563;
        }

        /* Wochenendfärbung */
        .weekend-bg-top { background-color: #f4f4f5; }
        .weekend-bg-slot { background-color: #f4f4f5; }

        /* Zeitspalte leicht grau hinterlegen (ähnlich Wochenende) */
        .time-col-bg { background-color: #f4f4f5; }

        /* BODY ------------------------------------------------------*/
        tbody td {
            border-bottom: 1px solid #404040;
            border-right: 1px solid #404040;
            vertical-align: top;
            padding: 3px;
            word-wrap: break-word;
        }

        /* Raumspalte links */
        .td-room {
            padding: 2px;
            vertical-align: top;
        }

        .room-name-wrapper {
            line-height: 1.2;
            font-weight: 500;
            color: #000;
            font-size: {{ $s(6) }};
            word-break: break-word;
            max-height: 24px;
            overflow: hidden;
        }

        /* Slot/Zeitraum Spalte */
        .td-slot-label {
            font-size: {{ $s(6) }};
            line-height: 1.2;
            color: #4b5563;
            font-weight: 500;
            vertical-align: middle;
            text-align: center;
            padding: 1px;
            white-space: nowrap;
            min-height: 32px;
        }

        .slot-cell {
            vertical-align: top;
            font-size: {{ $s(6) }};
            line-height: 1.25;
            padding: 3px;
            word-wrap: break-word;
            min-height: 80px;
        }

        /* Innen-Wrapper in Slot-Zellen */
        .slot-inner {
            min-height: 64px;
        }

        /* Event Bubble ----------------------------------------------*/
        .event {
            border-radius: 3px;
            border-width: 0.5px;
            border-style: solid;
            margin-bottom: 2px;
            padding: 3px 4px;
            font-size: {{ $s(10) }};
            line-height: 1.3;
            font-weight: 500;
            display: block;
        }
        .event-headerline {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 2px;
            font-weight: 500;
            font-size: {{ $s(10) }};
            line-height: 1.3;
        }
        .event-left { flex: 1 1 auto; min-width: 0; word-break: break-word; color: #000000 !important; }
        .event-project {
            word-break: break-word;
            line-height: 1.2;
        }
        .event-abbr { font-weight: 600; }
        .event-time {
            flex: 0 0 auto;
            font-weight: 500;
            font-size: {{ $s(8) }};
            line-height: 1.2;
            word-wrap: break-word;
        }
    </style>
</head>
<body>

@php
    /**
     * Holt alle Events eines Raums an einem Tag.
     */
    function __getEventsForRoomAndDay($calendarLookup, $roomId, $dayDisplay) {
        return $calendarLookup[$roomId][$dayDisplay]['events'] ?? [];
    }

    /**
     * Rendert Events als Bubbles für einen Slot (morning|noon|evening).
     * Wenn ein Event über Zeitfenster geht, taucht es in mehreren Slots auf,
     * weil eventOverlapsSlot() für mehrere Slots true sein kann.
     */
    $renderEventsForSlot = function(array $events, string $dayDisplay, string $slot) use ($display) {
        foreach ($events as $event) {
            if (!\App\Http\Controllers\ExportPDFController::eventOverlapsSlot($event, $dayDisplay, $slot)) {
                continue;
            }

            $abbr      = $event->eventType?->abbreviation ?? '';
            // Farbe gemäß Anzeigeeinstellung (Terminart / Terminstatus / Hauptkategorie)
            $hexColor  = $display->resolveColor(
                $event->eventType ?? null,
                $event->eventStatus ?? null,
                (bool) ($event->project ?? null),
                $event->mainCategoryColor ?? null,
                '#000000'
            );
            $name      = $display->resolveEventName($event->eventName ?? null, $event->artistNames ?? null) ?? '';
            $extras    = $display->extraContentLines($event);
            $projectNm = $event->project->name ?? null;
            $allDay    = $event->allDay ?? false;

            // Zeiten vorbereiten
            $startCarbon = \Illuminate\Support\Carbon::parse($event->start)->timezone(config('app.timezone'));
            $endCarbon   = \Illuminate\Support\Carbon::parse($event->end)->timezone(config('app.timezone'));

            // Geht über mehrere Kalendertage?
            $isMultiDay = $startCarbon->toDateString() !== $endCarbon->toDateString();

            if ($allDay) {
                $timeString = __('All day');
            } else {
                $timeString = $startCarbon->format('H:i') . '–' . $endCarbon->format('H:i');
            }

            // Einlass (Instanz-Setting): nur am Starttag, Uhrzeit ohne Sekunden
            static $__admissionEnabled = null;
            if ($__admissionEnabled === null) {
                $__admissionEnabled = (bool) app(\App\Settings\EventSettings::class)->enable_admission;
            }
            $isStartDayCell = str_contains($dayDisplay, $startCarbon->format('d.m.Y'));
            $admissionSuffix = (
                $__admissionEnabled && $display->shows('show_event_admission')
                && !empty($event->admission_time) && (!$isMultiDay || $isStartDayCell)
            )
                ? ' · Einlass ' . substr((string) $event->admission_time, 0, 5)
                : '';

            // Farben: aufgehellte HEX-Farben statt rgba (vermeidet DomPDF-Rendering-Artefakte)
            $mixWithWhite = function(string $hex, float $t): string {
                $hex = ltrim($hex, '#');
                $r = hexdec(substr($hex, 0, 2));
                $g = hexdec(substr($hex, 2, 2));
                $b = hexdec(substr($hex, 4, 2));
                $r2 = (int) round($r + (255 - $r) * $t);
                $g2 = (int) round($g + (255 - $g) * $t);
                $b2 = (int) round($b + (255 - $b) * $t);
                return sprintf('#%02X%02X%02X', $r2, $g2, $b2);
            };
            $bgHex     = $mixWithWhite($hexColor, 0.85);
            $borderHex = $mixWithWhite($hexColor, 0.70);

            echo '<div class="event" style="background-color:'.$bgHex.';border-color:'.$borderHex.';color:#000;">';
            echo    '<div class="event-headerline">';

            // Linker Block (Name, Projekt)
            echo        '<div class="event-left">';
            if ($abbr) {
                echo '<span class="event-abbr">'.e($abbr).'</span>: ';
            }
            echo        e($name);
            if ($projectNm) {
                $projectText = mb_strlen($projectNm) > 50
                    ? mb_substr($projectNm, 0, 50) . '…'
                    : $projectNm;
                echo '<div class="event-project">'.e($projectText).'</div>';
            }
            // Zusatzzeilen gemäß Anzeigeeinstellungen
            foreach ($extras as $extraLine) {
                echo '<div class="event-project">'.e($extraLine).'</div>';
            }
            echo        '</div>';

            // Rechter Block (Zeit). Hier kommt das "!" bei mehrtägig
            echo        '<div class="event-time">';

            if ($isMultiDay) {
                echo '<span style="color:#dc2626;padding-right:2px;font-weight:600;">!</span>';

                $startHuman = $startCarbon->format('d.m. H:i');
                $endHuman   = $endCarbon->format('d.m. H:i');

                echo $display->shows('show_event_time')
                    ? e($startHuman).' – '.e($endHuman).e($admissionSuffix)
                    : e(ltrim($admissionSuffix, ' ·'));
            } else {
                echo $display->shows('show_event_time')
                    ? e($timeString.$admissionSuffix)
                    : e(ltrim($admissionSuffix, ' ·'));
            }

            echo        '</div>'; // .event-time
            echo    '</div>'; // .event-headerline
            echo '</div>'; // .event
        }
    };


    // Für Zeitraum im Kopf
    $allDaysFlat = collect($dayChunks ?? [])->flatten(1);
    $firstDay    = $allDaysFlat->first()['fullDay'] ?? null;
    $lastDay     = $allDaysFlat->last()['fullDay'] ?? null;

@endphp

@foreach($roomChunks as $roomChunkIndex => $roomChunkPage)
    @foreach($dayChunks as $dayChunkIndex => $daysPage)
        @php
            $currentPageNumber = ($roomChunkIndex * count($dayChunks)) + $dayChunkIndex + 1;
            $totalPages        = count($roomChunks) * count($dayChunks);

            $firstRoomName = optional($roomChunkPage->first())->name ?? '';
            $lastRoomName  = optional($roomChunkPage->last())->name ?? '';

            $firstDayOnPage = $daysPage[0]['fullDay'] ?? '';
            $lastDayOnPage  = $daysPage[count($daysPage)-1]['fullDay'] ?? '';
        @endphp

        <section class="page">
            {{-- HEADER --}}
            <table class="header-table" cellspacing="0" cellpadding="0">
                <tr>
                    <td class="header-left">
                        <div class="title">{{ $title ?? 'Raumbelegung' }}</div>
                        <div class="subtitle">
                            @if($firstDay && $lastDay)
                                {{ __('Time period') }}: {{ $firstDay }} – {{ $lastDay }}
                            @endif
                        </div>
                    </td>
                    <td class="header-right">
                        <div class="chunk-info">{{ __('Created by') }} {{ $created_by }}</div>
                        <div class="chunk-info">{{ __('Created on') }} {{ \Illuminate\Support\Carbon::now()->format('d.m.Y H:i') }}</div>
                    </td>
                </tr>
            </table>

            {{-- TABELLE --}}
            <table>
                    <thead>
                    <tr>
                                    {{-- Linke Kopfspalte: Raum --}}
                    <th class="th-room-head" style="text-align:center; vertical-align:middle; font-size:{{ $s(9) }}; font-weight:700;">
                        {{ __('Room') }}
                    </th>
                    {{-- Slot/Zeitraum Kopf --}}
                    <th class="th-room-head time-col-bg" style="padding: 1px; font-size: {{ $s(9) }}; font-weight: 700; line-height: 1.2; background-color:#f4f4f5; text-align:center; vertical-align:middle; white-space:nowrap;">
                        {{ __('Time') }}
                    </th>

                    {{-- Dann pro Tag EINE Spalte --}}
                    @php
                        $dayCount = count($daysPage);
                    @endphp
                    @foreach($daysPage as $dayInfo)
                        @php
                            $isWeekend = !empty($dayInfo['isWeekend']);
                        @endphp
                        <th class="th-daygroup {{ $isWeekend ? 'weekend-bg-top' : '' }}"
                            style="
                                {{ $isWeekend ? 'background-color:#f4f4f5;' : '' }}
                                font-size:{{ $s(9) }};
                                line-height:1.3;
                                font-weight:700;
                                padding:4px 2px;
                                text-align:center;
                            "
                        >
                            <div>{{ $dayInfo['dayString'] }} {{ $dayInfo['fullDay'] }}</div>
                            <div class="th-daygroup-meta">
                                KW {{ $dayInfo['weekNumber'] }}
                            </div>
                        </th>
                    @endforeach
                </tr>

                {{-- Tagesbemerkungen (optional): eine Zeile unter den Tages-Headern --}}
                @php
                    $pageHasRemarks = !empty($dayRemarks)
                        && collect($daysPage)->contains(fn ($d) => !empty($dayRemarks[$d['fullDay']] ?? null));
                @endphp
                @if($pageHasRemarks)
                    <tr>
                        <th colspan="2"
                            style="font-size:{{ $s(7) }}; font-weight:700; padding:2px 3px; text-align:right; vertical-align:top; background-color:#fef9ec; border-bottom:1px solid rgba(64,64,64,0.35);">
                            {{ __('Day remarks') }}
                        </th>
                        @foreach($daysPage as $dayInfo)
                            <td style="font-size:{{ $s(7) }}; line-height:1.25; padding:2px 3px; text-align:left; vertical-align:top; background-color:#fef9ec; border-bottom:1px solid rgba(64,64,64,0.35); word-wrap:break-word;">
                                {{ $dayRemarks[$dayInfo['fullDay']] ?? '' }}
                            </td>
                        @endforeach
                    </tr>
                @endif
                </thead>

                <tbody>
                @foreach($roomChunkPage as $room)
                    @php
                        $roomName = $room->name;
                    @endphp

                    {{-- Zeile 1: Morgens --}}
                    @php $hMorning = $rowHeights[$room->id]['morning'] ?? 20; @endphp
                    <tr>
                        {{-- Leerer Platzhalter für Morgens-Zeile --}}
                        <td class="td-room"
                            style="
                                text-align:center;
                                vertical-align:top;
                                border-right:1px solid #404040;
                                border-bottom:none;
                            "
                        >
                            &nbsp;
                        </td>

                        {{-- Slot-Label Morgens --}}
                        <td class="td-slot-label time-col-bg" style="background-color:#f4f4f5; min-height: {{ $hMorning }}px;">
                            {{ __('In the morning') }}
                        </td>

                        {{-- Für jeden Tag die Events Morgens --}}
                        @foreach($daysPage as $dayInfo)
                            @php
                                $fullDay   = $dayInfo['fullDay'] ?? '';
                                $isWeekend = !empty($dayInfo['isWeekend']);
                                $eventsForDay = __getEventsForRoomAndDay($calendarLookup ?? [], $room->id, $fullDay);
                            @endphp

                            @if(empty($eventsForDay))
                                <td class="slot-cell {{ $isWeekend ? 'weekend-bg-slot' : '' }}"
                                    style="{{ $isWeekend ? 'background-color:#f4f4f5;' : '' }}">
                                </td>
                            @else
                                <td class="slot-cell {{ $isWeekend ? 'weekend-bg-slot' : '' }}"
                                    style="{{ $isWeekend ? 'background-color:#f4f4f5;' : '' }}"
                                >
                                    <div class="slot-inner" style="min-height: {{ $hMorning }}px;">
                                        @php $renderEventsForSlot($eventsForDay, $fullDay, 'morning'); @endphp
                                    </div>
                                </td>
                            @endif
                        @endforeach
                    </tr>

                    {{-- Zeile 2: Nachmittag --}}
                    @php $hNoon = $rowHeights[$room->id]['noon'] ?? 20; @endphp
                    <tr>
                        {{-- Raumzelle für Nachmittag-Zeile mit Raumnamen (größer und dicker) --}}
                        <td class="td-room"
                            style="
                                font-size:{{ $s(9) }};
                                font-weight:700;
                                line-height:1.2;
                                word-break:break-word;
                                text-align:center;
                                vertical-align:middle;
                                border-right:1px solid #404040;
                                border-bottom:none;
                            "
                        >
                            {{ $roomName }}
                        </td>

                        <td class="td-slot-label time-col-bg" style="background-color:#f4f4f5; min-height: {{ $hNoon }}px;">
                            {{ __('At noon') }}
                        </td>

                        @foreach($daysPage as $dayInfo)
                            @php
                                $fullDay   = $dayInfo['fullDay'] ?? '';
                                $isWeekend = !empty($dayInfo['isWeekend']);
                                $eventsForDay = __getEventsForRoomAndDay($calendarLookup ?? [], $room->id, $fullDay);
                            @endphp

                            @if(empty($eventsForDay))
                                <td class="slot-cell {{ $isWeekend ? 'weekend-bg-slot' : '' }}"
                                    style="{{ $isWeekend ? 'background-color:#f4f4f5;' : '' }}">
                                </td>
                            @else
                                <td class="slot-cell {{ $isWeekend ? 'weekend-bg-slot' : '' }}"
                                    style="{{ $isWeekend ? 'background-color:#f4f4f5;' : '' }}"
                                >
                                    <div class="slot-inner" style="min-height: {{ $hNoon }}px;">
                                        @php $renderEventsForSlot($eventsForDay, $fullDay, 'noon'); @endphp
                                    </div>
                                </td>
                            @endif
                        @endforeach
                    </tr>

                    {{-- Zeile 3: Abends --}}
                    @php $hEvening = $rowHeights[$room->id]['evening'] ?? 20; @endphp
                    <tr>
                        {{-- Leerer Platzhalter für Abends-Zeile --}}
                        <td class="td-room"
                            style="
                                text-align:center;
                                vertical-align:top;
                                border-right:1px solid #404040;
                                border-bottom:1px solid #404040;
                            "
                        >
                            &nbsp;
                        </td>

                        <td class="td-slot-label time-col-bg" style="border-bottom:1px solid #404040; background-color:#f4f4f5; min-height: {{ $hEvening }}px;">
                            {{ __('In the evening') }}
                        </td>

                        @foreach($daysPage as $dayInfo)
                            @php
                                $fullDay   = $dayInfo['fullDay'] ?? '';
                                $isWeekend = !empty($dayInfo['isWeekend']);
                                $eventsForDay = __getEventsForRoomAndDay($calendarLookup ?? [], $room->id, $fullDay);
                            @endphp

                            @if(empty($eventsForDay))
                                <td class="slot-cell {{ $isWeekend ? 'weekend-bg-slot' : '' }}"
                                    style="{{ $isWeekend ? 'background-color:#f4f4f5;' : '' }} border-bottom:1px solid #404040;">
                                </td>
                            @else
                                <td class="slot-cell {{ $isWeekend ? 'weekend-bg-slot' : '' }}"
                                    style="{{ $isWeekend ? 'background-color:#f4f4f5;' : '' }} border-bottom:1px solid #404040;"
                                >
                                    <div class="slot-inner" style="min-height: {{ $hEvening }}px;">
                                        @php $renderEventsForSlot($eventsForDay, $fullDay, 'evening'); @endphp
                                    </div>
                                </td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endforeach
@endforeach

</body>
</html>
