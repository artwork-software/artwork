/**
 * Entwurfs-Logik des Kategorien-Editors: reine Funktionen ohne Vue, damit sie sich einzeln testen lassen.
 *
 * Ein Entwurf hält je Zuordnung nur { id, defaultValue, isRequired }. Name, Typ und Auswahlwerte kommen
 * aus dem Eigenschaften-Katalog, damit eine umbenannte oder neu angelegte Eigenschaft sofort stimmt.
 */

let uidCounter = 0

/** Stabiler Schlüssel für Unterkategorien, auch für noch nicht gespeicherte (id = null) */
export const nextUid = () => `sub-${++uidCounter}`

const NUMERIC_ID_TYPES = ['room', 'manufacturer']

/** Länge der Namensspalten von Kategorie und Unterkategorie */
export const NAME_MAX_LENGTH = 55

const byPosition = (a, b) => (Number(a.pivot?.position ?? 0) - Number(b.pivot?.position ?? 0))

const isTruthyFlag = (value) => value === true || value === 1 || value === '1' || value === 'true'

/** Eigenschaft mit Pivot (vom Server) → Zuordnung im Entwurf */
export function toDraftProperty(property) {
    let defaultValue = property.pivot?.value ?? ''
    if (property.type === 'checkbox') {
        defaultValue = isTruthyFlag(defaultValue)
    } else if (NUMERIC_ID_TYPES.includes(property.type) && defaultValue !== '' && !Number.isNaN(Number(defaultValue))) {
        defaultValue = Number(defaultValue)
    }

    return {
        id: property.id,
        defaultValue,
        isRequired: isTruthyFlag(property.pivot?.is_required),
    }
}

export function newDraftProperty(property) {
    return {
        id: property.id,
        defaultValue: property.type === 'checkbox' ? false : '',
        isRequired: false,
    }
}

export function emptyDraft() {
    return {id: null, name: '', show_in_shop: false, properties: [], subcategories: []}
}

export function emptySubCategory() {
    return {uid: nextUid(), id: null, name: '', properties: []}
}

/**
 * Kategorie (vom Server) → Entwurf.
 *
 * Altbestand führt manche Eigenschaft in Kategorie und Unterkategorie zugleich. Die Kategorie gilt ohnehin
 * für alle Unterkategorien, der zweite Eintrag wäre ein doppeltes Feld: er entfällt im Entwurf.
 */
export function toDraft(category) {
    const categoryIds = new Set((category.properties ?? []).map((property) => property.id))

    return {
        id: category.id,
        name: category.name ?? '',
        show_in_shop: Boolean(category.show_in_shop),
        properties: [...(category.properties ?? [])].sort(byPosition).map(toDraftProperty),
        subcategories: (category.subcategories ?? []).map((sub) => ({
            uid: nextUid(),
            id: sub.id,
            name: sub.name ?? '',
            properties: [...(sub.properties ?? [])]
                .filter((property) => !categoryIds.has(property.id))
                .sort(byPosition)
                .map(toDraftProperty),
        })),
    }
}

const serializeDefault = (value) => {
    if (value === true || value === false) {
        return value ? 'true' : 'false'
    }
    if (value === null || value === undefined || typeof value === 'object') {
        return ''
    }
    return String(value)
}

const payloadProperty = (property) => ({
    id: property.id,
    defaultValue: serializeDefault(property.defaultValue),
    isRequired: Boolean(property.isRequired),
})

/** Entwurf → Request-Daten. Dieselbe Form dient als Vergleichsbasis für „ungespeichert“. */
export function draftPayload(draft) {
    return {
        id: draft.id,
        name: String(draft.name ?? '').trim(),
        show_in_shop: Boolean(draft.show_in_shop),
        properties: (draft.properties ?? []).map(payloadProperty),
        subcategories: (draft.subcategories ?? []).map((sub) => ({
            id: sub.id ?? null,
            name: String(sub.name ?? '').trim(),
            properties: (sub.properties ?? []).map(payloadProperty),
        })),
    }
}

export const draftFingerprint = (draft) => JSON.stringify(draftPayload(draft))

/** Was dem Speichern im Weg steht: 'name', 'sub-name' (leer), 'sub-duplicate' (doppelter Name), 'name-length' */
export function draftProblems(draft) {
    const problems = []
    if (String(draft.name ?? '').trim() === '') {
        problems.push('name')
    }
    const names = (draft.subcategories ?? []).map((sub) => String(sub.name ?? '').trim().toLowerCase())
    if (names.some((name) => name === '')) {
        problems.push('sub-name')
    }
    if (new Set(names.filter(Boolean)).size !== names.filter(Boolean).length) {
        problems.push('sub-duplicate')
    }
    if ([draft.name, ...(draft.subcategories ?? []).map((sub) => sub.name)]
        .some((name) => String(name ?? '').trim().length > NAME_MAX_LENGTH)) {
        problems.push('name-length')
    }
    return problems
}

