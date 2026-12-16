/**
 * Mitscrollen der KI-Bar: Neue Inhalte (Antworttext, Bestaetigungen, Auswahllisten, Ergebnisse)
 * ziehen die Ansicht nur mit, solange die Person unten ist. Wer hochgescrollt hat, um etwas
 * nachzulesen, bleibt dort.
 */
export const STICK_THRESHOLD_PX = 80

/**
 * @param {{ scrollHeight: number, scrollTop: number, clientHeight: number } | null | undefined} element
 * @param {number} [threshold]
 */
export function isNearBottom(element, threshold = STICK_THRESHOLD_PX) {
    if (!element) {
        return true
    }

    return element.scrollHeight - element.scrollTop - element.clientHeight <= threshold
}
