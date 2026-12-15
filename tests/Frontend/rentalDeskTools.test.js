import test from 'node:test'
import assert from 'node:assert/strict'
import {
    canRemind, lateFeeSuggestion, priceMissing, withPayment,
    borrowerFromContact,
    emptyRentalIssue,
    filterRentals,
    groupRentals,
    groupsWithOpenReturns,
    isReleasedForRental,
    paymentMethodLabel,
    paymentNotice,
    rentalStatus,
    rentalsWithArticle,
    rentalTitle,
    requestHasShortage,
} from '../../resources/js/Pages/IssueOfMaterial/Components/rentalDeskTools.js'

test('a scanned piece finds the running rentals that contain it', () => {
    const rentals = [
        { id: 1, articles: [{ id: 5 }, { id: 6 }] },
        { id: 2, articles: [{ id: 6 }] },
        { id: 3 },
    ]

    assert.deepEqual(rentalsWithArticle(rentals, 5).map((rental) => rental.id), [1])
    assert.deepEqual(rentalsWithArticle(rentals, '6').map((rental) => rental.id), [1, 2])
    assert.deepEqual(rentalsWithArticle(rentals, 99), [])
})

test('payment methods carry a label, unknown ones none', () => {
    assert.equal(paymentMethodLabel('cash'), 'Cash')
    assert.equal(paymentMethodLabel('transfer'), 'Bank transfer')
    assert.equal(paymentMethodLabel('bitcoin'), '')
    assert.equal(paymentMethodLabel(null), '')
})

test('a request is flagged when a position exceeds what is free in its period', () => {
    assert.equal(requestHasShortage({ items: [{ quantity: 2, available: 1 }] }), true)
    assert.equal(requestHasShortage({ items: [{ quantity: 2, available: 2 }, { quantity: 1, available: null }] }), false)
    assert.equal(requestHasShortage({ items: [{ quantity: 1, available: 0 }] }), true)
    assert.equal(requestHasShortage({}), false)
})

test('a new rental at the desk starts empty and counts as rental', () => {
    const issue = emptyRentalIssue()

    assert.equal(issue.is_rental, true)
    assert.equal(issue.name, '')
    assert.deepEqual(issue.articles, [])
    assert.notEqual(emptyRentalIssue().articles, issue.articles)
})

test('rentals of a contact are split into running and past ones', () => {
    const rentals = [{ id: 1, returned: false }, { id: 2, returned: true }, { id: 3, returned: false }]

    assert.deepEqual(groupRentals(rentals).map((group) => [group.label, group.rentals.length]), [['Running rentals', 2], ['Past rentals', 1]])
    assert.deepEqual(groupRentals([{ id: 2, returned: true }]).map((group) => group.label), ['Past rentals'])
    assert.deepEqual(groupRentals([]), [])
})

test('a fully paid rental carries no second payment mark', () => {
    assert.equal(paymentNotice({ paid_at: '2026-12-14T10:00:00Z', payment_open: 0 }, 108.6), null)
    assert.equal(paymentNotice({ paid_at: '2026-12-14T10:00:00Z', payment_open: null }, 108.6), null)
})

test('a changed total after the paid note shows the rest or the credit', () => {
    assert.equal(paymentNotice({ paid_at: '2026-12-14T10:00:00Z', payment_open: 15 }, 123.6), 'open')
    assert.equal(paymentNotice({ paid_at: '2026-12-14T10:00:00Z', payment_open: -36 }, 72.6), 'credit')
})

test('an unpaid rental is marked only when it has a price', () => {
    assert.equal(paymentNotice({ paid_at: null, payment_open: null }, 12), 'unpaid')
    assert.equal(paymentNotice({ paid_at: null }, 0), null)
    assert.equal(paymentNotice({ paid_at: null }, null), null)
})

