/**
 * Verleihübersicht: Zeilen nach einem Suchtext filtern (Artikel, Inventarnummer, Empfänger, Ausgabe).
 *
 * @param {Array<object>} rows Zeilen aus extern-issue-of-material.lent-overview
 * @param {string} search
 * @param {boolean} overdueOnly nur überfällige Positionen
 */
export function filterLentRows(rows, search, overdueOnly = false) {
    const needle = String(search ?? '').trim().toLowerCase()

    return rows.filter((row) => {
        if (overdueOnly && !row.overdue) {
            return false
        }
        if (!needle) {
            return true
        }
        return [row.article_name, row.inventory_number, row.external_name, row.issue_name]
            .some((value) => String(value ?? '').toLowerCase().includes(needle))
    })
}

/** Kennzahlen der (gefilterten) Zeilen: Stückzahl, überfällige Positionen, Summe der Positionspreise. */
export function lentTotals(rows) {
    return rows.reduce((totals, row) => ({
        pieces: totals.pieces + (Number(row.quantity) || 0),
        overdue: totals.overdue + (row.overdue ? 1 : 0),
        price: totals.price + (Number(row.price) || 0),
    }), { pieces: 0, overdue: 0, price: 0 })
}

/**
 * Shop-Anfragen an der Kasse finden: nach Nummer, Name, Organisation oder E-Mail.
 *
 * @param {Array<object>} requests
 * @param {string} search
 */
export function filterShopRequests(requests, search) {
    const needle = String(search ?? '').trim().toLowerCase().replace(/^(nr\.?|#)\s*/, '')

    if (!needle) {
        return requests
    }
    return requests.filter((request) => String(request.id) === needle
        || [request.name, request.organization, request.email]
            .some((value) => String(value ?? '').toLowerCase().includes(needle)))
}
