import test from 'node:test'
import assert from 'node:assert/strict'
import {
    calendarWeeks,
    dayState,
    isInRange,
    monthOf,
    selectDay,
    shiftMonth,
} from '../../resources/js/Pages/Shop/Composables/shopCalendar.js'

const monthDays = (month, count) => Array.from({ length: count }, (_, index) => ({
    date: `${month}-${String(index + 1).padStart(2, '0')}`,
    available: 1,
}))

test('months shift across the turn of the year', () => {
    assert.equal(shiftMonth('2026-12', 1), '2027-01')
    assert.equal(shiftMonth('2027-01', -1), '2026-12')
    assert.equal(shiftMonth('2026-06', 14), '2027-08')
    assert.equal(shiftMonth('2026-06', 0), '2026-06')
    assert.equal(monthOf('2026-12-10'), '2026-12')
})

test('weeks start on Monday and are padded to full rows', () => {
    // der 1. Dezember 2026 ist ein Dienstag
    const december = calendarWeeks(monthDays('2026-12', 31))
    assert.equal(december.length, 5)
    assert.equal(december[0][0], null)
    assert.equal(december[0][1].date, '2026-12-01')
    assert.equal(december[4][3].date, '2026-12-31')
    assert.equal(december[4][4], null)
    assert.ok(december.every((week) => week.length === 7))

    // der 1. Februar 2027 ist ein Montag, der 28. ein Sonntag: genau vier volle Wochen
    const february = calendarWeeks(monthDays('2027-02', 28))
    assert.equal(february.length, 4)
    assert.equal(february[0][0].date, '2027-02-01')
    assert.equal(february[3][6].date, '2027-02-28')

    // der 1. November 2026 ist ein Sonntag: sechs führende leere Zellen
    assert.equal(calendarWeeks(monthDays('2026-11', 30))[0][6].date, '2026-11-01')
    assert.deepEqual(calendarWeeks([]), [])
})

test('a day is past, booked, partly booked or free', () => {
    assert.equal(dayState(null, 2), 'past')
    assert.equal(dayState(undefined, 2), 'past')
    assert.equal(dayState(0, 2), 'none')
    assert.equal(dayState(1, 2), 'partial')
    assert.equal(dayState(2, 2), 'free')
    assert.equal(dayState(1, 1), 'free')
    assert.equal(dayState(0, 0), 'none')
})

test('two taps choose a period, an earlier day or a third tap starts over', () => {
    const empty = { start: '', end: '', awaitingEnd: false }
    const first = selectDay(empty, '2026-12-10')
    assert.deepEqual(first, { start: '2026-12-10', end: '2026-12-10', awaitingEnd: true })

    const second = selectDay(first, '2026-12-12')
    assert.deepEqual(second, { start: '2026-12-10', end: '2026-12-12', awaitingEnd: false })
    assert.deepEqual(selectDay(first, '2026-12-10'), { start: '2026-12-10', end: '2026-12-10', awaitingEnd: false })

    assert.deepEqual(selectDay(first, '2026-12-08'), { start: '2026-12-08', end: '2026-12-08', awaitingEnd: true })
    assert.deepEqual(selectDay(second, '2026-12-20'), { start: '2026-12-20', end: '2026-12-20', awaitingEnd: true })
})

test('a day lies within the chosen period or not', () => {
    assert.equal(isInRange('2026-12-11', '2026-12-10', '2026-12-12'), true)
    assert.equal(isInRange('2026-12-13', '2026-12-10', '2026-12-12'), false)
    assert.equal(isInRange('2026-12-10', '2026-12-10', ''), true)
    assert.equal(isInRange('2026-12-10', '', ''), false)
})
