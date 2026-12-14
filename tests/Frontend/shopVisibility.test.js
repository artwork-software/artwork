import test from 'node:test'
import assert from 'node:assert/strict'
import { shopVisibility } from '../../resources/js/Pages/Inventory/Components/Article/shopVisibility.js'

test('an article of a released category is visible', () => {
    assert.deepEqual(shopVisibility({ show_in_shop: true, category: { show_in_shop: true } }), { visible: true, reason: null })
    // ältere Daten ohne den Schalter am Artikel gelten als sichtbar
    assert.equal(shopVisibility({ category: { show_in_shop: 1 } }).visible, true)
})

test('the reason names what keeps the article out of the shop', () => {
    assert.equal(shopVisibility({ show_in_shop: false, category: { show_in_shop: true } }).reason, 'It is switched off for this article.')
    assert.equal(shopVisibility({ show_in_shop: 0, category: { show_in_shop: true } }).visible, false)
    assert.equal(shopVisibility({ show_in_shop: true, category: { show_in_shop: false } }).reason, 'Its category is not released for the shop.')
    assert.equal(shopVisibility({ show_in_shop: true, category: null }).visible, false)
    assert.equal(shopVisibility({ show_in_shop: true, deleted_at: '2026-11-01', category: { show_in_shop: true } }).reason, 'The article is in the trash.')
    assert.equal(shopVisibility(null).visible, false)
})
