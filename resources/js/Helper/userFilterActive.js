// Felder eines user_filters-Eintrags, die keine Filter aus dem Filter-Fenster sind:
// Stammdaten, der Kalenderzeitraum und der Anzeige-Schalter "Freie Mitarbeitende zeigen" des Dienstplans.
// Letzterer steht standardmäßig auf "an" und hat seinen eigenen Schalter; er darf den Punkt am Filter-Symbol
// nicht dauerhaft einschalten.
const IGNORED_KEYS = [
    'start_date', 'end_date', 'created_at', 'updated_at', 'id', 'user_id', 'filter_type', 'show_freelancers',
]

/**
 * Ist in einem user_filters-Eintrag mindestens ein Filter gesetzt? Gespeicherte Filter-Vorlagen zählen nicht,
 * nur was gerade angewendet ist.
 *
 * @param {Object|null|undefined} userFilters
 * @returns {boolean}
 */
export function hasActiveUserFilter(userFilters) {
    return Object.entries(userFilters ?? {}).some(([key, value]) => {
        if (IGNORED_KEYS.includes(key)) return false
        if (Array.isArray(value)) return value.length > 0
        // Boolesche Filter (z. B. show_only_users_with_open_violations): nur "an" zählt als aktiv
        if (typeof value === 'boolean' || value === 0 || value === 1) return !!value
        return value !== null && value !== undefined && value !== ''
    })
}
