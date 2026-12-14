/**
 * Listenlogik der Seite „Schichtwarnungen: Regeln“.
 * Reines JS-Modul ohne Vue-Abhängigkeit (tests/Frontend/shiftContractPatternSettings.test.js).
 */
import {normalizeName} from '../../Artwork/Settings/settingsList.js'

/**
 * Regeln, deren Name, Beschreibung oder Typbezeichnung den Suchtext enthält.
 *
 * @param {Array<object>} rules
 * @param {string} query
 * @param {(triggerType: string) => string} typeLabel übersetzte Bezeichnung des Regeltyps
 */
export function filterRules(rules, query, typeLabel = (type) => type) {
    const needle = normalizeName(query)
    if (needle === '') return rules
    return rules.filter((rule) => [rule.name, rule.description, typeLabel(rule.trigger_type)]
        .some((text) => normalizeName(text).includes(needle)))
}

/**
 * Zustand des Schalters „aktiv“: Während des Speicherns gilt der gerade gewählte Wert (`pending`),
 * sonst der gespeicherte. Fehlt `is_active` (ältere Daten), gilt die Regel als aktiv.
 *
 * @param {{id: number, is_active?: boolean}} rule
 * @param {Record<number, boolean>} pending
 */
export function ruleActiveState(rule, pending = {}) {
    if (Object.prototype.hasOwnProperty.call(pending, rule.id)) return Boolean(pending[rule.id])
    return rule.is_active !== false && rule.is_active !== 0
}
