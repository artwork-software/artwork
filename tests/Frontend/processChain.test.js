import assert from 'node:assert/strict'
import test from 'node:test'
import {
    describeDraftDerivation,
    formatLocalDate,
    formatLocalTime,
    formatMinutes,
    visibleFields,
    withDefaults,
} from '../../resources/js/Helper/processChain.js'

// Übersetzung wie vue-i18n: Platzhalter {name} werden ersetzt, der Schlüssel bleibt der Text
const t = (key, values = {}) => key.replace(/\{(\w+)\}/g, (match, name) => values[name] ?? match)

const schema = [
    {key: 'time_mode', default: 'times'},
    {key: 'start_mode', default: 'offset_end', show_if: {field: 'time_mode', in: ['times']}},
    {key: 'start_time', default: '09:00', show_if: {field: 'start_mode', in: ['fixed']}},
    {key: 'start_offset', default: 0, show_if: {field: 'start_mode', in: ['offset_start', 'offset_end']}},
]

test('fields depending on a hidden field stay hidden', () => {
    assert.deepEqual(visibleFields(schema, {time_mode: 'all_day', start_mode: 'fixed'}).map((field) => field.key), ['time_mode'])
    assert.deepEqual(
        visibleFields(schema, {time_mode: 'times', start_mode: 'fixed'}).map((field) => field.key),
        ['time_mode', 'start_mode', 'start_time']
    )
})

test('defaults are filled for visible fields and values of hidden fields are dropped', () => {
    assert.deepEqual(withDefaults(schema, {start_time: '11:00'}), {time_mode: 'times', start_mode: 'offset_end', start_offset: 0})
    assert.deepEqual(withDefaults(schema, {time_mode: 'all_day', start_offset: 30}), {time_mode: 'all_day'})
})

test('local date and time are shown in the german format', () => {
    assert.equal(formatLocalDate('2027-03-12 22:30'), '12.03.2027')
    assert.equal(formatLocalTime('2027-03-12 22:30'), '22:30')
    assert.equal(formatMinutes(150), '2:30')
})

test('the derivation names the reference event and ends with exactly one full stop', () => {
    const draft = {
        start_local: '2027-03-12 22:30',
        end_local: '2027-03-13 00:30',
        reference: {kind: 'previous', event_name: 'Hamlet', start_local: '2027-03-12 19:30', end_local: '2027-03-12 22:30'},
        derivation: {day_offset: 0, time_mode: 'times', start: {mode: 'offset_end', minutes: 0}, end: {mode: 'duration', minutes: 120}},
    }
    const text = describeDraftDerivation(draft, (key, values) => (key === 'after a duration of {duration}' ? `nach einer Dauer von ${values.duration} Std.` : t(key, values)))

    assert.match(text, /^Calculated from the previous event /)
    assert.match(text, /Hamlet/)
    assert.ok(text.endsWith('Std.'))
    assert.ok(!text.endsWith('..'))
    assert.equal(describeDraftDerivation({}, t), '')
})
