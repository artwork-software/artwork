import test from 'node:test'
import assert from 'node:assert/strict'
import { changedConditions, returnRows } from '../../resources/js/Pages/IssueOfMaterial/Components/returnConditions.js'

const positions = [
    { article_id: 5, name: 'Frack', inventory_number: 'INV-5', quantity: 3, pieces: [{ id: 9, name: 'Frack A', inventory_number: 'INV-5-1' }, { id: 10, name: 'Frack B', inventory_number: null }] },
    { article_id: 6, name: 'Gehrock', inventory_number: 'INV-6', quantity: 2, pieces: [] },
]

test('every recorded piece gets its own row, the rest of a position one row', () => {
    const rows = returnRows(positions)

    assert.deepEqual(rows.map((row) => row.key), ['piece-9', 'piece-10', 'article-5', 'article-6'])
    assert.equal(rows[0].detail, 'INV-5-1')
    assert.equal(rows[1].detail, 'Frack B')
    assert.equal(rows[2].quantity, 1)
    assert.equal(rows[3].quantity, 2)
    assert.equal(rows[3].detail, 'INV-6')
    assert.deepEqual(returnRows(null), [])
})

test('a position whose pieces are all recorded has no rest row', () => {
    const rows = returnRows([{ article_id: 5, name: 'Frack', quantity: 1, pieces: [{ id: 9, name: 'A' }] }])

    assert.deepEqual(rows.map((row) => row.key), ['piece-9'])
})

test('only rows that differ from the ready status are sent', () => {
    const rows = returnRows(positions)
    const selected = { 'piece-9': 2, 'piece-10': 1, 'article-5': 1, 'article-6': '3' }

    assert.deepEqual(changedConditions(rows, selected, 1), [
        { article_id: 5, detailed_article_id: 9, status_id: 2 },
        { article_id: 6, detailed_article_id: null, status_id: 3 },
    ])
    assert.deepEqual(changedConditions(rows, {}, 1), [])
})

test('an article with single pieces but none recorded offers no status choice', () => {
    const rows = returnRows([{ article_id: 7, name: 'Frack', quantity: 1, pieces: [], is_detailed_quantity: true }])

    assert.equal(rows[0].selectable, false)
    assert.deepEqual(changedConditions(rows, { 'article-7': 2 }, 1), [])
    assert.equal(returnRows([{ article_id: 6, name: 'Gehrock', quantity: 1, pieces: [] }])[0].selectable, true)
})
