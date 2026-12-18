/**
 * Ein Kontakt hat einen Haupttyp und beliebig viele weitere Typen. Seine Felder sind die Eigenschaften
 * aller dieser Typen zusammen.
 */

/** Haupttyp zuerst, dann die weiteren Typen. */
export function contactTypesOf(contact) {
    return [contact?.contact_type, ...(contact?.additional_types ?? [])].filter(Boolean)
}

/**
 * Eigenschaften aller Typen ohne Dopplungen, in der Reihenfolge Haupttyp → weitere Typen.
 * Pflichtfeld ist eine Eigenschaft, sobald einer der Typen sie verlangt.
 */
export function mergedTypeProperties(types) {
    const byId = new Map()
    for (const type of (types ?? []).filter(Boolean)) {
        for (const property of (type.properties ?? [])) {
            const known = byId.get(property.id)
            if (!known) {
                byId.set(property.id, { ...property, pivot: { ...(property.pivot ?? {}) } })
            } else if (property.pivot?.is_required) {
                known.pivot.is_required = true
            }
        }
    }
    return [...byId.values()]
}

/** Gefüllte Werte des Kontakts, deren Eigenschaft zu keinem der übrig bleibenden Typen gehört. */
export function lostPropertyValues(contact, remainingTypes) {
    const keptIds = new Set(mergedTypeProperties(remainingTypes).map((property) => property.id))
    return (contact?.property_values ?? [])
        .filter((value) => value.value !== null && String(value.value).trim() !== '' && !keptIds.has(value.crm_property_id))
        .map((value) => ({
            id: value.id,
            name: value.property?.name ?? `#${value.crm_property_id}`,
            propertyValue: value,
        }))
}
