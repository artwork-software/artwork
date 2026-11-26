import test from 'node:test'
import assert from 'node:assert/strict'
import {
    deviatesFromSuggestion,
    discountAmount,
    isSameDiscount,
    issueTotals,
    rentalDays,
} from '../../resources/js/Pages/Inventory/Pricing/inventoryPricing.js'

test('rental days include pick-up and return day, flat prices count once', () => {
    assert.equal(rentalDays('per_day', '2026-12-10', '2026-12-12'), 3)
    assert.equal(rentalDays('per_day', '2026-12-10', '2026-12-10'), 1)
    assert.equal(rentalDays('per_day', '2026-10-24', '2026-10-26'), 3) // über die Zeitumstellung
    assert.equal(rentalDays('flat', '2026-12-10', '2026-12-20'), 1)
    assert.equal(rentalDays('per_day', '', '2026-12-20'), 1)
})

test('a discount never lowers the base below zero', () => {
    assert.equal(discountAmount(72, { type: 'amount', value: 5 }), 5)
    assert.equal(discountAmount(67, { type: 'percent', value: 10 }), 6.7)
    assert.equal(discountAmount(10, { type: 'amount', value: 500 }), 10)
    assert.equal(discountAmount(10, { type: 'percent', value: 250 }), 10)
    assert.equal(discountAmount(10, null), 0)
    assert.equal(discountAmount(10, { type: 'percent', value: '' }), 0)
})

test('issue totals match the server calculation', () => {
    const totals = issueTotals(
        [
            { quantity: 2, unit_price: 12, discount: { type: 'amount', value: 5 } },
            { quantity: 1, unit_price: null, discount: null },
        ],
        {
            priceMode: 'per_day',
            issueDate: '2026-12-10',
            returnDate: '2026-12-12',
            discount: { type: 'percent', value: 10 },
        }
    )

    assert.equal(totals.days, 3)
    assert.equal(totals.lines[0].gross, 72)
    assert.equal(totals.lines[1].priced, false)
    assert.equal(totals.subtotal, 67)
    assert.equal(totals.discount, 6.7)
    assert.equal(totals.total, 60.3)
    assert.equal(totals.hasPrices, true)
})

test('an issue without prices has no totals', () => {
    const totals = issueTotals([{ quantity: 3, unit_price: '', discount: null }], { priceMode: 'flat' })

    assert.equal(totals.hasPrices, false)
    assert.equal(totals.total, 0)
})

test('typed prices with a comma are understood and compared to the suggestion', () => {
    assert.equal(issueTotals([{ quantity: 1, unit_price: '12,50', discount: null }], { priceMode: 'flat' }).total, 12.5)
    assert.equal(deviatesFromSuggestion('12,50', 12.5), false)
    assert.equal(deviatesFromSuggestion(12, 10), true)
    assert.equal(deviatesFromSuggestion(12, null), false)
    assert.equal(deviatesFromSuggestion('', 10), false)
})

test('a discount is recognised as the template it came from', () => {
    const template = { id: 'a', name: 'Anprobe', type: 'percent', value: 50 }

    assert.equal(isSameDiscount({ name: 'Anprobe', type: 'percent', value: '50' }, template), true)
    assert.equal(isSameDiscount({ name: 'Anprobe', type: 'amount', value: 50 }, template), false)
    assert.equal(isSameDiscount(null, template), false)
})

test('the unit price is rounded to cents before multiplying, like on the server', () => {
    const totals = issueTotals([{ quantity: 2, unit_price: 0.125, discount: null }], { priceMode: 'flat' })

    assert.equal(totals.lines[0].gross, 0.26)
    assert.equal(totals.total, 0.26)
})

test('free positions are added after the discount and incomplete rows do not count', () => {
    const totals = issueTotals(
        [{ unit_price: 12, quantity: 1, discount: null }],
        {
            priceMode: 'flat',
            discount: { type: 'percent', value: 50 },
            charges: [{ name: 'Reinigung', amount: '15' }, { name: 'Verspätung', amount: 7.5 }, { name: '', amount: '' }, { name: 'Minus', amount: -3 }],
        }
    )

    assert.equal(totals.subtotal, 12)
    assert.equal(totals.discount, 6)
    assert.equal(totals.chargesTotal, 22.5)
    assert.equal(totals.total, 28.5)

    const onlyCharges = issueTotals([{ unit_price: null, quantity: 1 }], { priceMode: 'flat', charges: [{ name: 'Pauschale', amount: 40 }] })
    assert.equal(onlyCharges.hasPrices, true)
    assert.equal(onlyCharges.total, 40)
    assert.equal(issueTotals([], { priceMode: 'flat' }).chargesTotal, 0)
})
