/**
 * Listen- und Formularlogik der Seiten „Arbeitszeitmuster“ und „Verträge“ (Schicht-Einstellungen).
 * Reines JS-Modul ohne Vue-Abhängigkeit (tests/Frontend/shiftContractPatternSettings.test.js).
 */

export const WEEKDAYS = [
    {key: 'monday', label: 'Monday', short: 'Mon'},
    {key: 'tuesday', label: 'Tuesday', short: 'Tue'},
    {key: 'wednesday', label: 'Wednesday', short: 'Wed'},
    {key: 'thursday', label: 'Thursday', short: 'Thu'},
    {key: 'friday', label: 'Friday', short: 'Fri'},
    {key: 'saturday', label: 'Saturday', short: 'Sat'},
    {key: 'sunday', label: 'Sunday', short: 'Sun'},
]

/** Zeitwert auf „HH:MM“ kürzen („08:00:00“ aus dem Zeitfeld oder der Datenbank); leer bleibt leer */
export function toHourMinute(value) {
    const text = String(value ?? '').trim()
    const match = text.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/)
    if (!match) return text
    return `${match[1].padStart(2, '0')}:${match[2]}`
}

/** Gültige Tagessollzeit: leer (= 0 Stunden) oder HH:MM bis 23:59 */
export function isValidDailyTarget(value) {
    const text = toHourMinute(value)
    if (text === '') return true
    const match = text.match(/^(\d{2}):(\d{2})$/)
    return !!match && Number(match[1]) <= 23 && Number(match[2]) <= 59
}

/** Minuten einer Tagessollzeit, 0 für leere oder ungültige Werte */
export function dailyTargetMinutes(value) {
    const text = toHourMinute(value)
    if (text === '' || !isValidDailyTarget(text)) return 0
    const [hours, minutes] = text.split(':').map(Number)
    return hours * 60 + minutes
}

/** Wochensumme eines Musters als „HH:MM“ (kann über 24 Stunden liegen, z. B. „40:00“) */
export function weeklyTotal(pattern) {
    const minutes = WEEKDAYS.reduce((sum, day) => sum + dailyTargetMinutes(pattern?.[day.key]), 0)
    return `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}`
}

/** Wochentage mit Sollzeit über 0, für die Zusatzzeile der Liste */
export function workingDays(pattern) {
    return WEEKDAYS
        .filter((day) => dailyTargetMinutes(pattern?.[day.key]) > 0)
        .map((day) => ({...day, value: toHourMinute(pattern[day.key])}))
}

/** Wochentage mit ungültiger Eingabe (Schlüssel), für die Fehleranzeige vor dem Absenden */
export function invalidWeekdays(form) {
    return WEEKDAYS.filter((day) => !isValidDailyTarget(form?.[day.key])).map((day) => day.key)
}

/**
 * Ganzzahlige Pflichtfelder einer Vertragsvorlage mit ihrem Wertebereich (Spiegel der Serverprüfung
 * in StoreUserContractRequest).
 */
export const CONTRACT_NUMBER_LIMITS = {
    free_full_days_per_week: {min: 0, max: 7, required: true},
    free_half_days_per_week: {min: 0, max: 14, required: true},
    compensation_period: {min: 0, max: 3650, required: true},
    free_sundays_per_season: {min: 0, max: 366, required: true},
    days_off_first_26_weeks: {min: 0, max: 182, required: true, decimal: true},
    free_sundays_sat_mon_per_half: {min: 0, max: 366},
    free_sundays_and_saturdays_per_season: {min: 0, max: 366},
    free_sundays_per_calendar_year: {min: 0, max: 366},
    one_and_half_day_combinations: {min: 0, max: 366},
    annual_vacation_days: {min: 0, max: 366},
    overtime_compensation_period: {min: 1, max: 3650},
}

/**
 * Prüft die Zahlenfelder einer Vertragsvorlage. Rückgabe: Feld → 'required' | 'integer' | 'range'.
 * Leere optionale Felder sind erlaubt (der Server speichert 0 bzw. keine Frist).
 */
export function contractNumberErrors(form) {
    const errors = {}
    Object.entries(CONTRACT_NUMBER_LIMITS).forEach(([field, limit]) => {
        const raw = form?.[field]
        const empty = raw === null || raw === undefined || String(raw).trim() === ''
        if (empty) {
            if (limit.required) errors[field] = 'required'
            return
        }
        const value = Number(raw)
        if (!Number.isFinite(value) || (!limit.decimal && !Number.isInteger(value))) {
            errors[field] = 'integer'
            return
        }
        if (value < limit.min || value > limit.max) errors[field] = 'range'
    })
    return errors
}

/** Kurzfassung der Kernwerte einer Vertragsvorlage für die Zusatzzeile der Liste */
export function contractFacts(contract) {
    return [
        {key: 'Free Full Days Per Week', value: contract?.free_full_days_per_week ?? 0},
        {key: 'Free Half Days Per Week', value: contract?.free_half_days_per_week ?? 0},
        {key: 'Compensation Period (in days)', value: contract?.compensation_period ?? 0},
    ]
}
