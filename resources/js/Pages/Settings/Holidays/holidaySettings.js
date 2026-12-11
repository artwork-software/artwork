/**
 * Listen- und Formularlogik der Einstellungsseite „Feiertage & Schulferien“.
 */

/** Spiegel von Holiday::TYPES mit Übersetzungsschlüssel und Chip-Variante */
export const HOLIDAY_TYPE_META = {
    public: {label: 'Statutory public holiday', variant: 'accent'},
    school: {label: 'School vacations', variant: 'neutral'},
    custom: {label: 'Custom entry', variant: 'warning'},
}

/** Übersetzungsschlüssel bekannter Länder; unbekannte Länder zeigen ihren Code */
export const COUNTRY_NAMES = {
    DE: 'Germany',
    CH: 'Switzerland',
    AT: 'Austria',
}

export function holidayTypeMeta(type) {
    return HOLIDAY_TYPE_META[type] ?? HOLIDAY_TYPE_META.custom
}

/** "2026-12-24" oder ISO-Zeitstempel → "24.12.2026"; leere oder unlesbare Werte → "" */
export function formatDate(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value ?? ''))
    if (!match) return ''
    return `${match[3]}.${match[2]}.${match[1]}`
}

/** Eintägig: ein Datum. Mehrtägig: "06.07.2026 bis 14.08.2026" (Trennwort kommt übersetzt) */
export function formatDateRange(holiday, separator = '–') {
    const start = formatDate(holiday?.date)
    const end = formatDate(holiday?.end_date)
    if (end === '' || end === start) return start
    return `${start} ${separator} ${end}`
}

function yearOf(value) {
    const match = /^(\d{4})-/.exec(String(value ?? ''))
    return match ? Number(match[1]) : null
}

/** Jahre, die ein Eintrag berührt (jährliche Einträge gelten für jedes Jahr und zählen hier nicht) */
export function yearsOfHoliday(holiday) {
    const start = yearOf(holiday?.date)
    if (start === null) return []
    const end = Math.max(yearOf(holiday?.end_date) ?? start, start)
    const years = []
    for (let year = start; year <= end; year++) years.push(year)
    return years
}

/** Aufsteigend sortierte Jahre aller nicht jährlichen Einträge */
export function holidayYears(holidays) {
    const years = new Set()
    holidays.filter((holiday) => !holiday.yearly).forEach((holiday) => {
        yearsOfHoliday(holiday).forEach((year) => years.add(year))
    })
    return [...years].sort((a, b) => a - b)
}

/** Vorauswahl des Jahresfilters: das laufende Jahr, wenn es Einträge hat, sonst alle */
export function defaultYear(holidays, currentYear) {
    return holidayYears(holidays).includes(currentYear) ? currentYear : 'all'
}

export function matchesYear(holiday, year) {
    if (year === 'all' || year === null || year === undefined) return true
    if (holiday.yearly) return true
    return yearsOfHoliday(holiday).includes(Number(year))
}

/** Einträge ohne Region gelten überall und passen deshalb zu jedem Regionsfilter */
export function matchesSubdivision(holiday, subdivisionId) {
    if (subdivisionId === 'all' || subdivisionId === null || subdivisionId === undefined) return true
    const subdivisions = holiday.subdivisions ?? []
    if (subdivisions.length === 0) return true
    return subdivisions.some((subdivision) => String(subdivision.id) === String(subdivisionId))
}

function normalize(text) {
    return String(text ?? '').trim().toLocaleLowerCase()
}

/** Suche in Name und Regionsnamen */
export function matchesSearch(holiday, query) {
    const needle = normalize(query)
    if (needle === '') return true
    if (normalize(holiday.name).includes(needle)) return true
    return (holiday.subdivisions ?? []).some((subdivision) => normalize(subdivision.name).includes(needle))
}

/**
 * @param {Array} holidays
 * @param {{query?: string, year?: number|'all', type?: string, subdivisionId?: number|'all'}} filters
 */
export function filterHolidays(holidays, filters = {}) {
    const {query = '', year = 'all', type = 'all', subdivisionId = 'all'} = filters
    return holidays.filter((holiday) => (type === 'all' || holiday.type === type)
        && matchesYear(holiday, year)
        && matchesSubdivision(holiday, subdivisionId)
        && matchesSearch(holiday, query))
}

