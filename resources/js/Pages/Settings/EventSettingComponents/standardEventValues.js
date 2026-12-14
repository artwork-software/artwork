/**
 * Standardwerte für neue Termine: Grenzen und Prüfung wie im Backend
 * (EventController::saveStandardEventValues).
 */

export const DURATION_MIN = 1
export const DURATION_MAX = 1440

const TIME_PATTERN = /^([01]\d|2[0-3]):[0-5]\d$/

/** "9:00" oder "09:00:00" werden zu "09:00"; alles andere bleibt, damit die Prüfung es meldet */
export function normalizeTime(value) {
    const text = String(value ?? '').trim()
    const match = text.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/)
    if (!match) return text
    return `${match[1].padStart(2, '0')}:${match[2]}`
}

/** Ausgangswerte des Formulars aus den geteilten Seiten-Props */
export function normalizeDefaults(props) {
    const minutes = Number(props?.event_time_length_minutes)
    return {
        event_time_length_minutes: Number.isInteger(minutes) && minutes > 0 ? minutes : 60,
        event_start_time: normalizeTime(props?.event_start_time) || '09:00',
        event_all_day_default: Boolean(props?.event_all_day_default),
    }
}

export function isValidDuration(value) {
    if (value === '' || value === null || value === undefined) return false
    const minutes = Number(value)
    return Number.isInteger(minutes) && minutes >= DURATION_MIN && minutes <= DURATION_MAX
}

export function isValidTime(value) {
    return TIME_PATTERN.test(String(value ?? ''))
}

/** Namen der Felder mit ungültigem Wert */
export function validateDefaults(data) {
    const invalid = []
    if (!isValidDuration(data?.event_time_length_minutes)) invalid.push('event_time_length_minutes')
    if (!isValidTime(data?.event_start_time)) invalid.push('event_start_time')
    return invalid
}