/**
 * Eigenschaften, die in jeder Unterkategorie stehen (ab zwei Unterkategorien): Kandidaten dafür,
 * einmal in der Kategorie statt in jeder Unterkategorie geführt zu werden.
 */
export function promotionCandidates(draft) {
    const subs = draft.subcategories ?? []
    if (subs.length < 2) {
        return []
    }
    const [first, ...rest] = subs
    return first.properties
        .map((property) => property.id)
        .filter((id) => rest.every((sub) => sub.properties.some((property) => property.id === id)))
}

/**
 * Hebt eine Eigenschaft aus den Unterkategorien in die Kategorie. Es gelten die Einstellungen (Standardwert,
 * Pflicht) aus preferredSub, sonst die der ersten Fundstelle.
 */
export function promoteProperty(draft, propertyId, preferredSub = null) {
    if (draft.properties.some((property) => property.id === propertyId)) {
        return
    }
    const preferred = preferredSub?.properties?.find((property) => property.id === propertyId)
    let moved = preferred ? {...preferred} : null
    for (const sub of draft.subcategories) {
        const found = sub.properties.find((property) => property.id === propertyId)
        if (found && !moved) {
            moved = {...found}
        }
        sub.properties = sub.properties.filter((property) => property.id !== propertyId)
    }
    if (moved) {
        draft.properties.push(moved)
    }
}

/** Zähler-Liste vom Server → Map „Kategorie:Unterkategorie:Eigenschaft“ → Artikel mit Wert */
export function buildValueCountMap(valueCounts) {
    const map = new Map()
    for (const row of valueCounts ?? []) {
        map.set(`${row.category_id}:${row.sub_category_id ?? 0}:${row.property_id}`, Number(row.articles) || 0)
    }
    return map
}

const hasDefault = (property) => {
    const value = serializeDefault(property?.defaultValue)
    return value !== '' && value !== 'false'
}

/**
 * Folgen des Entwurfs für die vorhandenen Artikel, verglichen mit dem gespeicherten Stand.
 *
 * @param {object|null} original Kategorie vom Server (null = neue Kategorie)
 * @param {object} draft
 * @param {Map<string, number>} countMap siehe buildValueCountMap
 * @param {Map<number, object>} catalog Eigenschaften nach ID
 * @param {{applyDefaults?: boolean}} options applyDefaults: neue Felder bekommen beim Speichern ihren Standardwert
 * @returns {{items: Array<object>, removedWithValues: number, canApplyDefaults: boolean}}
 */