export function isFiltered(filters = {}) {
    return normalize(filters.query) !== ''
        || (filters.year ?? 'all') !== 'all'
        || (filters.type ?? 'all') !== 'all'
        || (filters.subdivisionId ?? 'all') !== 'all'
}

/** Trefferzahl je Typ für die Filter-Knöpfe (ohne den Typfilter selbst) */
export function countByType(holidays, filters = {}) {
    const base = filterHolidays(holidays, {...filters, type: 'all'})
    const counts = {all: base.length}
    Object.keys(HOLIDAY_TYPE_META).forEach((type) => {
        counts[type] = base.filter((holiday) => holiday.type === type).length
    })
    return counts
}

/** Länder aus den geladenen Regionen, statt einer festen Liste: [{code, name}] */
export function countriesOf(subdivisions) {
    const codes = [...new Set(subdivisions.map((subdivision) => subdivision.country_code).filter(Boolean))]
    return codes.sort().map((code) => ({code, name: COUNTRY_NAMES[code] ?? code}))
}

/**
 * Vorauswahl des Landes im Import: Land der gespeicherten Regionen, sonst das Land der Instanz,
 * sonst das erste vorhandene Land.
 */
export function defaultCountry(subdivisions, selectedIds = [], instanceCountry = null) {
    const countries = countriesOf(subdivisions).map((country) => country.code)
    const selected = subdivisions.find((subdivision) => selectedIds.includes(subdivision.id))
    if (selected?.country_code) return selected.country_code
    const instance = String(instanceCountry ?? '').toUpperCase()
    if (countries.includes(instance)) return instance
    return countries[0] ?? null
}

export function subdivisionsOfCountry(subdivisions, countryCode) {
    return subdivisions.filter((subdivision) => subdivision.country_code === countryCode)
}

/** Bei mehreren Ländern steht das Land hinter dem Namen ("Bern (CH)" neben "Berlin (DE)") */
export function subdivisionLabel(subdivision, withCountry) {
    return withCountry && subdivision.country_code
        ? `${subdivision.name} (${subdivision.country_code})`
        : subdivision.name
}

/** Regionsnamen eines Eintrags als Text; leer = gilt überall */
export function regionNames(holiday) {
    return (holiday.subdivisions ?? []).map((subdivision) => subdivision.name).join(', ')
}

/**
 * Warum der Import noch nicht geprüft werden kann (Übersetzungsschlüssel) oder null.
 * Der Knopf bleibt damit gesperrt und nennt den Grund, statt ohne Rückmeldung nichts zu tun.
 */
export function importBlockedReason({selectedSubdivisions = [], publicHolidays = false, schoolHolidays = false}) {
    if (selectedSubdivisions.length === 0) return 'Select at least one region.'
    if (!publicHolidays && !schoolHolidays) return 'Select public holidays, school vacations or both.'
    return null
}

/** Feldfehler des Feiertagsformulars vor dem Absenden (Übersetzungsschlüssel je Feld) */
export function validateHolidayForm({name = '', date = '', end_date = ''}) {
    const errors = {}
    if (String(name).trim() === '') errors.name = 'Please enter a name.'
    if (!date) errors.date = 'Please select a date'
    if (date && end_date && String(end_date) < String(date)) {
        errors.end_date = 'The end date must not be before the start date.'
    }
    return errors
}

/** Sondertag-Haken einer Zeile: gerade umgeschalteter Wert vor dem geladenen Stand */
export function specialDayValue(holiday, overrides = {}) {
    return Object.prototype.hasOwnProperty.call(overrides, holiday.id)
        ? Boolean(overrides[holiday.id])
        : Boolean(holiday.treatAsSpecialDay)
}

/** Einträge, die eine Sammelaktion tatsächlich ändert: {id: neuerWert} */
export function bulkSpecialDayChanges(holidays, value, overrides = {}) {
    const changes = {}
    holidays.forEach((holiday) => {
        if (specialDayValue(holiday, overrides) !== value) changes[holiday.id] = value
    })
    return changes
}
