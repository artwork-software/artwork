import axios from 'axios'

/**
 * Terminketten (Prozessbaukasten): Abfragen für Terminfenster und Massen-Termine. Die Endpunkte legen
 * nichts an; angelegt wird jeder Folgetermin erst über das normale Speichern nach Bestätigung.
 */

/** Kennung einer Kette (UUID v4); crypto.randomUUID fehlt ohne HTTPS und in alten Browsern. */
export function newChainId() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') return crypto.randomUUID()
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
        const random = Math.floor(Math.random() * 16)
        return (char === 'x' ? random : (random % 4) + 8).toString(16)
    })
}

/**
 * Passende Terminketten je Eintrag.
 *
 * @param {Array<{key: string, event_type_id: number|null, room_id: number|null}>} items
 * @returns {Promise<Object<string, Array<{id: number, name: string, steps: number, reference: string}>>>}
 */
export async function matchEventChains(items) {
    if (!items.length) return {}
    const { data } = await axios.post(route('event-chains.match'), { items })
    return data?.chains ?? {}
}

/** Vorbelegung eines Folgetermins; Bezug sind gespeicherte Termine. */
export async function fetchEventChainStep({ ruleId, step, triggerEventId, previousEventId = null }) {
    const { data } = await axios.post(route('event-chains.step'), {
        rule_id: ruleId,
        step,
        trigger_event_id: triggerEventId,
        previous_event_id: previousEventId,
    })
    return data.draft
}

/** Ganze Kette zu einem noch nicht gespeicherten Termin, mit Raumkonflikten. */
export async function previewEventChain(ruleId, trigger, skip = []) {
    const { data } = await axios.post(route('event-chains.preview'), { rule_id: ruleId, trigger, skip })
    return data?.steps ?? []
}

/** Startet eine Kette zu einem gespeicherten Termin und liefert die Kennung der Kette. */
export async function startEventChain(eventId, ruleId) {
    return (await startEventChainWithExisting(eventId, ruleId)).chainId
}

/**
 * Wie startEventChain, zusätzlich mit den Folgeterminen, die es in der Kette schon gibt
 * (Position → Termin-ID): ein erneuter Start bietet nur die fehlenden an.
 */
export async function startEventChainWithExisting(eventId, ruleId) {
    const { data } = await axios.post(route('event-chains.start', { event: eventId }), { rule_id: ruleId })
    return { chainId: data.chain_id, existing: data.existing ?? {} }
}

/** Ganze Kette zu einem gespeicherten Termin; übersprungene Schritte zählen nicht als "vorheriger Termin". */
export async function previewEventChainForEvent(ruleId, triggerEventId, skip = []) {
    const { data } = await axios.post(route('event-chains.preview'), {
        rule_id: ruleId,
        trigger_event_id: triggerEventId,
        skip,
    })
    return data?.steps ?? []
}

/** Vorschau für "Kette mitverschieben": spätere Termine der Kette am neuen Platz, mit Raumkonflikten. */
export async function previewChainShift(eventId, deltaMinutes) {
    const { data } = await axios.post(route('event-chains.shift-preview', { event: eventId }), {
        delta_minutes: deltaMinutes,
    })
    return { events: data?.events ?? [], movedEvent: data?.moved_event ?? null }
}

/** Verschiebt die ausgewählten anderen Termine der Kette um denselben Abstand. */
export async function shiftChainEvents(eventId, deltaMinutes, eventIds) {
    const { data } = await axios.post(route('event-chains.shift', { event: eventId }), {
        delta_minutes: deltaMinutes,
        event_ids: eventIds,
    })
    return data
}

/** Ein Termin der Kette im Format des Kalenders (zum Öffnen aus der Kettenübersicht). */
export async function fetchChainEvent(eventId) {
    const { data } = await axios.get(route('event-chains.event', { event: eventId }))
    return data.event
}
