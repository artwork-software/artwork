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

/**
 * Zweite Marke neben dem Bezahlt-Vermerk: offener Rest oder Guthaben nach einer Zahlung, sonst „unbezahlt“,
 * solange ein Leihpreis offen ist. Eine vollständig bezahlte Ausleihe bekommt keine zweite Marke.
 *
 * @param {{paid_at?: string|null, payment_open?: number|null}} payment
 * @param {number|null|undefined} total Leihpreis der Ausleihe
 * @returns {'open'|'credit'|'unpaid'|null}
 */
export function paymentNotice(payment, total) {
    if (payment.paid_at) {
        const open = Number(payment.payment_open ?? 0)

        return open > 0 ? 'open' : (open < 0 ? 'credit' : null)
    }

    return Number(total ?? 0) > 0 ? 'unpaid' : null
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

/**
 * Angaben der ausleihenden Person aus einem CRM-Kontakt. Was das CRM kennt, ersetzt die Eingabe;
 * was dort fehlt, bleibt stehen.
 *
 * @param {{external_name?: string, external_email?: string, external_phone?: string, external_address?: string}} current
 * @param {{name?: string|null, email?: string|null, phone?: string|null, address?: string|null}} contact
 */
export function borrowerFromContact(current, contact) {
    const pick = (value, fallback) => (String(value ?? '').trim() !== '' ? String(value).trim() : (fallback ?? ''))

    return {
        external_name: pick(contact?.name, current?.external_name),
        external_email: pick(contact?.email, current?.external_email),
        external_phone: pick(contact?.phone, current?.external_phone),
        external_address: pick(contact?.address, current?.external_address),
    }
}

/** Für den Verleih freigegeben: „Im Shop zeigen“ am Artikel und an seiner Kategorie. */
export function isReleasedForRental(article) {
    return article?.show_in_shop !== false && article?.category?.show_in_shop !== false
}

/**
 * Stand einer Ausleihe an der Kasse, aus Übergabe, Zeitraum und heutigem Datum (JJJJ-MM-TT).
 * reserved: Abholung kommt noch; pickup_today: heute abholbereit; pickup_missed: Abholtermin verstrichen;
 * lent: ausgegeben; due_today: heute zurück; overdue: Rückgabe überfällig.
 * days: Tage bis zum nächsten Termin (Abholung bzw. Rückgabe), negativ wenn verstrichen.
 */
export function rentalStatus(rental, today) {
    const day = (value) => (value ? String(value).slice(0, 10) : null)
    const diff = (date) => (date ? Math.round((Date.parse(date) - Date.parse(today)) / 86400000) : null)
    const handedOver = !!rental?.handed_over_at

    if (!handedOver) {
        const days = diff(day(rental?.issue_date))
        const kind = days === null || days > 0 ? 'reserved' : (days === 0 ? 'pickup_today' : 'pickup_missed')

        return { kind, days, handedOver }
    }

    const days = diff(day(rental?.return_date))
    const kind = days === null || days > 0 ? 'lent' : (days === 0 ? 'due_today' : 'overdue')

    return { kind, days, handedOver }
}

/** Ausleihen der Kasse nach Stand und Suchtext (Name, Bezeichnung, Nummer, Artikel) filtern. */
export function filterRentals(rentals, { filter = 'all', search = '', today }) {
    const term = String(search ?? '').trim().toLowerCase()
    const matchesFilter = (rental) => {
        const { kind, handedOver } = rentalStatus(rental, today)
        if (filter === 'reserved') return !handedOver
        if (filter === 'lent') return handedOver
        if (filter === 'overdue') return kind === 'overdue'
        if (filter === 'today') return kind === 'pickup_today' || kind === 'due_today'

        return true
    }
    const matchesSearch = (rental) => term === ''
        || String(rental.id) === term.replace(/^#/, '')
        || [rental.external_name, rental.name, ...(rental.articles ?? []).map((article) => article.name)]
            .some((value) => String(value ?? '').toLowerCase().includes(term))

    return (rentals ?? []).filter((rental) => matchesFilter(rental) && matchesSearch(rental))
}

/** Bezeichnung eines Verleihs ohne eigene Eingabe: nach der ausleihenden Person. */
export function rentalTitle(label, borrower) {
    const name = String(borrower ?? '').trim()

    return name === '' ? label : `${label}: ${name}`
}

/** Artikel der Planung auf solche mit offener Rückgabe begrenzen; leere Gruppen entfallen. */
export function groupsWithOpenReturns(groups, articleIds) {
    const open = new Set(articleIds ?? [])
    const result = []
    for (const group of groups ?? []) {
        const articles = (group.articles ?? []).filter((article) => open.has(article.id))
        const subcategories = (group.subcategories ?? [])
            .map((sub) => ({ ...sub, articles: (sub.articles ?? []).filter((article) => open.has(article.id)) }))
            .filter((sub) => sub.articles.length > 0)
        if (articles.length > 0 || subcategories.length > 0) {
            result.push({ ...group, articles, subcategories })
        }
    }

    return result
}

/** Ausleihen eines Kontakts in laufende und vergangene teilen; leere Gruppen entfallen. */
export function groupRentals(rentals) {
    return [
        { label: 'Running rentals', rentals: rentals.filter((rental) => !rental.returned) },
        { label: 'Past rentals', rentals: rentals.filter((rental) => rental.returned) },
    ].filter((group) => group.rentals.length)
}
