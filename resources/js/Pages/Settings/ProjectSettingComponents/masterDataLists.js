/**
 * Stammdatenlisten der Projekt-Einstellungen: je Liste Texte (Übersetzungsschlüssel), Routen und
 * Besonderheiten. Die Reihenfolge ist die Reihenfolge der Karten auf der Seite.
 *
 * `usage`: worauf sich `usage_count` bezieht ('projects' oder 'contracts').
 * `noTrash`: Gelöschte Einträge landen nicht im Papierkorb (Verträge behalten den Text).
 * `planningFlag`: Die Liste hat das Kennzeichen „zählt als in Planung“ (nur Projektstatus).
 */
export const MASTER_DATA_LISTS = [
    {
        key: 'genres',
        prop: 'genres',
        title: 'Genres',
        singular: 'Genre',
        description: 'Define genres that projects can be assigned to later.',
        usage: 'projects',
        routes: {store: 'genres.store', update: 'genres.update', destroy: 'genres.destroy'},
    },
    {
        key: 'categories',
        prop: 'categories',
        title: 'Categories',
        singular: 'Category',
        description: 'Define categories that projects can be assigned to later.',
        usage: 'projects',
        routes: {store: 'categories.store', update: 'categories.update', destroy: 'categories.destroy'},
    },
    {
        key: 'sectors',
        prop: 'sectors',
        title: 'Sectors',
        singular: 'Sector',
        description: 'Define sectors that projects can be assigned to later.',
        usage: 'projects',
        routes: {store: 'sectors.store', update: 'sectors.update', destroy: 'sectors.destroy'},
    },
    {
        key: 'states',
        prop: 'states',
        title: 'Project Status',
        singular: 'Project status',
        description: 'Define project statuses to indicate the progress of a project. Users can then adjust their notifications based on these statuses.',
        usage: 'projects',
        planningFlag: true,
        routes: {store: 'state.store', update: 'state.update', destroy: 'state.delete'},
    },
    {
        key: 'contract-types',
        prop: 'contractTypes',
        title: 'Contract Types',
        singular: 'Contract type',
        description: 'Define contract types that can be assigned to contracts later.',
        usage: 'contracts',
        routes: {store: 'contract_types.store', update: 'contract_types.update', destroy: 'contract_types.delete'},
    },
    {
        key: 'contract-statuses',
        prop: 'contractStatuses',
        title: 'Contract statuses',
        singular: 'Contract status entry',
        description: 'Define the statuses that can be selected for contracts and document requests.',
        usage: 'contracts',
        noTrash: true,
        routes: {store: 'contract_statuses.store', update: 'contract_statuses.update', destroy: 'contract_statuses.delete'},
    },
    {
        key: 'company-types',
        prop: 'companyTypes',
        title: 'Company Types',
        singular: 'Company type',
        description: 'Define company types that can be assigned to companies later.',
        usage: 'contracts',
        routes: {store: 'company_types.store', update: 'company_types.update', destroy: 'company_types.delete'},
    },
    {
        key: 'currencies',
        prop: 'currencies',
        title: 'Currencies',
        singular: 'Currency',
        description: 'Define currencies that can be assigned to contracts later.',
        usage: 'contracts',
        routes: {store: 'currencies.store', update: 'currencies.update', destroy: 'currencies.delete'},
    },
]

/** Ab so vielen Einträgen bekommt eine Liste ein Suchfeld */
export const SEARCH_THRESHOLD = 5

export function needsSearch(items) {
    return (items?.length ?? 0) > SEARCH_THRESHOLD
}

/** Farbe eines neuen Eintrags, solange noch keine gewählt wurde */
export const DEFAULT_ENTRY_COLOR = '#FCFCFB'

/**
 * Text zur Verwendung eines Eintrags als Schlüssel samt Parametern für die Übersetzung.
 *
 * @param {{usage_count?: number}|null} item
 * @param {'projects'|'contracts'} usage
 * @returns {{key: string, params: {count?: number}}}
 */
export function usageMessage(item, usage) {
    const count = Number(item?.usage_count ?? 0)
    if (count <= 0) {
        return {key: 'Not in use.', params: {}}
    }
    if (usage === 'contracts') {
        return count === 1
            ? {key: 'Used by 1 contract.', params: {}}
            : {key: 'Used by {count} contracts.', params: {count}}
    }
    return count === 1
        ? {key: 'Used by 1 project.', params: {}}
        : {key: 'Used by {count} projects.', params: {count}}
}

/**
 * Nutzlast zum Speichern eines Eintrags: Name ohne Leerzeichen am Rand, Farbe, bei Listen mit
 * Planungskennzeichen zusätzlich `is_planning` als Wahrheitswert.
 */
export function entryPayload(list, {name, color}, isPlanning = false) {
    const payload = {name: String(name ?? '').trim(), color: color || DEFAULT_ENTRY_COLOR}
    if (list.planningFlag) {
        payload.is_planning = Boolean(isPlanning)
    }
    return payload
}

/** `is_planning` kommt je nach Quelle als Boolean oder 0/1 */
export function isPlanningEntry(item) {
    return Boolean(Number(item?.is_planning ?? 0))
}

/** Hat das Ziehen die Reihenfolge tatsächlich geändert? */
export function orderChanged(before, after) {
    if (before.length !== after.length) return true
    return before.some((item, index) => item.id !== after[index].id)
}

/** IDs in der angezeigten Reihenfolge: Nutzlast der Reorder-Route der Projektrollen */
export function idsInOrder(items) {
    return items.map((item) => item.id)
}

/** Erste Fehlermeldung aus einem Inertia-Fehlerobjekt, deren Feld mit einem der Präfixe beginnt */
export function firstErrorFor(errors, prefix) {
    if (!errors || typeof errors !== 'object') return ''
    const key = Object.keys(errors).find((field) => field === prefix || field.startsWith(prefix + '.'))
    if (!key) return ''
    const message = errors[key]
    return Array.isArray(message) ? (message[0] ?? '') : (message ?? '')
}
