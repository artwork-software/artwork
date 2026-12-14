import test from 'node:test'
import assert from 'node:assert/strict'
import { attachPiece, detachPiece, hasPiece, initialPieces, pieceLabel } from '../../resources/js/Pages/IssueOfMaterial/Components/issuePieces.js'

test('pieces come from the preset of a shop request or from the stored issue', () => {
    assert.deepEqual(initialPieces({ id: 5, pieces: [{ id: '9', name: 'Frack B' }] }), [{ id: 9, name: 'Frack B', inventory_number: null }])
    assert.deepEqual(initialPieces({ id: 5 }, { 5: [{ id: 3, name: 'A', inventory_number: 'INV-3' }] }), [{ id: 3, name: 'A', inventory_number: 'INV-3' }])
    assert.deepEqual(initialPieces({ id: 5 }, {}), [])
    assert.deepEqual(initialPieces({ id: 5 }, undefined), [])
})

test('a scanned piece is attached once and raises the quantity only when needed', () => {
    const entry = { id: 5, quantity: 2, pieces: [] }

    assert.equal(attachPiece(entry, { id: 9, name: 'A' }), true)
    assert.equal(entry.quantity, 2)
    assert.equal(attachPiece(entry, { id: 9, name: 'A' }), false)
    assert.equal(attachPiece(entry, { id: 10, name: 'B' }), true)
    assert.equal(attachPiece(entry, { id: 11, name: 'C' }), true)
    assert.equal(entry.quantity, 3)
    assert.deepEqual(entry.detailed_article_ids, [9, 10, 11])
    assert.equal(hasPiece(entry, { id: '10' }), true)
    assert.equal(hasPiece(entry, null), false)
})

test('a piece can be taken off again', () => {
    const entry = { id: 5, quantity: 2, pieces: [{ id: 9, name: 'A' }, { id: 10, name: 'B' }], detailed_article_ids: [9, 10] }

    detachPiece(entry, 9)
    assert.deepEqual(entry.detailed_article_ids, [10])
    assert.equal(entry.quantity, 2)
})

test('a piece is shown by its inventory number, else by its name', () => {
    assert.equal(pieceLabel({ id: 1, name: 'Frack A', inventory_number: 'INV-1' }), 'INV-1')
    assert.equal(pieceLabel({ id: 1, name: 'Frack A', inventory_number: null }), 'Frack A')
    assert.equal(pieceLabel({ id: 7, name: '' }), '#7')
})
