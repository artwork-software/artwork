/**
 * Wer trägt die Codes eines Artikels? Bei Artikeln mit Einzelstücken jedes Stück für sich, sonst der Artikel selbst.
 *
 * @param {object} article Artikel mit id, name, inventory_number, is_detailed_quantity
 * @param {object} payload Antwort von inventory.identifiers.index
 */
export function identifierOwners(article, payload) {
    const pieces = payload?.detailed_articles ?? []

    if (article.is_detailed_quantity && pieces.length) {
        return pieces.map((piece) => ({
            key: 'detailed_article-' + piece.id,
            ownerType: 'detailed_article',
            ownerId: piece.id,
            label: piece.name || article.name,
            inventoryNumber: piece.inventory_number,
            identifiers: piece.identifiers ?? [],
        }))
    }

    return [{
        key: 'article-' + article.id,
        ownerType: 'article',
        ownerId: article.id,
        label: article.name,
        inventoryNumber: article.inventory_number,
        identifiers: payload?.article ?? [],
    }]
}

/**
 * Index des nächsten Stücks ohne Code ab einer Position, sonst -1.
 *
 * @param {Array<{identifiers: Array}>} owners
 * @param {number} fromIndex
 */
export function nextOwnerWithoutCode(owners, fromIndex = 0) {
    for (let index = Math.max(0, fromIndex); index < owners.length; index++) {
        if (!owners[index].identifiers.length) {
            return index
        }
    }
    return -1
}
