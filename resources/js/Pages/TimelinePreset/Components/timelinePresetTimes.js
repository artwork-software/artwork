/**
 * Anzeige der Zeiten einer Timeline-Vorlage.
 */

/**
 * "18:00 bis 19:30", "ab 18:00" oder "bis 19:30".
 *
 * @param {{start?: string|null, end?: string|null}} time
 * @param {{from: string, until: string}} words übersetzte Wörter für "ab" und "bis"
 */
export function formatPresetTime(time, words) {
    const start = time?.start || ''
    const end = time?.end || ''
    if (start && end) return `${start} ${words.until} ${end}`
    if (start) return `${words.from} ${start}`
    if (end) return `${words.until} ${end}`
    return ''
}

/** Zeiten in der Reihenfolge des Tages: nach Beginn, Einträge ohne Beginn nach ihrem Ende */
export function sortPresetTimes(times) {
    const sortKey = (time) => String(time?.start || time?.end || '')
    return [...(times ?? [])].sort((a, b) => sortKey(a).localeCompare(sortKey(b), undefined, {numeric: true}))
}
