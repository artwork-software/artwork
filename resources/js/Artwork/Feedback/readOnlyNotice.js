/**
 * Texte des Nur-Lesen-Hinweises (ReadOnlyNotice.vue), getrennt von der Komponente, damit sie ohne
 * Browser testbar sind.
 */

/**
 * @param {(key: string, values?: Record<string, string>) => string} t
 * @param {{permission?: string, reason?: string}} options
 * @returns {string}
 */
export function readOnlyHeadline(t, {permission = '', reason = ''} = {}) {
    if (reason) {
        return t(reason)
    }
    if (permission) {
        return t('You can read this page but not change it. Editing needs the permission "{permission}".', {
            permission: t(permission),
        })
    }
    return t('You can read this page but not change it.')
}

/**
 * Ansprechweg wie in den Ablehnungsmeldungen des Servers: Text des Hauses, sonst Verweis auf Admins.
 *
 * @param {(key: string, values?: Record<string, string>) => string} t
 * @param {string|null|undefined} contactHint Tooleinstellung "Ansprechweg für Rechte"
 * @returns {string}
 */
export function readOnlyContactLine(t, contactHint) {
    const contact = String(contactHint ?? '').trim()
    return contact
        ? t('Contact for permissions: {contact}', {contact})
        : t('Please ask a person with admin rights.')
}
