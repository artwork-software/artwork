/**
 * Listenlogik der Schicht-Einstellungen (Reihenfolge, Zeitangaben).
 */

/** Hat sich die Reihenfolge gegenüber dem Stand des Servers geändert? */
export function orderChanged(before, now) {
    const beforeIds = (before ?? []).map((item) => item.id)
    const nowIds = (now ?? []).map((item) => item.id)

    return beforeIds.length !== nowIds.length || beforeIds.some((id, index) => id !== nowIds[index])
}

/** Nutzlast für das Sortieren mit Positionsspalte: nur ID und Position ab 1 */
export function positionPayload(items) {
    return (items ?? []).map((item, index) => ({id: item.id, position: index + 1}))
}

/** IDs in Anzeigereihenfolge */
export function idsInOrder(items) {
    return (items ?? []).map((item) => item.id)
}

/**
 * Uhrzeit als HH:MM, auch aus HH:MM:SS oder einem ISO-Zeitstempel; ohne erkennbare Uhrzeit leer.
 *
 * @param {unknown} value
 * @returns {string}
 */
export function toHourMinute(value) {
    if (value === null || value === undefined) return ''
    let text = String(value).trim()
    const timeStart = text.indexOf('T')
    if (timeStart !== -1) text = text.slice(timeStart + 1)
    const match = text.match(/(\d{1,2}):(\d{2})/)

    return match ? `${match[1].padStart(2, '0')}:${match[2]}` : ''
}

/** „08:00 bis 16:00“ als kompakter Zeitraum; fehlt eine Seite, bleibt der Text leer */
export function timeRange(start, end) {
    const from = toHourMinute(start)
    const until = toHourMinute(end)

    return from && until ? `${from}–${until}` : ''
}

/**
 * Kennzahlen einer Vorlagengruppe: frühester Beginn bis spätestes Ende und die Gewerke ihrer Vorlagen.
 *
 * @param {{presets?: Array<{start_time?: string, end_time?: string, craft?: {name?: string, abbreviation?: string}}>}} group
 * @returns {{total: number, timeRange: string, crafts: string[]}}
 */
export function presetGroupSummary(group) {
    const presets = group?.presets ?? []
    const starts = presets.map((preset) => toHourMinute(preset?.start_time)).filter(Boolean).sort()
    const ends = presets.map((preset) => toHourMinute(preset?.end_time)).filter(Boolean).sort()
    const crafts = [...new Set(
        presets.map((preset) => preset?.craft?.abbreviation || preset?.craft?.name).filter(Boolean)
    )]

    return {
        total: presets.length,
        timeRange: starts.length > 0 && ends.length > 0 ? `${starts[0]}–${ends[ends.length - 1]}` : '',
        crafts,
    }
}

/**
 * Sortiert Schichtvorlagen nach Beginn oder Name.
 *
 * @param {Array<object>} presets
 * @param {'start_time'|'name'} sortBy
 * @returns {Array<object>}
 */
export function sortPresets(presets, sortBy) {
    const key = sortBy === 'name' ? (preset) => String(preset?.name ?? '') : (preset) => toHourMinute(preset?.start_time)

    return [...(presets ?? [])].sort((a, b) => key(a).localeCompare(key(b), undefined, {numeric: true, sensitivity: 'base'})
        || String(a?.name ?? '').localeCompare(String(b?.name ?? ''), undefined, {numeric: true, sensitivity: 'base'}))
}
