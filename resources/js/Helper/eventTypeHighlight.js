/** Farbe für Termine, deren Typ nicht farbig hervorgehoben wird (wie Termine ohne Projekt). */
export const NEUTRAL_EVENT_COLOR = '#9E9E9E';

/**
 * Termintyp-Einstellung „Farbig hervorheben“: Ist kein Typ markiert, bleiben alle Termine farbig.
 * Sonst sind nur Termine markierter Typen farbig (Gegenstück: EventExportDisplaySettings::isHighlighted).
 */
export function isEventTypeHighlighted(eventType, highlightedEventTypeIds) {
    const ids = Array.isArray(highlightedEventTypeIds) ? highlightedEventTypeIds : [];
    if (ids.length === 0) {
        return true;
    }

    return ids.includes(Number(eventType?.id));
}
