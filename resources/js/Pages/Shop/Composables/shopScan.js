/** So lange wird derselbe Code nach einem Scan nicht erneut gelesen (er liegt meist noch vor der Kamera). */
export const SAME_CODE_PAUSE_MS = 3000

/**
 * Soll ein erkannter Code übergangen werden? Ja, wenn es derselbe wie zuletzt ist und die Pause noch läuft.
 *
 * @param {{value: string, at: number}} last zuletzt verarbeiteter Code mit Zeitpunkt (ms)
 * @param {string} value jetzt erkannter Code
 * @param {number} now Zeitpunkt (ms)
 */
export function shouldIgnoreScan(last, value, now) {
    return last.value === value && now - last.at < SAME_CODE_PAUSE_MS
}