export function computeImpact(original, draft, countMap, catalog, options = {}) {
    const result = {items: [], removedWithValues: 0, canApplyDefaults: false}
    if (!original?.id) {
        return result
    }

    // Der Standardwert wird nur in neu entstehende Felder geschrieben, nie bei individuellen Werten und Dateien
    const defaultApplies = (property) => hasDefault(property)
        && !catalog.get(property.id)?.individual_value
        && catalog.get(property.id)?.type !== 'file'
    /** Artikel, deren neues Feld beim Speichern gleich den Standardwert bekommt: „c:ID“ bzw. „s:Unterkategorie:ID“ */
    const filledByDefault = new Map()

    const idsOf = (properties) => new Set((properties ?? []).map((property) => property.id))
    const filled = (subId, propertyId) => countMap.get(`${original.id}:${subId ?? 0}:${propertyId}`) ?? 0
    const nameOf = (propertyId) => catalog.get(propertyId)?.name ?? `#${propertyId}`
    // Hochgeladene Dateien bleiben immer am Artikel: sie zählen nicht zu den Werten, die sich mitlöschen lassen
    const isFile = (propertyId) => catalog.get(propertyId)?.type === 'file'

    const originalSubs = (original.subcategories ?? []).map((sub) => ({
        id: sub.id,
        name: sub.name,
        articles: Number(sub.articles_count ?? 0),
        ids: idsOf(sub.properties),
        required: new Set((sub.properties ?? []).filter((p) => isTruthyFlag(p.pivot?.is_required)).map((p) => p.id)),
    }))
    const totalArticles = Number(original.articles_count ?? 0)
    const originalCategoryIds = idsOf(original.properties)
    const originalCategoryRequired = new Set(
        (original.properties ?? []).filter((p) => isTruthyFlag(p.pivot?.is_required)).map((p) => p.id)
    )

    const draftCategoryIds = idsOf(draft.properties)
    const draftSubsById = new Map(
        (draft.subcategories ?? []).filter((sub) => sub.id).map((sub) => [sub.id, sub])
    )
    const filledInCategory = (propertyId) => filled(null, propertyId)
        + originalSubs.reduce((sum, sub) => sum + filled(sub.id, propertyId), 0)

    // Neu in der Kategorie (ggf. aus Unterkategorien hochgezogen)
    for (const property of draft.properties ?? []) {
        if (originalCategoryIds.has(property.id)) {
            continue
        }
        const had = originalSubs.filter((sub) => sub.ids.has(property.id))
        const articles = totalArticles - had.reduce((sum, sub) => sum + sub.articles, 0)
        if (articles <= 0) {
            continue
        }
        result.items.push({
            kind: had.length ? 'moved-up' : 'added',
            property: nameOf(property.id),
            scope: draft.name,
            articles,
        })
        if (defaultApplies(property)) {
            result.canApplyDefaults = true
            filledByDefault.set(`c:${property.id}`, articles)
        }
    }

    // Aus der Kategorie gestrichen (ggf. in Unterkategorien verschoben)
    for (const propertyId of originalCategoryIds) {
        if (draftCategoryIds.has(propertyId)) {
            continue
        }
        const keepers = originalSubs.filter(
            (sub) => draftSubsById.get(sub.id)?.properties.some((property) => property.id === propertyId)
        )
        const keeperIds = new Set(keepers.map((sub) => sub.id))
        const articles = totalArticles - keepers.reduce((sum, sub) => sum + sub.articles, 0)
        const withValue = filled(null, propertyId)
            + originalSubs.filter((sub) => !keeperIds.has(sub.id)).reduce((sum, sub) => sum + filled(sub.id, propertyId), 0)
        if (articles <= 0) {
            continue
        }
        result.items.push({
            kind: keepers.length ? 'moved-down' : 'removed',
            property: nameOf(propertyId),
            scope: draft.name,
            articles,
            withValue,
        })
        if (!isFile(propertyId)) {
            result.removedWithValues += withValue
        }
    }

    for (const sub of originalSubs) {
        const draftSub = draftSubsById.get(sub.id)

        if (!draftSub) {
            const lost = [...sub.ids].filter((propertyId) => !draftCategoryIds.has(propertyId))
            const withValue = lost
                .filter((propertyId) => !isFile(propertyId))
                .reduce((max, propertyId) => Math.max(max, filled(sub.id, propertyId)), 0)
            if (sub.articles > 0) {
                result.items.push({
                    kind: 'sub-deleted',
                    scope: sub.name,
                    articles: sub.articles,
                    properties: lost.length,
                    withValue,
                })
                result.removedWithValues += withValue
            }
            continue
        }

        if (sub.articles <= 0) {
            continue
        }

        for (const property of draftSub.properties) {
            // Aus der Kategorie hierher verschoben: steht schon oben als „moved-down“
            if (sub.ids.has(property.id) || originalCategoryIds.has(property.id)) {
                continue
            }
            result.items.push({
                kind: 'added',
                property: nameOf(property.id),
                scope: draftSub.name || sub.name,
                articles: sub.articles,
            })
            if (defaultApplies(property)) {
                result.canApplyDefaults = true
                filledByDefault.set(`s:${sub.id}:${property.id}`, sub.articles)
            }
        }

        for (const propertyId of sub.ids) {
            if (draftSub.properties.some((property) => property.id === propertyId) || draftCategoryIds.has(propertyId)) {
                continue
            }
            const withValue = filled(sub.id, propertyId)
            result.items.push({
                kind: 'removed',
                property: nameOf(propertyId),
                scope: draftSub.name || sub.name,
                articles: sub.articles,
                withValue,
            })
            if (!isFile(propertyId)) {
                result.removedWithValues += withValue
            }
        }
    }

    // Neu als Pflichtfeld gekennzeichnet: wie viele vorhandene Artikel haben dort noch nichts?
    const requiredItem = (property, scope, articles, withValue, wasRequired, key) => {
        if (!property.isRequired || wasRequired || catalog.get(property.id)?.is_required || articles <= 0) {
            return
        }
        const byDefault = options.applyDefaults ? (filledByDefault.get(key) ?? 0) : 0
        const missing = Math.max(0, articles - withValue - byDefault)
        if (missing > 0) {
            result.items.push({kind: 'required', property: nameOf(property.id), scope, missing})
        }
    }
    for (const property of draft.properties ?? []) {
        requiredItem(
            property,
            draft.name,
            totalArticles,
            filledInCategory(property.id),
            originalCategoryIds.has(property.id) && originalCategoryRequired.has(property.id),
            `c:${property.id}`
        )
    }
    for (const sub of originalSubs) {
        const draftSub = draftSubsById.get(sub.id)
        for (const property of draftSub?.properties ?? []) {
            requiredItem(
                property,
                draftSub.name || sub.name,
                sub.articles,
                filled(sub.id, property.id),
                sub.ids.has(property.id) && sub.required.has(property.id),
                `s:${sub.id}:${property.id}`
            )
        }
    }

    return result
}
