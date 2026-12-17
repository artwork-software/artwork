/**
 * Logik des Reiters „Künstler*innenaufenthalte“ in den Projekt-Einstellungen.
 */

/** Übersetzungsschlüssel der Namensspalten */
export const NAME_COLUMN_LABELS = {
    name: 'Artist name',
    first_name: 'First name',
    last_name: 'Last name',
}

export const DEFAULT_NAME_COLUMNS = [
    {key: 'name', enabled: true},
    {key: 'first_name', enabled: false},
    {key: 'last_name', enabled: false},
]

/**
 * Formularstand aus den Seiten-Props. Die Namensspalten werden kopiert, damit das Formular die
 * Props nicht verändert.
 */
export function normalizeResidencySettings(props) {
    const columns = Array.isArray(props?.artistResidencyNameColumns) && props.artistResidencyNameColumns.length > 0
        ? props.artistResidencyNameColumns
        : DEFAULT_NAME_COLUMNS

    return {
        breakfast_deduction_per_day: props?.breakfastDeductionPerDay ?? 5.60,
        artist_residency_do_not_save_default: Boolean(props?.artistResidencyDoNotSaveDefault ?? false),
        artist_residency_daily_allowance_default: props?.artistResidencyDailyAllowanceDefault ?? 0,
        artist_residency_name_columns: columns.map((column) => ({key: column.key, enabled: Boolean(column.enabled)})),
        // Weitere Kontaktarten (Adressbücher), deren Personen sich einem Aufenthalt zuweisen lassen
        artist_residency_contact_type_ids: (props?.artistResidencyContactTypeIds ?? []).map(Number),
    }
}

function isAmount(value) {
    if (value === '' || value === null || value === undefined) return false
    const amount = Number(value)
    return Number.isFinite(amount) && amount >= 0
}

/** Felder, deren Betrag fehlt, keine Zahl ist oder unter 0 liegt */
export function invalidResidencyFields(data) {
    return ['breakfast_deduction_per_day', 'artist_residency_daily_allowance_default']
        .filter((field) => !isAmount(data?.[field]))
}

/** Nutzlast der Speicher-Route: Beträge als Zahlen */
export function residencyPayload(data) {
    return {
        ...data,
        breakfast_deduction_per_day: Number(data.breakfast_deduction_per_day),
        artist_residency_daily_allowance_default: Number(data.artist_residency_daily_allowance_default),
    }
}

/** Nimmt eine Id in die Liste auf oder entfernt sie; die Liste bleibt sortiert und ohne Doppelte */
export function toggleId(ids, id, enabled) {
    const without = (ids ?? []).map(Number).filter((candidate) => candidate !== Number(id))
    return (enabled ? [...without, Number(id)] : without).sort((a, b) => a - b)
}

/** Verschiebt einen Eintrag um eine Stelle; außerhalb der Liste bleibt die Reihenfolge, wie sie ist */
export function moveItem(items, index, direction) {
    const target = index + direction
    if (index < 0 || index >= items.length || target < 0 || target >= items.length) {
        return items
    }
    const reordered = [...items]
    ;[reordered[index], reordered[target]] = [reordered[target], reordered[index]]
    return reordered
}
