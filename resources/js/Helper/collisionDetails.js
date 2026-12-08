/**
 * Anzeige der Konflikt-Details im Termin-Dialog (Termine, mit denen sich der neue Termin im Raum überschneidet).
 * Reines JS-Modul (tests/Frontend/collisionDetails.test.js).
 */

/**
 * @param {string|null|undefined} isoDate YYYY-MM-DD
 * @returns {string} TT.MM.JJJJ
 */
export function germanDate(isoDate) {
    const parts = String(isoDate ?? '').split('-')
    if (parts.length !== 3) return String(isoDate ?? '')
    return `${parts[2]}.${parts[1]}.${parts[0]}`
}

/**
 * Datum und Zeiten eines Konflikttermins, z. B. „12.01.2027, 10:00–12:00“ oder über Mitternacht
 * „12.01.2027, 22:00 – 13.01.2027, 02:00“. Ganztägige Termine zeigen nur das Datum mit Zusatz.
 *
 * @param {{start_date: string, end_date: string, start_time: string, end_time: string, all_day?: boolean}} collision
 * @param {string} allDayLabel übersetztes „Ganztägig“
 * @returns {string}
 */
export function formatCollisionPeriod(collision, allDayLabel = 'All day') {
    if (!collision) return ''
    const sameDay = collision.start_date === collision.end_date
    if (collision.all_day) {
        return sameDay
            ? `${germanDate(collision.start_date)} (${allDayLabel})`
            : `${germanDate(collision.start_date)} – ${germanDate(collision.end_date)} (${allDayLabel})`
    }
    if (sameDay) {
        return `${germanDate(collision.start_date)}, ${collision.start_time}–${collision.end_time}`
    }
    return `${germanDate(collision.start_date)}, ${collision.start_time} – ${germanDate(collision.end_date)}, ${collision.end_time}`
}

/**
 * Wie viele Konflikte nicht einzeln aufgeführt sind (Liste gekappt oder geplante Termine ohne Sichtrecht).
 *
 * @param {{events?: Array<unknown>, total?: number}|null|undefined} details
 * @returns {number}
 */
export function unlistedCollisionCount(details) {
    if (!details) return 0
    const listed = Array.isArray(details.events) ? details.events.length : 0
    return Math.max(0, (Number(details.total) || 0) - listed)
}

/**
 * Schlüssel einer Konflikt-Abfrage: ändert sich nichts daran, wird nicht neu geladen.
 *
 * @returns {string|null} null, wenn nichts zu laden ist (kein Raum, kein Konflikt, Zeitraum unvollständig)
 */
export function collisionDetailsKey(roomId, start, end, currentEventId, conflictCount) {
    if (!roomId || !start || !end || !(Number(conflictCount) > 0)) return null
    return [roomId, start, end, currentEventId ?? '', conflictCount].join('|')
}
