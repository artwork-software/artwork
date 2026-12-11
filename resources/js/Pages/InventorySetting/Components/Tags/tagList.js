/**
 * Listenlogik der Tag-Verwaltung im Inventar: Tags in ihre Gruppen einsortieren, suchen,
 * ungültige Einschränkungen erkennen und die Daten für das Verschieben per Ziehen bauen.
 */

const normalize = (value) => String(value ?? '').trim().toLocaleLowerCase()

const byPosition = (a, b) => (Number(a.position) || 0) - (Number(b.position) || 0)
    || String(a.name ?? '').localeCompare(String(b.name ?? ''), undefined, {numeric: true, sensitivity: 'base'})

/** Zahl der Personen und Abteilungen, die ein eingeschränktes Tag verwenden dürfen */
export function permittedCount(tag) {
    return (tag?.allowed_users?.length ?? 0) + (tag?.allowed_departments?.length ?? 0)
}

/** Eingeschränkt, aber niemand ist berechtigt: das Tag kann von niemandem verwendet werden */
export function isRestrictedWithoutPermitted(tag) {
    return Boolean(tag?.has_restricted_permissions) && permittedCount(tag) === 0
}

/** Dasselbe für den Dialog, bevor gespeichert wird */
export function restrictionIsIncomplete(restricted, users, departments) {
    return Boolean(restricted) && (users?.length ?? 0) + (departments?.length ?? 0) === 0
}

/**
 * Gruppen in ihrer Reihenfolge mit ihren Tags, dazu der Behälter der Tags ohne Gruppe (id null).
 * Tags, deren Gruppe es nicht mehr gibt, landen ebenfalls dort.
 */
export function buildContainers(groups, tags) {
    const containers = [...(groups ?? [])].sort(byPosition).map((group) => ({
        id: group.id,
        name: group.name,
        tags: [],
    }))
    const byId = new Map(containers.map((container) => [container.id, container]))
    const ungrouped = {id: null, name: '', tags: []}

    ;[...(tags ?? [])].sort(byPosition).forEach((tag) => {
        const container = byId.get(tag.inventory_tag_group_id) ?? ungrouped
        container.tags.push({...tag})
    })

    return {groups: containers, ungrouped}
}

/**
 * Tags eines Behälters, die zur Suche und zum Filter passen. Passt der Gruppenname zur Suche,
 * zählen alle Tags der Gruppe als Treffer.
 */
export function visibleTags(container, filter) {
    const needle = normalize(filter?.query)
    const groupMatches = needle !== '' && container.id !== null && normalize(container.name).includes(needle)

    return container.tags.filter((tag) => {
        if (filter?.kind === 'restricted' && !tag.has_restricted_permissions) return false
        if (filter?.kind === 'invalid' && !isRestrictedWithoutPermitted(tag)) return false
        return needle === '' || groupMatches || normalize(tag.name).includes(needle)
    })
}

export function isFiltered(filter) {
    return normalize(filter?.query) !== '' || (filter?.kind ?? 'all') !== 'all'
}

/** Zähler für die Filter-Knöpfe */
export function kindCounts(tags) {
    const list = tags ?? []
    return {
        all: list.length,
        restricted: list.filter((tag) => tag.has_restricted_permissions).length,
        invalid: list.filter(isRestrictedWithoutPermitted).length,
    }
}

/** Daten der Anfrage, wenn ein Tag in einem Behälter abgelegt wurde */
export function movePayload(tag, container) {
    return {
        tag_id: tag.id,
        inventory_tag_group_id: container.id,
        ordered_ids: container.tags.map((entry) => entry.id),
    }
}

/** Hat das Tag durch das Ziehen die Gruppe gewechselt? */
export function changesGroup(tag, container) {
    return (tag.inventory_tag_group_id ?? null) !== (container.id ?? null)
}
