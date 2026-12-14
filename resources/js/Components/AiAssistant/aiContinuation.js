/**
 * Protokoll 1.4 (ai-plan-continue): `continue` im Bestaetigungs-Stream heisst „der Plan hat weitere
 * Schritte". Die Bar schickt `message` danach selbst als naechsten Turn (mit `continue_plan`).
 * Alles, was nicht dem Schema entspricht, wird verworfen — dann bleibt der Plan stehen, bis die
 * Person „weiter" schreibt.
 *
 * @param {unknown} payload
 * @returns {{ message: string, step: number, of: number } | null}
 */
export function continuationFrom(payload) {
    if (!payload || typeof payload !== 'object') {
        return null
    }

    const message = typeof payload.message === 'string' ? payload.message.trim() : ''
    const { step, of } = payload

    if (message === '' || message.length > 300) {
        return null
    }

    if (!Number.isInteger(step) || !Number.isInteger(of) || step < 2 || of < step) {
        return null
    }

    return { message, step, of }
}
