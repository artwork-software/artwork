import test from 'node:test'
import assert from 'node:assert/strict'
import {
    filterLentRows,
    filterShopRequests,
    lentTotals,
} from '../../resources/js/Pages/IssueOfMaterial/Components/lentOverviewTools.js'

const rows = [
    { article_name: 'Gehrock', inventory_number: 'INV-7', external_name: 'Stadttheater', issue_name: 'Premiere', quantity: 2, overdue: false, price: 20 },
    { article_name: 'Zylinder', inventory_number: 'INV-9', external_name: 'Freie Bühne', issue_name: 'Gastspiel', quantity: 1, overdue: true, price: 25.5 },
    { article_name: 'Stock', inventory_number: null, external_name: 'Freie Bühne', issue_name: 'Gastspiel', quantity: 1, overdue: true, price: null },
]

test('lent positions are found by article, number, recipient or issue', () => {
    assert.deepEqual(filterLentRows(rows, 'geh').map((row) => row.article_name), ['Gehrock'])
    assert.deepEqual(filterLentRows(rows, ' inv-9 ').map((row) => row.article_name), ['Zylinder'])
    assert.equal(filterLentRows(rows, 'freie bühne').length, 2)
    assert.equal(filterLentRows(rows, 'premiere').length, 1)
    assert.equal(filterLentRows(rows, '').length, 3)
    assert.equal(filterLentRows(rows, 'nichts').length, 0)
    assert.deepEqual(filterLentRows(rows, '', true).map((row) => row.article_name), ['Zylinder', 'Stock'])
    assert.equal(filterLentRows(rows, 'geh', true).length, 0)
})

test('totals count pieces, overdue positions and prices, positions without price add nothing', () => {
    assert.deepEqual(lentTotals(rows), { pieces: 4, overdue: 2, price: 45.5 })
    assert.deepEqual(lentTotals([]), { pieces: 0, overdue: 0, price: 0 })
})

test('shop requests are found by number, name, organisation or e-mail', () => {
    const requests = [
        { id: 12, name: 'Mara Lind', organization: 'Freie Bühne', email: 'mara@example.test' },
        { id: 120, name: 'Jo Berg', organization: null, email: null },
    ]

    assert.deepEqual(filterShopRequests(requests, '12').map((request) => request.id), [12])
    assert.deepEqual(filterShopRequests(requests, 'Nr. 120').map((request) => request.id), [120])
    assert.deepEqual(filterShopRequests(requests, '#12').map((request) => request.id), [12])
    assert.deepEqual(filterShopRequests(requests, 'berg').map((request) => request.id), [120])
    assert.deepEqual(filterShopRequests(requests, 'bühne').map((request) => request.id), [12])
    assert.deepEqual(filterShopRequests(requests, 'example.test').map((request) => request.id), [12])
    assert.equal(filterShopRequests(requests, '  ').length, 2)
    assert.equal(filterShopRequests(requests, '999').length, 0)
})
