import test from 'node:test'
import assert from 'node:assert/strict'
import {
    emptyRentalIssue,
    groupRentals,
    paymentMethodLabel,
    rentalsWithArticle,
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
