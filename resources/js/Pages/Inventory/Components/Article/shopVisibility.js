/**
 * Steht ein Artikel im öffentlichen Shop? Spiegelt InventoryShopCatalogService::visibleArticlesQuery:
 * nicht im Papierkorb, am Artikel nicht ausgeblendet und die Kategorie ist freigegeben.
 *
 * @param {object} article Artikel mit show_in_shop, deleted_at und category
 * @returns {{ visible: boolean, reason: string|null }} reason ist ein Übersetzungsschlüssel
 */
export function shopVisibility(article) {
    if (article?.deleted_at) {
        return { visible: false, reason: 'The article is in the trash.' }
    }
    if (article?.show_in_shop === false || article?.show_in_shop === 0) {
        return { visible: false, reason: 'It is switched off for this article.' }
    }
    if (!article?.category?.show_in_shop) {
        return { visible: false, reason: 'Its category is not released for the shop.' }
    }
    return { visible: true, reason: null }
}
