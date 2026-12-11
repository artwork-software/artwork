/**
 * Gemeinsame Listenlogik der Einstellungsseiten.
 */

/** Vergleichsform eines Namens: ohne Leerzeichen am Rand, ohne Rücksicht auf Groß- und Kleinschreibung */
export function normalizeName(name) {
    return String(name ?? '').trim().toLocaleLowerCase()
}

/** Steht der Name schon in der Liste der übrigen Namen? */
export function isDuplicateName(otherNames, name) {
    const wanted = normalizeName(name)
    if (wanted === '') return false
    return otherNames.some((other) => normalizeName(other) === wanted)
}

/** Namen aller Einträge außer dem bearbeiteten */
export function namesExcept(items, ignoreId = null, field = 'name') {
    return items.filter((item) => item.id !== ignoreId).map((item) => item[field])
}

/** Einträge, deren Felder den Suchtext enthalten */
export function matchesQuery(items, query, fields = ['name']) {
    const needle = normalizeName(query)
    if (needle === '') return items
    return items.filter((item) => fields.some((field) => normalizeName(item[field]).includes(needle)))
}

/** Sortiert nach Name, Ziffernfolgen als Zahl ("Saal 2" vor "Saal 10") */
export function sortByName(items, field = 'name') {
    return [...items].sort((a, b) => String(a[field] ?? '').localeCompare(String(b[field] ?? ''), undefined, {
        numeric: true,
        sensitivity: 'base',
    }))
}
