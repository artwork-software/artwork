/**
 * Laufende Ausleihen, in denen ein gescanntes Stück steckt (Rückgabe per Scan an der Kasse).
 *
 * @param {Array<{id: number, articles?: Array<{id: number}>}>} rentals
 * @param {number|string} articleId
 */
export function rentalsWithArticle(rentals, articleId) {
    const id = Number(articleId)

    return rentals.filter((rental) => (rental.articles ?? []).some((article) => Number(article.id) === id))
}

/** Übersetzungsschlüssel der Zahlungsarten des Bezahlt-Vermerks. */
export const PAYMENT_METHODS = [
    { value: 'cash', label: 'Cash' },
    { value: 'card', label: 'Card' },
    { value: 'invoice', label: 'Invoice' },
    { value: 'transfer', label: 'Bank transfer' },
]

export function paymentMethodLabel(method) {
    return PAYMENT_METHODS.find((entry) => entry.value === method)?.label ?? ''
}

/** Hat eine Position der Anfrage im angefragten Zeitraum zu wenig Bestand? */
export function requestHasShortage(request) {
    return (request.items ?? []).some((item) => item.available !== null && item.available !== undefined
        && item.available < item.quantity)
}

/** Leere Vorbelegung einer neuen Ausleihe an der Kasse (zählt immer zum Verleih). */
export function emptyRentalIssue() {
    return {
        name: '',
        material_value: 0,
        issue_date: '',
        return_date: '',
        return_remarks: '',
        external_name: '',
        external_address: '',
        external_email: '',
        external_phone: '',
        files: [],
        special_items: [],
        articles: [],
        is_rental: true,
    }
}

/** Ausleihen eines Kontakts in laufende und vergangene teilen; leere Gruppen entfallen. */
export function groupRentals(rentals) {
    return [
        { label: 'Running rentals', rentals: rentals.filter((rental) => !rental.returned) },
        { label: 'Past rentals', rentals: rentals.filter((rental) => rental.returned) },
    ].filter((group) => group.rentals.length)
}