test('CRM-Kontakt ersetzt die Angaben der ausleihenden Person, Fehlendes bleibt stehen', () => {
    const current = { external_name: 'Tippfehler', external_email: 'alt@example.test', external_phone: '', external_address: 'Alte Straße 1' }

    assert.deepEqual(
        borrowerFromContact(current, { name: 'Mara Lind', email: 'mara@example.test', phone: ' 0123 456 ', address: null }),
        { external_name: 'Mara Lind', external_email: 'mara@example.test', external_phone: '0123 456', external_address: 'Alte Straße 1' },
    )
    // nur der Name bekannt (erste Antwort vor den CRM-Feldern)
    assert.deepEqual(
        borrowerFromContact({}, { name: 'Mara Lind' }),
        { external_name: 'Mara Lind', external_email: '', external_phone: '', external_address: '' },
    )
})

test('Freigabe für den Verleih hängt an Artikel und Kategorie', () => {
    assert.equal(isReleasedForRental({ show_in_shop: true, category: { show_in_shop: true } }), true)
    assert.equal(isReleasedForRental({ show_in_shop: false, category: { show_in_shop: true } }), false)
    assert.equal(isReleasedForRental({ show_in_shop: true, category: { show_in_shop: false } }), false)
    // ohne Angabe gilt die Vorgabe "freigegeben"
    assert.equal(isReleasedForRental({}), true)
})

test('Verleih ohne Bezeichnung heißt nach der ausleihenden Person', () => {
    assert.equal(rentalTitle('Verleih', ' Mara Lind '), 'Verleih: Mara Lind')
    assert.equal(rentalTitle('Verleih', ''), 'Verleih')
})

test('Planung: nur Artikel mit offener Rückgabe, leere Gruppen entfallen', () => {
    const groups = [
        { category: 'Kostüm', articles: [{ id: 1 }, { id: 2 }], subcategories: [{ name: 'Hüte', articles: [{ id: 3 }] }] },
        { category: 'Licht', articles: [{ id: 4 }], subcategories: [] },
    ]

    assert.deepEqual(groupsWithOpenReturns(groups, [2]), [
        { category: 'Kostüm', articles: [{ id: 2 }], subcategories: [] },
    ])
    assert.deepEqual(groupsWithOpenReturns(groups, [3, 4]).map((group) => group.category), ['Kostüm', 'Licht'])
    assert.deepEqual(groupsWithOpenReturns(groups, []), [])
})

test('Stand einer Ausleihe: reserviert, abholbereit, ausgegeben, überfällig', () => {
    const today = '2026-12-15'
    const reserved = { issue_date: '2026-12-20', return_date: '2026-12-22', handed_over_at: null }

    assert.deepEqual(rentalStatus(reserved, today), { kind: 'reserved', days: 5, handedOver: false })
    assert.equal(rentalStatus({ ...reserved, issue_date: '2026-12-15T00:00:00.000000Z' }, today).kind, 'pickup_today')
    assert.deepEqual(rentalStatus({ ...reserved, issue_date: '2026-12-13' }, today), { kind: 'pickup_missed', days: -2, handedOver: false })

    const lent = { issue_date: '2026-12-10', return_date: '2026-12-18', handed_over_at: '2026-12-10T09:00:00+01:00' }
    assert.deepEqual(rentalStatus(lent, today), { kind: 'lent', days: 3, handedOver: true })
    assert.equal(rentalStatus({ ...lent, return_date: '2026-12-15' }, today).kind, 'due_today')
    assert.deepEqual(rentalStatus({ ...lent, return_date: '2026-12-12' }, today), { kind: 'overdue', days: -3, handedOver: true })
})

