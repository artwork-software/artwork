/**
 * Listenlogik der Komponenten-Einstellungen (Baukasten) und der Tab-Einstellungen:
 * flache Zeilenliste, Filter nach Typ, Suche, Verwendungszahlen.
 */
import {isDuplicateName, namesExcept, normalizeName} from '../../../Artwork/Settings/settingsList.js'

export {namesExcept}

/** Filterwert „alle Komponenten“ */
export const FILTER_ALL = 'all'
/** Filterwert der festen Systemkomponenten */
export const FILTER_SYSTEM = 'system'
/** Filterwert der Komponenten, die nirgends platziert sind */
export const FILTER_UNUSED = 'unused'

/**
 * Macht aus den nach Typ gruppierten eigenen Komponenten und den Systemkomponenten eine Liste.
 * `translate` übersetzt die Namen der Systemkomponenten (sie sind Sprachschlüssel) und die Typen.
 */
export function buildComponentRows(grouped, special, usages = {}, translate = (key) => key) {
    const rows = []
    for (const [type, list] of Object.entries(grouped ?? {})) {
        for (const component of list ?? []) {
            rows.push(toRow(component, component.type ?? type, usages, translate))
        }
    }
    for (const component of special ?? []) {
        rows.push(toRow({...component, special: true}, component.type, usages, translate))
    }
    return rows.sort((a, b) => a.displayName.localeCompare(b.displayName, undefined, {
        numeric: true,
        sensitivity: 'base',
    }))
}

function toRow(component, type, usages, translate) {
    const special = Boolean(component.special)
    return {
        ...component,
        type,
        special,
        // Eindeutig auch dann, wenn eine Systemkomponente (noch) keine ID trägt
        key: component.id ?? `${type}:${component.name}`,
        displayName: special ? translate(component.name) : String(component.name ?? ''),
        typeLabel: translate(type),
        usages: usages?.[component.id] ?? [],
    }
}

/** Zusammenfassung der Einsatzorte: Zahl der Tabs, Ordner und Seitenleisten */
export function usageSummary(usages) {
    const list = usages ?? []
    return {
        total: list.length,
        tabs: new Set(list.map((usage) => usage.tab)).size,
        folders: list.filter((usage) => usage.folder).length,
        sidebars: list.filter((usage) => usage.sidebar).length,
    }
}

/** Einsatzorte als Zeilen für den Tooltip: „Tab → Ordner“ bzw. „Tab → Seitenleiste“ */
export function usageLines(usages, labels = {folder: 'Folder', sidebar: 'Sidebar'}) {
    return (usages ?? []).map((usage) => {
        if (usage.folder) return `${usage.tab} → ${labels.folder} „${usage.folder}“`
        if (usage.sidebar) return `${usage.tab} → ${labels.sidebar} „${usage.sidebar}“`
        return usage.tab
    })
}

/**
 * Filterchips mit Zahlen: alle, je vorhandenem Typ der eigenen Komponenten, Systemkomponenten
 * und unbenutzte. Typen ohne Einträge erscheinen nicht.
 */
export function componentFilterOptions(rows, labels = {}) {
    const custom = rows.filter((row) => !row.special)
    const types = new Map()
    for (const row of custom) {
        const entry = types.get(row.type) ?? {value: `type:${row.type}`, label: row.typeLabel, count: 0}
        entry.count++
        types.set(row.type, entry)
    }
    const typeOptions = [...types.values()].sort((a, b) => a.label.localeCompare(b.label, undefined, {
        sensitivity: 'base',
    }))

    const options = [{value: FILTER_ALL, label: labels.all ?? 'All', count: rows.length}, ...typeOptions]
    const system = rows.length - custom.length
    if (system > 0) {
        options.push({value: FILTER_SYSTEM, label: labels.system ?? 'System components', count: system})
    }
    const unused = rows.filter((row) => row.usages.length === 0).length
    if (unused > 0) {
        options.push({value: FILTER_UNUSED, label: labels.unused ?? 'Not used', count: unused})
    }
    return options
}

/** Wendet Filterchip und Suchtext an. Gesucht wird im Namen, im Typ und im Titel im Projekt. */
export function filterComponentRows(rows, filter = FILTER_ALL, query = '') {
    const needle = normalizeName(query)
    return rows.filter((row) => {
        if (filter === FILTER_SYSTEM && !row.special) return false
        if (filter === FILTER_UNUSED && row.usages.length > 0) return false
        if (String(filter).startsWith('type:') && (row.special || `type:${row.type}` !== filter)) return false
        if (needle === '') return true
        return [row.displayName, row.typeLabel, row.data?.label, row.data?.title]
            .some((value) => normalizeName(value).includes(needle))
    })
}

/** Fällt der gewählte Filter weg (letzter Eintrag gelöscht), gilt wieder „alle“ */
export function validFilter(filter, options) {
    return options.some((option) => option.value === filter) ? filter : FILTER_ALL
}

/**
 * Dublettenprüfung im Dialog. Ein unveränderter Name gilt nie als Dublette: Einträge, die schon
 * vorher doppelt hießen, bleiben bearbeitbar.
 */
export function isNewDuplicateName(otherNames, name, initialName = '') {
    if (normalizeName(initialName) !== '' && normalizeName(name) === normalizeName(initialName)) {
        return false
    }
    return isDuplicateName(otherNames ?? [], name)
}

/** Hat das Ziehen die Reihenfolge tatsächlich geändert? */
export function orderChanged(before, after) {
    if (before.length !== after.length) return true
    return before.some((item, index) => item.id !== after[index].id)
}

/** Zahl der Komponenten eines Tabs: Hauptbereich, Ordner-Inhalte und Seitenleisten */
export function tabComponentCount(tab) {
    const main = tab?.components ?? []
    const inFolders = main.reduce(
        (sum, placed) => sum + (placed.disclosure_components ?? placed.disclosureComponents ?? []).length,
        0,
    )
    const inSidebars = (tab?.sidebar_tabs ?? tab?.sidebarTabs ?? []).reduce(
        (sum, sidebar) => sum + (sidebar.components_in_sidebar ?? sidebar.componentsInSidebar ?? []).length,
        0,
    )
    return main.length + inFolders + inSidebars
}

/** Fehlertext einer Inertia-Fehlerliste: erster Eintrag, egal an welchem Feld */
export function firstError(errors) {
    const first = Object.values(errors ?? {})[0]
    return Array.isArray(first) ? (first[0] ?? '') : (first ?? '')
}
