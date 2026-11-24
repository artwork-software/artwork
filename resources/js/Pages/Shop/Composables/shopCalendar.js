/**
 * Reine Funktionen für den Verfügbarkeitskalender der Artikelseite (ohne Vue, testbar).
 */

const pad = (value) => String(value).padStart(2, '0')

/** "2026-12" + 1 → "2027-01" */
export function shiftMonth(month, offset) {
    const [year, monthNumber] = month.split('-').map(Number)
    const index = year * 12 + (monthNumber - 1) + offset
    return `${Math.floor(index / 12)}-${pad((index % 12) + 1)}`
}

/** Monat (Y-m) eines Datums (Y-m-d). */
export function monthOf(date) {
    return String(date).slice(0, 7)
}

/**
 * Tage eines Monats als Wochenzeilen, Montag zuerst. Leere Zellen vor dem Ersten und nach dem Letzten sind null.
 *
 * @param {Array<{date: string, available: number|null}>} days Tage des Monats in Reihenfolge
 */
export function calendarWeeks(days) {
    if (!days.length) {
        return []
    }
    const [year, month, day] = days[0].date.split('-').map(Number)
    // getUTCDay: 0 = Sonntag; Montag soll Spalte 0 sein
    const leading = (new Date(Date.UTC(year, month - 1, day)).getUTCDay() + 6) % 7
    const cells = [...Array(leading).fill(null), ...days]
    while (cells.length % 7 !== 0) {
        cells.push(null)
    }
    const weeks = []
    for (let index = 0; index < cells.length; index += 7) {
        weeks.push(cells.slice(index, index + 7))
    }
    return weeks
}

/**
 * Zustand eines Tages: 'past' (nicht wählbar), 'none' (nichts frei), 'partial' (ein Teil ist vergeben), 'free'.
 */
export function dayState(available, total) {
    if (available === null || available === undefined) {
        return 'past'
    }
    if (available <= 0) {
        return 'none'
    }
    return available < total ? 'partial' : 'free'
}

/**
 * Auswahl eines Zeitraums durch Antippen: der erste Tag setzt Beginn und Ende, der zweite (am selben Tag oder
 * später) das Ende. Ein Tag vor dem Beginn oder ein Tipp nach abgeschlossener Auswahl beginnt neu.
 *
 * @param {{start: string, end: string, awaitingEnd: boolean}} selection
 * @param {string} date angetippter Tag (Y-m-d)
 */
export function selectDay(selection, date) {
    if (selection.awaitingEnd && selection.start && date >= selection.start) {
        return { start: selection.start, end: date, awaitingEnd: false }
    }
    return { start: date, end: date, awaitingEnd: true }
}

/** Liegt der Tag im gewählten Zeitraum? */
export function isInRange(date, start, end) {
    return Boolean(start) && date >= start && date <= (end || start)
}
