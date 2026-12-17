/**
 * Rechenkern für das Verschieben von Terminen per Drag & Drop in der Tagesansicht.
 * Reines JS-Modul (tests/Frontend/dailyViewDrag.test.js).
 */

export const DRAG_SNAP_MINUTES = 15;
export const DRAG_THRESHOLD_PX = 5;

const pad = (value) => String(value).padStart(2, '0');

/** Minuten seit Mitternacht aus "HH:MM", ISO-Datum oder "Y-m-d H:i[:s]". */
export function clockMinutes(value) {
    const match = String(value ?? '').match(/(\d{1,2}):(\d{2})/);
    return match ? parseInt(match[1], 10) * 60 + parseInt(match[2], 10) : 0;
}

/** Kalendertag "Y-m-d" aus ISO-Datum oder "Y-m-d H:i". */
export function dayOf(value) {
    const match = String(value ?? '').match(/(\d{4}-\d{2}-\d{2})/);
    return match ? match[1] : null;
}

/**
 * Per Drag & Drop wandern nur Termine innerhalb eines Tages: keine Schichten, keine ganztägigen und
 * keine mehrtägigen Termine.
 */
export function isDraggableEvent(event) {
    if (!event || event.isShift || event.allDay) return false;
    const startDay = dayOf(event.start);
    const endDay = dayOf(event.end);
    if (!startDay || startDay !== endDay) return false;

    return durationMinutes(event) > 0;
}

export function durationMinutes(event) {
    return clockMinutes(event.end) - clockMinutes(event.start);
}

/**
 * Neue Startzeit: Stunde der Zeile unter der Oberkante des gezogenen Termins plus Anteil innerhalb der
 * Zeile, auf das Raster gerundet und so begrenzt, dass der Termin am selben Tag endet.
 *
 * @param {{hour: number, offsetY: number, rowHeight: number, duration: number, step?: number}} input
 * @returns {number} Minuten seit Mitternacht
 */
export function droppedStartMinutes({ hour, offsetY, rowHeight, duration, step = DRAG_SNAP_MINUTES }) {
    const fraction = rowHeight > 0 ? Math.min(Math.max(offsetY / rowHeight, 0), 1) : 0;
    const raw = hour * 60 + fraction * 60;
    const snapped = Math.round(raw / step) * step;
    const latest = Math.floor((24 * 60 - duration) / step) * step;

    return Math.max(0, Math.min(snapped, latest));
}

export function formatClock(minutes) {
    return `${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}`;
}

/** "Y-m-d H:i" für den Server. */
export function formatStart(day, minutes) {
    return `${day} ${formatClock(minutes)}`;
}

/** Ändert das Ablegen überhaupt etwas? */
export function isSamePlace(event, { day, roomId, minutes }) {
    return dayOf(event.start) === day
        && Number(event.roomId ?? event.room_id) === Number(roomId)
        && clockMinutes(event.start) === minutes;
}

/** Tag "Y-m-d" um ganze Tage verschoben. */
export function shiftDay(day, days) {
    const [year, month, dayOfMonth] = String(day).split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, dayOfMonth + days));

    return `${date.getUTCFullYear()}-${pad(date.getUTCMonth() + 1)}-${pad(date.getUTCDate())}`;
}

/** Ganze Tage von "from" bis "to" (negativ, wenn "to" davor liegt). */
export function dayDistance(from, to) {
    const utc = (day) => {
        const [year, month, dayOfMonth] = String(day).split('-').map(Number);
        return Date.UTC(year, month - 1, dayOfMonth);
    };

    return Math.round((utc(to) - utc(from)) / 86400000);
}

/**
 * Aufgezogener Zeitraum für einen neuen Termin: beide Enden auf das Raster gerundet, mindestens ein
 * Rasterschritt lang, egal in welche Richtung gezogen wurde.
 *
 * @returns {{start: number, end: number}} Minuten seit Mitternacht
 */
export function drawnRange(fromMinutes, toMinutes, step = DRAG_SNAP_MINUTES) {
    const snap = (minutes) => Math.max(0, Math.min(24 * 60, Math.round(minutes / step) * step));
    let start = snap(Math.min(fromMinutes, toMinutes));
    let end = snap(Math.max(fromMinutes, toMinutes));
    if (end - start < step) {
        end = Math.min(24 * 60, start + step);
        start = end - step;
    }

    return { start, end };
}
