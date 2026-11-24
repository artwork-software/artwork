import test from 'node:test'
import assert from 'node:assert/strict'
import {
    addToCart,
    cartCount,
    cartItems,
    emptyCart,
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
    assert.deepEqual(cartItems(cart), [{ id: 7, quantity: 3 }, { id: 9, quantity: 1 }])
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
        { items: { 5: 2, 7: 3 }, start_date: '2027-01-10', end_date: null }
    )
})

test('an end date before the start date is dropped', () => {
    const cart = normalizeCart({ items: {}, start_date: '2027-01-10', end_date: '2027-01-05' })

    assert.equal(cart.end_date, null)
    assert.equal(normalizeCart({ items: {}, start_date: '2027-01-10', end_date: '2027-01-10' }).end_date, '2027-01-10')
})