test('Ausleihen der Kasse nach Stand und Suchtext filtern', () => {
    const today = '2026-12-15'
    const rentals = [
        { id: 1, external_name: 'Mara Lind', name: 'Verleih: Mara Lind', issue_date: '2026-12-20', return_date: '2026-12-22', handed_over_at: null, articles: [{ name: 'Frack' }] },
        { id: 2, external_name: 'Freie Bühne', name: 'Sommerstück', issue_date: '2026-12-01', return_date: '2026-12-10', handed_over_at: 'x', articles: [{ name: 'Gehrock' }] },
        { id: 3, external_name: 'Tom', name: 'Probe', issue_date: '2026-12-14', return_date: '2026-12-15', handed_over_at: 'x', articles: [] },
    ]
    const ids = (options) => filterRentals(rentals, { today, ...options }).map((rental) => rental.id)

    assert.deepEqual(ids({}), [1, 2, 3])
    assert.deepEqual(ids({ filter: 'reserved' }), [1])
    assert.deepEqual(ids({ filter: 'lent' }), [2, 3])
    assert.deepEqual(ids({ filter: 'overdue' }), [2])
    assert.deepEqual(ids({ filter: 'today' }), [3])
    assert.deepEqual(ids({ search: 'gehrock' }), [2])
    assert.deepEqual(ids({ search: 'mara' }), [1])
    assert.deepEqual(ids({ search: '#3' }), [3])
    assert.deepEqual(ids({ filter: 'reserved', search: 'tom' }), [])
})

test('Zahlungsstand der Zeile geht vor dem geladenen Stand der Ausleihe', () => {
    const rental = { id: 7, paid_at: null, payment_method: null, pricing: { total: 39 } }
    const merged = withPayment(rental, { paid_at: '2026-12-15T10:00:00Z', payment_method: 'cash', payment_open: null })

    assert.equal(merged.id, 7)
    assert.equal(merged.payment_method, 'cash')
    // der Rückgabe-Dialog darf nach dem Bezahlt-Vermerk nichts mehr anmahnen, und umgekehrt
    assert.equal(paymentNotice(merged, merged.pricing.total), null)
    assert.equal(paymentNotice(withPayment({ ...rental, paid_at: 'x' }, { paid_at: null }), 39), 'unpaid')
})

test('Preis fehlt: Position ohne Preis, solange nicht bezahlt ist', () => {
    assert.equal(priceMissing({ unpriced_positions: 2 }), true)
    assert.equal(priceMissing({ unpriced_positions: 0 }), false)
    assert.equal(priceMissing({}), false)
    assert.equal(priceMissing({ unpriced_positions: 1, paid_at: '2026-12-15' }), false)
    // der Stand der Zeile zählt, nicht der geladene
    assert.equal(priceMissing({ unpriced_positions: 1 }, { paid_at: '2026-12-15' }), false)
})

test('Verspätungsgebühr: Tagespreis mal überfällige Tage, bei Pauschalpreis ohne Betrag', () => {
    const base = { handed_over_at: '2026-12-05', issue_date: '2026-12-05', return_date: '2026-12-11' }
    const perDay = { ...base, pricing: { price_mode: 'per_day', days: 7, subtotal: 80, discount: 10 } }

    assert.deepEqual(lateFeeSuggestion(perDay, '2026-12-15'), { days: 4, amount: 40 })
    assert.deepEqual(lateFeeSuggestion({ ...base, pricing: { price_mode: 'flat', days: 1, subtotal: 80 } }, '2026-12-15'), { days: 4, amount: null })
    assert.deepEqual(lateFeeSuggestion({ ...base, pricing: null }, '2026-12-15'), { days: 4, amount: null })
    // nicht überfällig oder nie abgeholt: kein Vorschlag
    assert.equal(lateFeeSuggestion(perDay, '2026-12-11'), null)
    assert.equal(lateFeeSuggestion({ ...perDay, handed_over_at: null }, '2026-12-15'), null)
})

test('Erinnern geht nur bei überfälligen Ausleihen mit E-Mail-Adresse', () => {
    const overdue = { handed_over_at: '2026-12-05', return_date: '2026-12-11', external_email: 'a@example.test' }

    assert.equal(canRemind(overdue, '2026-12-15'), true)
    assert.equal(canRemind({ ...overdue, external_email: ' ' }, '2026-12-15'), false)
    assert.equal(canRemind(overdue, '2026-12-11'), false)
    assert.equal(canRemind({ ...overdue, handed_over_at: null }, '2026-12-15'), false)
})
