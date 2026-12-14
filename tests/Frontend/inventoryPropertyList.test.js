import test from 'node:test'
import assert from 'node:assert/strict'
import {
    activeFlags,
    filterRows,
    isFiltered,
    onlySystemProperties,
    placesOf,
    toRows,
    usageCounts,
} from '../../resources/js/Pages/InventorySetting/Components/Properties/propertyList.js'

const tree = [
    {
        id: 1,
        name: 'Licht',
        property_ids: [10],
        subcategories: [
            {id: 11, name: 'Scheinwerfer', property_ids: [20]},
            {id: 12, name: 'Kabel', property_ids: []},
        ],
    },
    {
        id: 2,
        name: 'Ton',
        property_ids: [],
        subcategories: [{id: 21, name: 'Mikrofone', property_ids: [10, 20]}],
    },
]

const properties = [
    {id: 10, name: 'Gewicht', type: 'number', is_filterable: true, is_deletable: true},
    {id: 20, name: 'Seriennummer', type: 'text', individual_value: true, tooltip_text: 'Typenschild', is_deletable: true},
    {id: 30, name: 'Maße', type: 'text', is_required: true, show_in_list: 1, is_deletable: true},
    {id: 40, name: 'Raum', type: 'room', is_deletable: false},
]

test('placesOf nennt die Kategorie einmal und Unterkategorien mit ihrem Pfad', () => {
    assert.deepEqual(placesOf(10, tree), ['Licht', 'Ton › Mikrofone'])
    assert.deepEqual(placesOf(20, tree), ['Licht › Scheinwerfer', 'Ton › Mikrofone'])
    assert.deepEqual(placesOf(30, tree), [])
})

test('placesOf verträgt fehlende Listen', () => {
    assert.deepEqual(placesOf(1, null), [])
    assert.deepEqual(placesOf(1, [{name: 'Ohne Listen'}]), [])
})

test('activeFlags liefert nur gesetzte Schalter in fester Reihenfolge', () => {
    assert.deepEqual(activeFlags(properties[2]).map((flag) => flag.field), ['is_required', 'show_in_list'])
    assert.deepEqual(activeFlags(properties[3]), [])
    assert.deepEqual(activeFlags(null), [])
})

test('toRows trägt Verwendung, Wertanzahl und Systemmarke zusammen', () => {
    const rows = toRows(properties, tree, {10: 4, 20: '7'})

    assert.equal(rows[0].articles, 4)
    assert.equal(rows[1].articles, 7)
    assert.equal(rows[2].articles, 0)
    assert.equal(rows[0].system, false)
    assert.equal(rows[3].system, true)
    assert.deepEqual(rows[0].places, ['Licht', 'Ton › Mikrofone'])
})

test('usageCounts zählt genutzte und ungenutzte Eigenschaften', () => {
    assert.deepEqual(usageCounts(toRows(properties, tree, {})), {all: 4, used: 2, unused: 2})
})

test('filterRows sucht in Name, Hinweistext und Verwendung', () => {
    const rows = toRows(properties, tree, {})
    const names = (filter) => filterRows(rows, filter).map((row) => row.property.name)

    assert.deepEqual(names({query: 'gew'}), ['Gewicht'])
    assert.deepEqual(names({query: 'TYPENSCHILD'}), ['Seriennummer'])
    assert.deepEqual(names({query: 'mikro'}), ['Gewicht', 'Seriennummer'])
    assert.deepEqual(names({query: '  '}), ['Gewicht', 'Seriennummer', 'Maße', 'Raum'])
})

test('filterRows kombiniert Suche und Verwendung', () => {
    const rows = toRows(properties, tree, {})
    const names = (filter) => filterRows(rows, filter).map((row) => row.property.name)

    assert.deepEqual(names({usage: 'used'}), ['Gewicht', 'Seriennummer'])
    assert.deepEqual(names({usage: 'unused'}), ['Maße', 'Raum'])
    assert.deepEqual(names({usage: 'unused', query: 'ma'}), ['Maße'])
    assert.deepEqual(names({usage: 'used', query: 'ma'}), [])
})

test('isFiltered erkennt Suche und Filter', () => {
    assert.equal(isFiltered({query: '', usage: 'all'}), false)
    assert.equal(isFiltered({query: '   ', usage: 'all'}), false)
    assert.equal(isFiltered({query: 'a', usage: 'all'}), true)
    assert.equal(isFiltered({query: '', usage: 'unused'}), true)
    assert.equal(isFiltered(), false)
})

test('onlySystemProperties erkennt die neue Instanz', () => {
    assert.equal(onlySystemProperties(toRows([properties[3]], tree, {})), true)
    assert.equal(onlySystemProperties(toRows(properties, tree, {})), false)
})
