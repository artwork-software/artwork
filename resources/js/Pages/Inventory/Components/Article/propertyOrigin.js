/**
 * Herkunft der Felder eines Artikels: Kategorie, Unterkategorie oder Altfeld.
 *
 * Reine Funktionen ohne Vue. Kategorie und Unterkategorie kommen mit ihren Eigenschaften samt Pivot
 * (`position`, `is_required`) vom Server; die Reihenfolge der Zuordnung gilt innerhalb der Gruppe.
 */

const isTruthyFlag = (value) => value === true || value === 1 || value === '1' || value === 'true'

const byPosition = (a, b) => (a.position - b.position) || (a.index - b.index)

/**
 * Jede Eigenschaft nur einmal, der erste Treffer bleibt. Altbestand führt manche Eigenschaft in Kategorie
 * und Unterkategorie zugleich: ohne das stünde das Feld doppelt im Artikel und würde doppelt gespeichert.
 *
 * @template {{id: number}} T
 * @param {Array<T>} properties
 * @returns {Array<T>}
 */
export function uniqueById(properties) {
    const seen = new Set()
    return (properties ?? []).filter((property) => {
        if (!property || seen.has(property.id)) {
            return false
        }
        seen.add(property.id)
        return true
    })
}

/**
 * Feldschema aus Kategorie und Unterkategorie: Eigenschafts-ID → Herkunft, Position, Pflicht je Zuordnung.
 * Steht eine Eigenschaft an beiden Stellen (Altbestand), gewinnt die Kategorie.
 *
 * @returns {Map<number, {origin: 'category'|'sub', position: number, index: number, required: boolean}>}
 */
export function schemaOf(category, subCategory) {
    const schema = new Map()
    const add = (properties, origin) => {
        (properties ?? []).forEach((property, index) => {
            if (property?.id == null || schema.has(property.id)) {
                return
            }
            schema.set(property.id, {
                origin,
                index,
                position: Number(property.pivot?.position ?? 0) || 0,
                required: isTruthyFlag(property.pivot?.is_required),
            })
        })
    }
    add(category?.properties, 'category')
    add(subCategory?.properties, 'sub')
    return schema
}

/**
 * Teilt die Felder eines Artikels nach Herkunft auf. Leere Gruppen entfallen.
 *
 * @param {Array<object>} properties Felder des Artikels (Objekte bleiben dieselben, damit v-model greift)
 * @param {object|null} category
 * @param {object|null} subCategory
 * @param {((a: object, b: object) => number)|null} legacyOrder Sortierung der Altfelder (z. B. globale Reihenfolge)
 * @returns {Array<{key: 'category'|'sub'|'legacy', name: string, items: Array<object>}>}
 */
export function groupPropertiesByOrigin(properties, category, subCategory, legacyOrder = null) {
    const schema = schemaOf(category, subCategory)
    const groups = {category: [], sub: [], legacy: []}

    for (const property of uniqueById(properties)) {
        groups[schema.get(property.id)?.origin ?? 'legacy'].push(property)
    }

    const bySchema = (a, b) => byPosition(schema.get(a.id), schema.get(b.id))
    groups.category.sort(bySchema)
    groups.sub.sort(bySchema)
    if (legacyOrder) {
        groups.legacy.sort(legacyOrder)
    }

    return [
        {key: 'category', name: category?.name ?? '', items: groups.category},
        {key: 'sub', name: subCategory?.name ?? '', items: groups.sub},
        {key: 'legacy', name: '', items: groups.legacy},
    ].filter((group) => group.items.length > 0)
}

/** Herkunft eines einzelnen Feldes: 'category', 'sub' oder 'legacy' */
export const originOf = (propertyId, category, subCategory) => schemaOf(category, subCategory).get(propertyId)?.origin ?? 'legacy'

/**
 * Pflichtfeld? Entweder überall (Eigenschaft selbst) oder nur in dieser Kategorie/Unterkategorie (Zuordnung).
 *
 * @param {number} propertyId
 * @param {boolean} requiredEverywhere
 * @param {Map} schema Ergebnis von schemaOf()
 */
export const isRequiredField = (propertyId, requiredEverywhere, schema) => Boolean(requiredEverywhere)
    || (schema.get(propertyId)?.required ?? false)

/**
 * Erkennt Altfelder im Artikelformular: Felder, die weder die Kategorie noch die Unterkategorie führt.
 * Fest eingebaute Eigenschaften (ohne `categoryProperty`) hängen an keiner Kategorie und sind nie Altfelder.
 *
 * @returns {(property: {id: number, categoryProperty?: boolean}) => boolean}
 */
export function legacyFieldCheck(category, subCategory) {
    const schema = schemaOf(category, subCategory)
    return (property) => Boolean(property?.categoryProperty) && !schema.has(property.id)
}

/**
 * Hängt an die neu aufgebauten Felder die eigenen Altfelder des Artikels bzw. Einzelstücks wieder an.
 * Beim Wechsel der Kategorie oder Unterkategorie baut das Formular die Felder aus dem Schema neu auf;
 * Altfelder gehören zu keinem Schema und gingen dabei verloren, beim Speichern samt ihrem Wert.
 *
 * @template {{id: number}} T
 * @param {Array<T>} rebuilt Felder laut neuem Schema
 * @param {Array<T>} current bisherige Felder dieses Artikels bzw. Einzelstücks
 * @param {((property: T) => boolean)|null} isLegacy Ergebnis von legacyFieldCheck() für den Stand vor dem Wechsel
 * @returns {Array<T>}
 */
export function withOwnLegacyFields(rebuilt, current, isLegacy) {
    if (!isLegacy) {
        return rebuilt
    }
    const rebuiltIds = new Set(rebuilt.map((property) => property.id))
    return [
        ...rebuilt,
        ...(current ?? []).filter((property) => isLegacy(property) && !rebuiltIds.has(property.id)),
    ]
}
