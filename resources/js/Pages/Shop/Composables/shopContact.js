/**
 * Kontaktangaben einer Anfrage für die nächste merken. Nur im Browser der Person und nur, wenn sie es wünscht.
 */

export const SHOP_CONTACT_STORAGE_KEY = 'artwork-shop-contact'

const FIELDS = ['name', 'email', 'phone', 'organization']
const MAX_LENGTH = 255

/** Macht aus beliebigem gespeichertem Inhalt gültige Kontaktangaben oder null. */
export function parseContact(serialized) {
    let raw = null
    try {
        raw = JSON.parse(serialized ?? 'null')
    } catch (error) {
        return null
    }
    if (!raw || typeof raw !== 'object' || Array.isArray(raw)) {
        return null
    }
    const contact = {}
    for (const field of FIELDS) {
        contact[field] = typeof raw[field] === 'string' ? raw[field].slice(0, MAX_LENGTH) : ''
    }
    return contact.name || contact.email ? contact : null
}

/** Nur die Kontaktfelder eines Formulars, ohne Nachricht und Zeitraum. */
export function contactFromForm(form) {
    return Object.fromEntries(FIELDS.map((field) => [field, String(form[field] ?? '').trim().slice(0, MAX_LENGTH)]))
}

export function loadContact(storage) {
    try {
        return parseContact(storage.getItem(SHOP_CONTACT_STORAGE_KEY))
    } catch (error) {
        return null
    }
}

/** Speichert die Angaben oder entfernt sie, wenn die Person das Merken abwählt. */
export function storeContact(storage, form, remember) {
    try {
        if (remember) {
            storage.setItem(SHOP_CONTACT_STORAGE_KEY, JSON.stringify(contactFromForm(form)))
        } else {
            storage.removeItem(SHOP_CONTACT_STORAGE_KEY)
        }
    } catch (error) {
        // gesperrter Speicher (privater Modus): dann wird eben nichts gemerkt
    }
}
