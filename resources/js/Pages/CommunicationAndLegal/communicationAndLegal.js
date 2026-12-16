/**
 * Formularlogik des Reiters „Kommunikation & Rechtliches“: Ausgangswerte aus den geteilten Seiten-Props
 * und die Prüfung vor dem Speichern (der Server prüft dieselben Regeln noch einmal).
 */

export const FORM_FIELDS = [
    'businessName',
    'page_title',
    'impressumLink',
    'privacyLink',
    'emailFooter',
    'invitationEmail',
    'businessEmail',
    'playingTimeWindowStart',
    'playingTimeWindowEnd',
    'letterheadName',
    'letterheadStreet',
    'letterheadZipCode',
    'letterheadCity',
    'letterheadEmail',
    'permissionContactHint',
]

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
const HTTPS_URL_PATTERN = /^https:\/\/[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}(:[0-9]+)?(\/[^]*)?$/

const EMAIL_FIELDS = ['invitationEmail', 'businessEmail', 'letterheadEmail']
const LINK_FIELDS = ['impressumLink', 'privacyLink']

/** Ansprechweg bei fehlenden Rechten: steht in jeder Ablehnungsmeldung, deshalb kurz */
export const PERMISSION_CONTACT_HINT_MAX_LENGTH = 160

/** Mail-Fuß: höchstens so viele Zeichen nimmt der Server an */
export const EMAIL_FOOTER_MAX_LENGTH = 5000

/**
 * Leere Werte als leere Zeichenkette, damit das Formular nach dem Speichern nicht als geändert gilt.
 *
 * @param {Record<string, unknown>} pageProps
 * @returns {Record<string, string>}
 */
export function formValuesFrom(pageProps) {
    return Object.fromEntries(FORM_FIELDS.map((field) => [field, String(pageProps?.[field] ?? '')]))
}

/**
 * @param {Record<string, string>} data
 * @returns {Record<string, string>} Feld => Sprachschlüssel der Fehlermeldung
 */
export function invalidFields(data) {
    const problems = {}
    const value = (field) => String(data?.[field] ?? '').trim()

    EMAIL_FIELDS.forEach((field) => {
        if (value(field) !== '' && !EMAIL_PATTERN.test(value(field))) {
            problems[field] = 'Invalid Email Address'
        }
    })
    LINK_FIELDS.forEach((field) => {
        if (value(field) !== '' && !HTTPS_URL_PATTERN.test(value(field))) {
            problems[field] = 'Invalid URL (Example: https://google.com)'
        }
    })

    // Spielzeit: Start muss vor dem Ende liegen (steuert BI-Zeitraum und Dienstplan-Kennzahlen)
    const start = value('playingTimeWindowStart')
    const end = value('playingTimeWindowEnd')
    if (start !== '' && end !== '' && start >= end) {
        problems.playingTimeWindowEnd = 'The playing time window start must be before its end.'
    }

    if (String(data?.emailFooter ?? '').length > EMAIL_FOOTER_MAX_LENGTH) {
        problems.emailFooter = 'The email footer may have at most 5000 characters.'
    }

    return problems
}
