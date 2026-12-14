/**
 * Reine Logik der Eigenschaften-Liste in den Inventar-Einstellungen: Verwendung je Eigenschaft,
 * aktive Schalter, Suche und Filter. Ohne Vue, damit sie sich mit node:test prüfen lässt.
 */

/**
 * Die Schalter einer Eigenschaft in der Reihenfolge, in der die Liste sie als Marken zeigt.
 * `label` und `hint` sind Übersetzungsschlüssel.
 */
export const PROPERTY_FLAGS = [
    {
        field: 'is_required',
        label: 'Required everywhere',
        hint: 'Must be filled in for every article that has this property, in all categories.',
    },
    {
        field: 'is_filterable',
        label: 'Filterable',
        hint: 'Appears in the filter of the inventory overview and in the material set modal.',
    },
    {
        field: 'show_in_list',
        label: 'In article overview',
        hint: 'Shown with every article in the article overview.',
    },
    {
        field: 'across_articles',
        label: 'Cross-article',
        hint: 'One shared value for all detailed articles of an article.',
    },
    {
        field: 'individual_value',
        label: 'Individual value',
        hint: 'Not copied when duplicating and not changed via multi-edit, for example serial numbers.',
    },
    {
        field: 'show_in_shop',
        label: 'Show in the public shop',
        hint: 'Should this property be visible to customers on the article page of the public shop? Internal information should stay switched off.',
    },
    {
        field: 'shop_quick_filter',
        label: 'Quick filter in the public shop',
        hint: 'Shows the answers of this selection as buttons directly above the articles of the shop, for example the clothing size. It needs "Filterable" and "Show in the public shop".',
    },
]

export const activeFlags = (property) => PROPERTY_FLAGS.filter((flag) => Boolean(property?.[flag.field]))

/**
 * Namen der Kategorien und Unterkategorien, die eine Eigenschaft führen. Führt die Kategorie sie,
 * gilt sie für alle Unterkategorien: diese werden dann nicht einzeln genannt.
 *
 * @param {number} propertyId
 * @param {Array<{name: string, property_ids?: number[], subcategories?: Array<{name: string, property_ids?: number[]}>}>} tree
 * @returns {string[]}
 */
export const placesOf = (propertyId, tree) => {
    const names = []
    for (const category of tree ?? []) {
        if ((category.property_ids ?? []).includes(propertyId)) {
            names.push(category.name)
            continue
        }
        for (const sub of category.subcategories ?? []) {
            if ((sub.property_ids ?? []).includes(propertyId)) {
                names.push(category.name + ' › ' + sub.name)
            }
        }
    }
    return names
}

/**
 * Eine Zeile der Liste: die Eigenschaft mit allem, was die Zeile anzeigt.
 *
 * @returns {Array<{property: object, places: string[], articles: number, flags: object[], system: boolean}>}
 */
export const toRows = (properties, tree, valueUsage) => (properties ?? []).map((property) => ({
    property,
    places: placesOf(property.id, tree),
    articles: Number(valueUsage?.[property.id] ?? 0),
    flags: activeFlags(property),
    system: property.is_deletable === false || property.is_deletable === 0,
}))

export const usageCounts = (rows) => {
    const used = rows.filter((row) => row.places.length > 0).length
    return {all: rows.length, used, unused: rows.length - used}
}

const normalize = (text) => String(text ?? '').trim().toLowerCase()

/**
 * @param {Array} rows
 * @param {{query?: string, usage?: 'all'|'used'|'unused'}} filter
 */
export const filterRows = (rows, {query = '', usage = 'all'} = {}) => {
    const needle = normalize(query)
    return rows.filter((row) => {
        if (usage === 'used' && row.places.length === 0) {
            return false
        }
        if (usage === 'unused' && row.places.length > 0) {
            return false
        }
        if (needle === '') {
            return true
        }
        return normalize(row.property.name).includes(needle)
            || normalize(row.property.tooltip_text).includes(needle)
            || row.places.some((place) => normalize(place).includes(needle))
    })
}

/** Die Reihenfolge lässt sich nur an der ungefilterten Liste ändern: sonst fehlten Zeilen dazwischen */
export const isFiltered = ({query = '', usage = 'all'} = {}) => normalize(query) !== '' || usage !== 'all'

/** Eine neue Instanz bringt nur die Systemeigenschaften mit: dann zeigt die Seite den Einstieg */
export const onlySystemProperties = (rows) => rows.every((row) => row.system)
