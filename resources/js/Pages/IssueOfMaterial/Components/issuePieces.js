/**
 * Einzelstücke an den Positionen einer Ausgabe (beim Scannen festgehalten), als reine Funktionen.
 */

/** Stücke einer Position aus der Vorbelegung (Shop-Anfrage) oder aus der gespeicherten Ausgabe. */
export function initialPieces(article, articlePieces = {}) {
    const pieces = article.pieces ?? articlePieces?.[article.id] ?? []

    return pieces.map((piece) => ({
        id: Number(piece.id),
        name: piece.name ?? '',
        inventory_number: piece.inventory_number ?? null,
    }))
}

export function hasPiece(entry, piece) {
    return Boolean(piece) && (entry?.pieces ?? []).some((existing) => existing.id === Number(piece.id))
}

/**
 * Hängt ein gescanntes Stück an eine Position. Reicht die Menge noch nicht für alle Stücke, wächst sie mit.
 * Gibt false zurück, wenn das Stück schon an der Position hängt.
 */
export function attachPiece(entry, piece) {
    if (hasPiece(entry, piece)) {
        return false
    }
    entry.pieces = [...(entry.pieces ?? []), {
        id: Number(piece.id),
        name: piece.name ?? '',
        inventory_number: piece.inventory_number ?? null,
    }]
    entry.detailed_article_ids = entry.pieces.map((existing) => existing.id)
    entry.quantity = Math.max(Number(entry.quantity ?? 0), entry.pieces.length)

    return true
}

export function detachPiece(entry, pieceId) {
    entry.pieces = (entry.pieces ?? []).filter((existing) => existing.id !== Number(pieceId))
    entry.detailed_article_ids = entry.pieces.map((existing) => existing.id)
}

/** Anzeige eines Stücks: Inventarnummer, sonst der Name. */
export function pieceLabel(piece) {
    return piece.inventory_number || piece.name || '#' + piece.id
}
