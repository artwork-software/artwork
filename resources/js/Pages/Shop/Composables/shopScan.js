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

const SCANNED_PIECE_KEY = 'artwork-shop-scanned-piece'

/** Merkt das zuletzt gescannte Einzelstück für die Artikelseite (nur für diesen Tab). */
export function rememberScannedPiece(articleId, piece, storage = globalThis.sessionStorage) {
    try {
        if (piece) {
            storage.setItem(SCANNED_PIECE_KEY, JSON.stringify({ article_id: articleId, id: piece.id, name: piece.name }))
        } else {
            storage.removeItem(SCANNED_PIECE_KEY)
        }
    } catch (error) {
        // ohne Speicher wandert nur der Artikel in den Warenkorb, nicht das einzelne Stück
    }
}

/** Das gemerkte Stück, wenn es zu diesem Artikel gehört; sonst null. */
export function scannedPieceFor(articleId, storage = globalThis.sessionStorage) {
    try {
        const stored = JSON.parse(storage.getItem(SCANNED_PIECE_KEY) ?? 'null')
        return stored && Number(stored.article_id) === Number(articleId) && Number(stored.id) > 0
            ? { id: Number(stored.id), name: String(stored.name ?? '') }
            : null
    } catch (error) {
        return null
    }
}
