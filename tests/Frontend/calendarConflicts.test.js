import assert from 'node:assert/strict'
import test from 'node:test'
import {
    conflictGroupIdByEventId,
    conflictGroups,
    eventIntervalOnDay,
    groupCellItemsByConflicts,
} from '../../resources/js/Components/Calendar/calendarConflicts.js'

const event = (id, start, end, allDay = false) => ({id, start, end, allDay})
const asItems = (...entries) => entries.map((data) => ({type: data.isShift ? 'shift' : 'event', data}))

test('events overlapping by one minute are a conflict', () => {
    const groups = conflictGroupIdByEventId([
        event(1, '2026-12-07 10:00', '2026-12-07 11:00'),
        event(2, '2026-12-07 10:59', '2026-12-07 12:00'),
    ])

    assert.equal(groups.size, 2)
    assert.equal(groups.get(1), groups.get(2))
})

test('events that directly follow each other are no conflict', () => {
    const groups = conflictGroupIdByEventId([
        event(1, '2026-12-07 10:00', '2026-12-07 11:00'),
        event(2, '2026-12-07 11:00', '2026-12-07 12:00'),
    ])

    assert.equal(groups.size, 0)
})

test('chained overlaps form one group, separate overlaps form separate groups', () => {
    const groups = conflictGroupIdByEventId([
        event(1, '2026-12-07 08:00', '2026-12-07 10:00'),
        event(2, '2026-12-07 09:30', '2026-12-07 11:00'),
        event(3, '2026-12-07 10:30', '2026-12-07 12:00'),
        event(4, '2026-12-07 12:00', '2026-12-07 13:00'),
        event(5, '2026-12-07 18:00', '2026-12-07 20:00'),
        event(6, '2026-12-07 19:00', '2026-12-07 19:30'),
    ])

    assert.equal(groups.get(1), groups.get(2))
    assert.equal(groups.get(2), groups.get(3))
    assert.equal(groups.has(4), false)
    assert.equal(groups.get(5), groups.get(6))
    assert.notEqual(groups.get(1), groups.get(5))
})

test('all-day events occupy the whole day', () => {
    const groups = conflictGroupIdByEventId([
        event(1, '2026-12-07 00:00', '2026-12-07 00:00', true),
        event(2, '2026-12-07 23:00', '2026-12-07 23:30'),
        event(3, '2026-12-08 09:00', '2026-12-08 10:00'),
    ])

    assert.equal(groups.get(1), groups.get(2))
    assert.equal(groups.has(3), false)
})

test('events across midnight conflict with events on the next day', () => {
    const groups = conflictGroupIdByEventId([
        event(1, '2026-12-07 22:00', '2026-12-08 02:00'),
        event(2, '2026-12-08 01:00', '2026-12-08 03:00'),
    ])

    assert.equal(groups.get(1), groups.get(2))
})

test('events without duration or with unreadable times are ignored', () => {
    const groups = conflictGroupIdByEventId([
        event(1, '2026-12-07 10:00', '2026-12-07 10:00'),
        event(2, '2026-12-07 09:00', '2026-12-07 11:00'),
        event(3, null, '2026-12-07 11:00'),
    ])

    assert.equal(groups.size, 0)
})

test('cell items keep their order and conflict groups take the place of their first event', () => {
    const shift = {id: 9, isShift: true}
    const items = asItems(
        event(1, '2026-12-07 08:00', '2026-12-07 09:00'),
        event(2, '2026-12-07 10:00', '2026-12-07 12:00'),
        shift,
        event(3, '2026-12-07 11:00', '2026-12-07 13:00'),
        event(4, '2026-12-07 14:00', '2026-12-07 15:00'),
    )

    const segments = groupCellItemsByConflicts(items)

    assert.deepEqual(segments.map((segment) => segment.conflict), [false, true, false, false])
    assert.deepEqual(segments[1].items.map((item) => item.data.id), [2, 3])
    assert.equal(segments[1].key, 'conflict-2-3')
    assert.deepEqual(segments[2].items, [{type: 'shift', data: shift}])
    assert.equal(segments[3].items[0].data.id, 4)
})

test('cell items are not grouped when the setting is off', () => {
    const items = asItems(
        event(1, '2026-12-07 10:00', '2026-12-07 12:00'),
        event(2, '2026-12-07 11:00', '2026-12-07 13:00'),
    )

    const segments = groupCellItemsByConflicts(items, false)

    assert.equal(segments.length, 2)
    assert.equal(segments.some((segment) => segment.conflict), false)
})

test('conflict groups list the events of each group', () => {
    const groups = conflictGroups([
        event(1, '2026-12-07 10:00', '2026-12-07 12:00'),
        event(2, '2026-12-07 13:00', '2026-12-07 14:00'),
        event(3, '2026-12-07 11:00', '2026-12-07 13:00'),
    ])

    assert.deepEqual(groups.map((group) => group.map((entry) => entry.id)), [[1, 3]])
})

test('the occupied part of an event on a given day is clipped to that day', () => {
    const overnight = event(1, '2026-12-07 22:00', '2026-12-08 02:00')

    assert.deepEqual(eventIntervalOnDay(overnight, '2026-12-07'), [1320, 1440])
    assert.deepEqual(eventIntervalOnDay(overnight, '2026-12-08'), [0, 120])
    assert.equal(eventIntervalOnDay(overnight, '2026-12-09'), null)
    assert.deepEqual(eventIntervalOnDay(event(2, '2026-12-07 00:00', '2026-12-07 00:00', true), '2026-12-07'), [0, 1440])
})
