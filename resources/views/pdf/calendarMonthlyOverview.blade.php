<!doctype html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    @php
        $scaleFactor = match(strtolower($paperSize ?? 'a3')) {
            'a3' => 1.0,
            'a4' => 0.75,
            'a5' => 0.6,
            'a6' => 0.5,
            default => 1.0,
        };
        $scaleFactor *= 0.9; // globally reduce font sizes by ~10%
        $s = fn(float $base) => round($base * $scaleFactor, 1) . 'px';
    @endphp
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        @page {
            margin: 5mm 8mm;
        }

        body {
            font-family: system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;
            font-size: {{ $s(7) }};
            color: #111;
            -webkit-font-smoothing: antialiased;
        }

        /* HEADER – only first page */
        .page-header {
            width: 100%;
            margin-bottom: 2px;
        }

        .page-header table {
            width: 100%;
            border: none;
            border-collapse: collapse;
        }

        .page-header table td {
            border: none;
            padding: 0;
            vertical-align: top;
        }

        .header-left {
            text-align: left;
            vertical-align: middle;
        }

        .header-title {
            font-size: {{ $s(18) }};
            font-weight: 700;
            color: #000000;
            display: inline;
        }

        .header-subtitle {
            font-size: {{ $s(11) }};
            color: #000000;
            display: inline;
            margin-left: 6px;
        }

        .header-center {
            text-align: center;
            vertical-align: middle;
        }

        .header-right {
            text-align: right;
            vertical-align: middle;
        }

        .header-right img {
            max-height: 32px;
            max-width: 140px;
        }

        /* TABLE */
        table.monthly {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            border: 1.5px solid #404040;
        }

        /* Fortlaufender Kalender: Kopfzeile wiederholt sich je Seite, Zeilen brechen nicht um */
        table.monthly thead { display: table-header-group; }
        table.monthly tr { page-break-inside: avoid; }

        table.monthly th,
        table.monthly td {
            border: 1px solid #404040;
            padding: 1px 2px;
            vertical-align: top;
            word-wrap: break-word;
            overflow: hidden;
        }

        table.monthly thead th {
            background: #f9fafb;
            font-weight: 600;
            text-align: center;
            padding: 2px 1px;
            border-bottom: 1.5px solid #404040;
            /* Raumnamen dürfen umbrechen, damit sie in der größeren Schrift nicht abgeschnitten werden */
            white-space: normal;
            font-size: {{ $s(10) }};
        }

        table.monthly thead th.corner {
            text-align: left;
            font-weight: 700;
            color: #0a0a0a;
            padding: 3px 4px;
        }

        table.monthly tbody td.day-label {
            font-weight: 700;
            font-size: {{ $s(12) }};
            white-space: nowrap;
            padding: 1px 3px;
            vertical-align: middle;
            width: 90px;
            min-width: 90px;
            max-width: 90px;
        }

        table.monthly tbody td.day-remark {
            width: 130px;
            font-size: {{ $s(9) }};
            line-height: 1.2;
            vertical-align: middle;
        }

        table.monthly tbody tr.month-row td {
            background: #e5e7eb;
            font-weight: 700;
            font-size: {{ $s(11) }};
            padding: 2px 4px;
        }

        .weekend-bg { background-color: #f4f4f5; }
        .weekday-bg { background-color: #ffffff; }

        /* EVENT BUBBLE */
        .evt {
            border-radius: 3px;
            border: 1px solid rgba(0,0,0,0.35);
            border-left-width: 3px;
            padding: 1px 2px;
            margin-bottom: 1px;
            overflow: hidden;
            line-height: 1.15;
        }

        .evt-line1 {
            font-size: {{ $s(10) }};
            font-weight: 400;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: #000000 !important;
        }

        .evt-line2 {
            font-size: {{ $s(10) }};
            font-weight: 400;
            overflow: hidden;
            color: #000000 !important;
            word-break: break-word;
            line-height: 1.2;
        }

        /* Nur Künstler:innen und Projektname sind fett */
        .evt-strong {
            font-weight: 800;
        }
    </style>
</head>
<body>

@php
    $__admissionEnabled = (bool) app(\App\Settings\EventSettings::class)->enable_admission;
@endphp

@php
    $showDayRemarks = (bool) ($showDayRemarks ?? false);
    $columnCount = count($rooms) + 1 + ($showDayRemarks ? 1 : 0);
@endphp

<div class="page-header">
    <table>
        <tr>
            <td class="header-left">
                <span class="header-title">{{ $title }}</span>
            </td>
            <td class="header-center">
                <span class="header-subtitle">{{ __('Created on :date by :name', ['date' => $created_date, 'name' => $created_by]) }}</span>
            </td>
            <td class="header-right">
                @if($bigLogoBase64)
                    <img src="{{ $bigLogoBase64 }}" alt="Logo" />
                @endif
            </td>
        </tr>
    </table>
</div>

<table class="monthly">
    <thead>
        <tr>
            <th class="corner" style="width: 90px; white-space: nowrap;">{{ __('Date') }}</th>
            @if($showDayRemarks)
                <th style="width: 130px;">{{ __('Day remarks') }}</th>
            @endif
            @foreach($rooms as $room)
                <th>{{ $room->name }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
                @foreach($days as $day)
                    @php
                        $bgClass = $day['isWeekend'] ? 'weekend-bg' : 'weekday-bg';
                    @endphp
                    @if(!empty($day['monthLabel']))
                        <tr class="month-row">
                            <td colspan="{{ $columnCount }}">{{ $day['monthLabel'] }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td class="day-label {{ $bgClass }}">{{ $day['display'] }}</td>
                        @if($showDayRemarks)
                            <td class="day-remark {{ $bgClass }}">{{ $dayRemarks[$day['fullDay']] ?? '' }}</td>
                        @endif
                        @foreach($rooms as $room)
                            @php
                                $events = $calendarLookup[$room->id][$day['fullDay']]['events'] ?? [];
                            @endphp
                            <td class="{{ $bgClass }}">
                                @foreach($events as $event)
                                    @php
                                        // Farbe gemäß Anzeigeeinstellung (Terminart / Terminstatus / Hauptkategorie)
                                        $hexColor = $display->resolveColor(
                                            $event->eventType ?? null,
                                            $event->eventStatus ?? null,
                                            (bool) ($event->project ?? null),
                                            $event->mainCategoryColor ?? null,
                                            '#111111'
                                        );

                                        $abbr = $event->eventType->abbreviation ?? '';
                                        $eventTypeName = $event->eventType->name ?? '';
                                        $projectName = $event->project->name ?? null;
                                        $eventName = $display->resolveEventName($event->eventName ?? null, $event->artistNames ?? null);
                                        $extraLines = $display->extraContentLines($event);

                                        $startFormatted = \Carbon\Carbon::parse($event->start)->format('H:i');
                                        $endFormatted = \Carbon\Carbon::parse($event->end)->format('H:i');

                                        // Einlass (Instanz-Setting + Anzeigeeinstellung)
                                        $admissionSuffix = (
                                            $__admissionEnabled && $display->shows('show_event_admission')
                                            && !empty($event->admission_time)
                                        )
                                            ? ' · Einlass ' . substr((string) $event->admission_time, 0, 5)
                                            : '';

                                        $r = hexdec(substr($hexColor, 1, 2));
                                        $g = hexdec(substr($hexColor, 3, 2));
                                        $b = hexdec(substr($hexColor, 5, 2));

                                        $bgR = (int)round($r * 0.14 + 255 * 0.86);
                                        $bgG = (int)round($g * 0.14 + 255 * 0.86);
                                        $bgB = (int)round($b * 0.14 + 255 * 0.86);
                                        $bgRGB = "rgb($bgR,$bgG,$bgB)";
                                        $borderRGB = "rgba($r,$g,$b,0.95)";
                                        $leftRGB = "rgba($r,$g,$b,1)";

                                        // Gleiche Kürzel/Namen (Terminart, Projekt/Termin) nur einmal ausgeben;
                                        // Uhrzeit nur mit eingeschalteter Exportoption
                                        $timePart = $display->shows('show_event_time')
                                            ? $startFormatted . '-' . $endFormatted . $admissionSuffix
                                            : ltrim($admissionSuffix, ' ·');
                                        $line1 = trim(
                                            $timePart . ' ' . implode(' ', $display->distinctParts([$abbr, $eventTypeName]))
                                        );

                                        // Künstler:innen vor Projektname (fett), Terminname normal
                                        $titleParts = $display->monthlyTitleParts($event);

                                        // Zusatzinfos gemäß Anzeigeeinstellungen (Status, Beschreibung, …);
                                        // Künstler:innen stehen bereits in der Titelzeile
                                        $line3 = implode(' · ', array_filter(
                                            $extraLines,
                                            static fn ($line) => $line !== ($event->artistNames ?? null)
                                        ));
                                    @endphp
                                    <div class="evt" style="background:{{ $bgRGB }}; border-color:{{ $borderRGB }}; border-left-color:{{ $leftRGB }};">
                                        <div class="evt-line1">
                                            {{ $line1 }}
                                        </div>
                                        @if($titleParts['strong'] !== '' || $titleParts['rest'] !== '')
                                            <div class="evt-line2">
                                                <span class="evt-strong">{{ $titleParts['strong'] }}</span>{{ $titleParts['strong'] !== '' && $titleParts['rest'] !== '' ? ', ' : '' }}{{ $titleParts['rest'] }}
                                            </div>
                                        @endif
                                        @if($line3)
                                            <div class="evt-line2">
                                                {{ $line3 }}
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </td>
                        @endforeach
                    </tr>
                @endforeach
    </tbody>
</table>

</body>
</html>
