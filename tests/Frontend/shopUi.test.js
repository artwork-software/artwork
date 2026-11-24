import test from 'node:test'
import assert from 'node:assert/strict'
import {
    activeFilterCount,
    dropPastPeriod,
    localToday,
    readableTextColor,
} from '../../resources/js/Pages/Shop/Composables/shopUi.js'

test('today is taken from the local clock, not from UTC', () => {
    assert.equal(localToday(new Date(2026, 11, 1, 0, 30)), '2026-12-01')
    assert.equal(localToday(new Date(2027, 0, 9, 23, 59)), '2027-01-09')
})

test('text on a brand colour stays readable', () => {
    assert.equal(readableTextColor('#1F3A5F'), '#FFFFFF')
    assert.equal(readableTextColor('#000000'), '#FFFFFF')
    assert.equal(readableTextColor('#FFE600'), '#1C1F24')
    assert.equal(readableTextColor('#FFFFFF'), '#1C1F24')
    assert.equal(readableTextColor('#eb7a3d'), '#1C1F24')
    assert.equal(readableTextColor('keine farbe'), '#FFFFFF')
})

test('a remembered period that already started is dropped', () => {
    const cart = { items: { 5: 1 }, start_date: '2026-11-20', end_date: '2026-11-25' }

    assert.deepEqual(dropPastPeriod(cart, '2026-12-01'), { items: { 5: 1 }, start_date: null, end_date: null })
    assert.equal(dropPastPeriod(cart, '2026-11-20'), cart)
    assert.equal(dropPastPeriod({ items: {}, start_date: null, end_date: null }, '2026-12-01').start_date, null)
})

test('the filter button counts category, period and each property once', () => {
    assert.equal(activeFilterCount({ category: null, start_date: null, properties: {} }), 0)
    assert.equal(activeFilterCount({ category: 3, sub_category: 9, start_date: '2026-12-10', properties: { 7: 'M', 8: 'Gut' } }), 4)
})
