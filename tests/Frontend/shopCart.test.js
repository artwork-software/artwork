import test from 'node:test'
import assert from 'node:assert/strict'
import {
    addPieceToCart,
    addToCart,
    cartCount,
    cartItems,
    decodeCartLink,
    emptyCart,
    encodeCartLink,
    mergeCartLink,
    normalizeCart,
    parseCart,
    removeFromCart,
    setQuantity,
} from '../../resources/js/Pages/Shop/Composables/shopCart.js'

test('adding the same article twice adds up the quantity', () => {
    let cart = addToCart(emptyCart(), 7)
    cart = addToCart(cart, 7, 2)
    cart = addToCart(cart, 9)

    assert.deepEqual(cart.items, { 7: 3, 9: 1 })
    assert.equal(cartCount(cart), 4)
    assert.deepEqual(cartItems(cart), [{ id: 7, quantity: 3, pieces: [] }, { id: 9, quantity: 1, pieces: [] }])
})

test('a quantity of zero or nonsense removes the article', () => {
    const cart = addToCart(addToCart(emptyCart(), 7, 2), 9)

    assert.deepEqual(setQuantity(cart, 7, 0).items, { 9: 1 })
    assert.deepEqual(setQuantity(cart, 7, 'abc').items, { 9: 1 })
    assert.deepEqual(removeFromCart(cart, 9).items, { 7: 2 })
    assert.deepEqual(setQuantity(cart, 7, 5000).items, { 7: 999, 9: 1 })
})

test('broken or foreign storage content becomes an empty cart', () => {
    assert.deepEqual(parseCart('{not json'), emptyCart())
    assert.deepEqual(parseCart(null), emptyCart())
    assert.deepEqual(parseCart('"text"'), emptyCart())
    assert.deepEqual(
        normalizeCart({ items: { 5: 2, x: 1, 6: -1, 7: '3' }, start_date: '2027-01-10', end_date: 'tomorrow' }),
        { items: { 5: 2, 7: 3 }, pieces: {}, start_date: '2027-01-10', end_date: null }
    )
})

test('an end date before the start date is dropped', () => {
    const cart = normalizeCart({ items: {}, start_date: '2027-01-10', end_date: '2027-01-05' })

    assert.equal(cart.end_date, null)
    assert.equal(normalizeCart({ items: {}, start_date: '2027-01-10', end_date: '2027-01-10' }).end_date, '2027-01-10')
})

test('a scanned piece joins the cart once and raises the quantity only when needed', () => {
    let cart = addPieceToCart(emptyCart(), 5, { id: 9, name: 'Frack A' })
    assert.equal(cart.items[5], 1)
    assert.deepEqual(cart.pieces[5], [{ id: 9, name: 'Frack A' }])

    cart = addPieceToCart(cart, 5, { id: 9, name: 'Frack A' })
    assert.equal(cart.items[5], 1)

    cart = addPieceToCart(cart, 5, { id: 10, name: 'Frack B' })
    assert.equal(cart.items[5], 2)
    assert.deepEqual(cartItems(cart), [{ id: 5, quantity: 2, pieces: [9, 10] }])

    // weniger Menge als Stücke: überzählige Stücke fallen weg, ohne Artikel auch die Stücke
    cart = setQuantity(cart, 5, 1)
    assert.deepEqual(cart.pieces[5], [{ id: 9, name: 'Frack A' }])
    assert.deepEqual(setQuantity(cart, 5, 0).pieces, {})
})

test('stored pieces are cleaned: no duplicates, no foreign articles, no broken entries', () => {
    const cart = normalizeCart({
        items: { 5: 2 },
        pieces: { 5: [{ id: 9, name: 'A' }, { id: 9, name: 'A' }, { id: 'x' }, { id: 10 }, { id: 11, name: 'C' }], 7: [{ id: 1, name: 'fremd' }], 8: 'kaputt' },
    })

    assert.deepEqual(cart.pieces, { 5: [{ id: 9, name: 'A' }, { id: 10, name: '' }] })
})

test('a shared link carries articles and quantities and merges into an existing cart', () => {
    const cart = { ...emptyCart(), items: { 5: 2, 7: 1 } }

    assert.equal(encodeCartLink(cart), '5x2,7x1')
    assert.deepEqual(decodeCartLink('5x2,7x1'), { 5: 2, 7: 1 })
    assert.deepEqual(decodeCartLink('5x2, kaputt,0x3,9x0,12x1000,8x3'), { 5: 2, 8: 3 })
    assert.deepEqual(decodeCartLink(null), {})

    const merged = mergeCartLink({ ...emptyCart(), items: { 5: 3, 9: 1 } }, { 5: 2, 7: 1 })
    assert.deepEqual(merged.items, { 5: 3, 7: 1, 9: 1 })
})
