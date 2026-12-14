/**
 * Gemeinsame Listenlogik der Reiter Termintypen, Terminstatus und Termineigenschaften.
 */
import {isDuplicateName, normalizeName} from '../../../Artwork/Settings/settingsList.js'

/** Ab so vielen Einträgen bekommt eine Liste ein Suchfeld */
export const SEARCH_THRESHOLD = 5

export function needsSearch(items) {
    return (items?.length ?? 0) > SEARCH_THRESHOLD
}

/** IDs in der angezeigten Reihenfolge: Nutzlast der Reorder-Routen für Typen und Eigenschaften */
export function idsInOrder(items) {
    return items.map((item) => item.id)
}

/** Nutzlast von `event_status.reorder`: je Status die neue, bei 1 beginnende Stelle */
export function statusOrderPayload(items) {
    return items.map((item, index) => ({id: item.id, order: index + 1}))
}

/** Hat das Ziehen die Reihenfolge tatsächlich geändert? */
export function orderChanged(before, after) {
    if (before.length !== after.length) return true
    return before.some((item, index) => item.id !== after[index].id)
}

/**
 * Dublettenprüfung im Dialog. Ein unveränderter Name gilt nie als Dublette: Einträge, die schon
 * vor der Prüfung doppelt hießen, bleiben bearbeitbar (der Server prüft genauso).
 */
export function isNewDuplicateName(otherNames, name, initialName = '') {
    if (normalizeName(name) === normalizeName(initialName) && normalizeName(initialName) !== '') {
        return false
    }
    return isDuplicateName(otherNames, name)
}

/** Der Standardstatus der Liste, sonst null */
export function defaultStatus(statuses) {
    return statuses.find((status) => Boolean(status.default)) ?? null
}
