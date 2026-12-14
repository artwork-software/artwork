/**
 * Logik der Tool-Einstellungen (Schnittstellen, Externe Nutzerverwaltung, Formate, Module),
 * ohne Vue und ohne Browser, damit sie sich mit `node --test` prüfen lässt.
 */

/** Ab so vielen Modulen bekommt die Liste eine Suche */
export const MODULE_SEARCH_THRESHOLD = 8

/**
 * Modulschalter aus den Einstellungen: `{projects: true, …}` → `[{menu: 'projects', enabled: true}]`.
 * Der Server liefert je nach Quelle true/false oder 1/0.
 *
 * @param {Record<string, boolean|number|string>|null|undefined} moduleSettings
 * @returns {Array<{menu: string, enabled: boolean}>}
 */
export function moduleSwitches(moduleSettings) {
    return Object.entries(moduleSettings ?? {}).map(([menu, enabled]) => ({
        menu,
        enabled: enabled === true || Number(enabled) === 1,
    }))
}

/** Neue Liste mit umgelegtem Schalter (die alte bleibt für das Zurücksetzen unverändert) */
export function withModuleSwitch(switches, menu, enabled) {
    return switches.map((entry) => (entry.menu === menu ? {...entry, enabled: enabled === true} : entry))
}

/**
 * Module, deren übersetzter Name den Suchtext enthält.
 *
 * @param {Array<{menu: string, enabled: boolean}>} switches
 * @param {string} query
 * @param {(key: string) => string} translate
 */
export function filterModules(switches, query, translate = (key) => key) {
    const needle = String(query ?? '').trim().toLocaleLowerCase()
    if (needle === '') return switches
    return switches.filter((entry) => String(translate(entry.menu)).toLocaleLowerCase().includes(needle))
}

/** Vergleichsform eines Sage-Hosts wie im Backend (CreateOrUpdateSageApiSettingsRequest) */
export function normalizeSageHost(host) {
    return String(host ?? '').trim().replace(/\/+$/, '').toLowerCase()
}

/** Sind Host, Endpunkt, Nutzer und Passwort gespeichert? */
export function isSageConfigured(sageSettings) {
    return Boolean(sageSettings?.host && sageSettings?.endpoint && sageSettings?.user && sageSettings?.has_password)
}

/**
 * Statuszeile der Sage-Karte.
 *
 * @returns {'not_set_up'|'inactive'|'active'}
 */
export function sageStatus(sageSettings) {
    if (!isSageConfigured(sageSettings)) return 'not_set_up'
    return sageSettings.enabled ? 'active' : 'inactive'
}

/**
 * Pflichtfelder des Sage-Formulars vor dem Absenden. Ein neuer Host bekommt das gespeicherte
 * Passwort nicht: Es muss dann neu eingegeben werden (der Server verlangt dasselbe).
 *
 * @returns {Record<string, string>} Feld → Übersetzungsschlüssel der Meldung
 */
export function sageFormErrors(form, sageSettings) {
    const errors = {}
    const filled = (value) => String(value ?? '').trim() !== ''
    if (!filled(form.host)) errors.host = 'The host must be specified.'
    if (!filled(form.endpoint)) errors.endpoint = 'The end point must be specified.'
    if (!filled(form.user)) errors.user = 'The user must be specified.'
    if (!filled(form.password)) {
        if (!sageSettings?.has_password) {
            errors.password = 'The password must be entered.'
        } else if (normalizeSageHost(form.host) !== normalizeSageHost(sageSettings?.host)) {
            errors.password = 'Enter the password again when changing the Sage host.'
        }
    }
    return errors
}

/** Ausgangswerte des Sage-Formulars; das Passwort kommt nie vom Server (leer = behalten) */
export function sageFormDefaults(sageSettings) {
    return {
        host: sageSettings?.host ?? '',
        endpoint: sageSettings?.endpoint ?? '',
        user: sageSettings?.user ?? '',
        password: '',
        bookingDate: sageSettings?.bookingDate ?? null,
        fetchTime: sageSettings?.fetchTime ?? null,
        enabled: sageSettings?.enabled === true,
        verify_ssl: sageSettings?.verify_ssl ?? true,
    }
}

/**
 * Für einen Import oder eine Löschung nach KTR und Zeitraum: Mindestens eines von beiden muss
 * gesetzt sein. Liefert die Daten für den Request oder null.
 */
export function bookingRange(ktr, dateFrom, dateTo) {
    const cleanKtr = String(ktr ?? '').trim()
    const from = dateFrom || null
    if (cleanKtr === '' && from === null) return null
    return {ktr: cleanKtr === '' ? null : cleanKtr, from, to: dateTo || from}
}

/**
 * Zustand eines API-Schlüssels.
 *
 * @param {{revoked?: boolean, expires_at?: string|null}} token
 * @param {Date} now
 * @returns {'revoked'|'expired'|'active'}
 */
export function apiKeyStatus(token, now = new Date()) {
    if (token?.revoked) return 'revoked'
    if (token?.expires_at && new Date(token.expires_at).getTime() < now.getTime()) return 'expired'
    return 'active'
}

/** Zahl der Schlüssel, mit denen ein Zugriff möglich ist */
export function activeApiKeyCount(tokens, now = new Date()) {
    return (tokens ?? []).filter((token) => apiKeyStatus(token, now) === 'active').length
}

/** Zahl der aktiven Webhook-Empfänger */
export function activeEndpointCount(endpoints) {
    return (endpoints ?? []).filter((endpoint) => endpoint?.is_active).length
}

/**
 * Zeitpunkt im Format DD.MM.YYYY HH:mm (Ortszeit) oder leer, wenn kein gültiger Zeitpunkt vorliegt.
 *
 * @param {string|Date|null|undefined} value
 */
export function formatDateTime(value) {
    if (!value) return ''
    const date = value instanceof Date ? value : new Date(value)
    if (Number.isNaN(date.getTime())) return ''
    const two = (number) => String(number).padStart(2, '0')
    return `${two(date.getDate())}.${two(date.getMonth() + 1)}.${date.getFullYear()} `
        + `${two(date.getHours())}:${two(date.getMinutes())}`
}

/**
 * Auswahl in einer Optionsliste; unbekannte Werte fallen auf die erste Option zurück.
 *
 * @param {Array<{id: string}>} options
 */
export function findOption(options, id) {
    return options.find((option) => option.id === id) ?? options[0] ?? null
}

/** Welche Format-Felder weichen vom gespeicherten Stand ab? */
export function changedFormatFields(saved, selected) {
    return ['number_locale', 'currency', 'date_format'].filter((field) => saved?.[field] !== selected?.[field])
}
