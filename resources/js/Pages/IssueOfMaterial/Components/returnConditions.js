/**
 * Zeilen des Rückgabe-Dialogs: je Einzelstück eine Zeile, Positionen ohne festgehaltene Stücke als Ganzes.
 *
 * @param {Array<{article_id: number, name: string, inventory_number: string|null, quantity: number, pieces: Array}>} positions
 */
export function returnRows(positions) {
    return (positions ?? []).flatMap((position) => {
        const pieces = position.pieces ?? []
        const rows = pieces.map((piece) => ({
            key: 'piece-' + piece.id,
            article_id: position.article_id,
            detailed_article_id: piece.id,
            label: position.name,
            detail: piece.inventory_number || piece.name || '',
            quantity: 1,
            selectable: true,
        }))
        const rest = position.quantity - pieces.length

        // Rest der Position, für den kein einzelnes Stück festgehalten ist
        if (rest > 0 || !pieces.length) {
            rows.push({
                key: 'article-' + position.article_id,
                article_id: position.article_id,
                detailed_article_id: null,
                label: position.name,
                detail: pieces.length ? '' : (position.inventory_number ?? ''),
                quantity: Math.max(rest, 1),
                // Artikel mit Einzelstücken tragen den Status am Stück: ohne festgehaltenes Stück lässt
                // er sich hier nicht setzen
                selectable: !position.is_detailed_quantity,
            })
        }
        return rows
    })
}

/** Nur Zeilen, deren Status vom einsatzbereiten abweicht, gehen an den Server. */
export function changedConditions(rows, selected, defaultStatusId) {
    return rows
        .filter((row) => row.selectable !== false && selected[row.key]
            && Number(selected[row.key]) !== Number(defaultStatusId))
        .map((row) => ({
            article_id: row.article_id,
            detailed_article_id: row.detailed_article_id,
            status_id: Number(selected[row.key]),
        }))
}
