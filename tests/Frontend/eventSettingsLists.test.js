import test from 'node:test'
import assert from 'node:assert/strict'
import {
    defaultStatus,
    idsInOrder,
    isNewDuplicateName,
    needsSearch,
    orderChanged,
    statusOrderPayload,
} from '../../resources/js/Pages/Settings/EventType/eventSettingsLists.js'

const items = [{id: 3, name: 'Probe'}, {id: 1, name: 'Vorstellung'}, {id: 7, name: 'Aufbau'}]

test('Suche erscheint erst bei mehr als fünf Einträgen', () => {
    assert.equal(needsSearch([1, 2, 3, 4, 5]), false)
    assert.equal(needsSearch([1, 2, 3, 4, 5, 6]), true)
    assert.equal(needsSearch(undefined), false)
})

test('Reorder-Nutzlast für Typen und Eigenschaften sind die IDs in Anzeigereihenfolge', () => {
    assert.deepEqual(idsInOrder(items), [3, 1, 7])
})

test('Reorder-Nutzlast für Status nummeriert ab 1', () => {
    assert.deepEqual(statusOrderPayload(items), [
        {id: 3, order: 1},
        {id: 1, order: 2},
        {id: 7, order: 3},
    ])
})

test('orderChanged erkennt nur echte Umstellungen', () => {
    assert.equal(orderChanged(items, [...items]), false)
    assert.equal(orderChanged(items, [items[1], items[0], items[2]]), true)
    assert.equal(orderChanged(items, items.slice(0, 2)), true)
})

test('Dublette: anderer Eintrag mit gleichem Namen, ohne Rücksicht auf Schreibweise und Leerzeichen', () => {
    assert.equal(isNewDuplicateName(['Probe', 'Aufbau'], ' probe '), true)
    assert.equal(isNewDuplicateName(['Probe', 'Aufbau'], 'Konzert'), false)
    assert.equal(isNewDuplicateName(['Probe'], ''), false)
})

test('Unveränderter Name ist keine Dublette, auch wenn es ihn schon doppelt gibt', () => {
    assert.equal(isNewDuplicateName(['Probe'], 'Probe', 'Probe'), false)
    assert.equal(isNewDuplicateName(['Probe'], 'probe ', 'Probe'), false)
    assert.equal(isNewDuplicateName(['Probe'], 'Probe', 'Aufbau'), true)
})

test('defaultStatus findet den Standardstatus, auch bei 0/1 aus der Datenbank', () => {
    assert.equal(defaultStatus([{id: 1, default: 0}, {id: 2, default: 1}]).id, 2)
    assert.equal(defaultStatus([{id: 1, default: false}]), null)
    assert.equal(defaultStatus([]), null)
})
