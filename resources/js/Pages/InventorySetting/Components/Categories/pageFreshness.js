/**
 * Erkennt, ob eine Seite mit bereits gesehenen Daten erneut aufgebaut wird.
 *
 * „Zurück“ und „Vor“ im Browser stellen eine Inertia-Seite aus dem Verlauf wieder her, ohne den Server zu
 * fragen. Für einen Editor, der seinen Stand als Ganzes speichert, sind solche Daten gefährlich alt. Der
 * Server gibt jeder Antwort ein Kennzeichen mit; taucht es ein zweites Mal auf, stammen die Daten aus dem
 * Verlauf und die Seite lädt sie neu.
 */
const seenTokens = new Set()

/**
 * @param {string|null|undefined} token Kennzeichen der Server-Antwort
 * @returns {boolean} true, wenn diese Antwort schon einmal eine Seite aufgebaut hat
 */
export function seenBefore(token) {
    if (token == null) {
        return false
    }
    const seen = seenTokens.has(token)
    seenTokens.add(token)
    return seen
}

/** Auswahl aus der Adresse: positive ganze Zahl des Parameters oder null */
export function idFromSearch(search, name) {
    const raw = new URLSearchParams(search ?? '').get(name)
    const id = Number(raw)
    return raw !== null && Number.isInteger(id) && id > 0 ? id : null
}
