import test from 'node:test'
import assert from 'node:assert/strict'
import {
    blockingReason,
    duplicateValues,
    emptyPrice,
    flagAvailable,
    isDuplicate,
    removedValues,
    renamesWithUsage,
    selectRenames,
    selectRow,
    selectValues,
    storedPrice,
    toSelectRows,
    unlistedValues,
    valuePrices,
} from '../../resources/js/Pages/InventorySetting/Components/Properties/propertyForm.js'

test('toSelectRows merkt sich den gespeicherten Wert je Zeile', () => {
    const rows = toSelectRows(['Rot', 'Blau'])

    assert.deepEqual(rows.map((row) => [row.value, row.original]), [['Rot', 'Rot'], ['Blau', 'Blau']])
    assert.notEqual(rows[0].key, rows[1].key)
    assert.deepEqual(toSelectRows(null), [])
})

test('selectValues räumt Leerraum und leere Zeilen ab', () => {
    const rows = [selectRow(' Rot '), selectRow(''), selectRow('   '), selectRow('Blau')]

    assert.deepEqual(selectValues(rows), ['Rot', 'Blau'])
})

test('selectRenames meldet nur geänderte gespeicherte Werte', () => {
    const rows = toSelectRows(['Rot', 'Blau', 'Grün'])
    rows[0].value = 'Dunkelrot'
    rows[1].value = ' Blau '
    rows[2].value = ''
    rows.push(selectRow('Gelb'))

    assert.deepEqual(selectRenames(rows), [{from: 'Rot', to: 'Dunkelrot'}])
})

test('ein Tausch zweier Werte ergibt zwei Umbenennungen', () => {
    const rows = toSelectRows(['A', 'B'])
    rows[0].value = 'B'
    rows[1].value = 'A'

    assert.deepEqual(selectRenames(rows), [{from: 'A', to: 'B'}, {from: 'B', to: 'A'}])
    assert.deepEqual(removedValues(rows, ['A', 'B']), [])
})

test('removedValues nennt entfernte Werte mit der Zahl der Artikel', () => {
    const rows = toSelectRows(['Rot', 'Blau', 'Grün'])
    rows.splice(1, 1)
    rows[1].value = ''

    assert.deepEqual(removedValues(rows, ['Rot', 'Blau', 'Grün'], {Blau: 3}), [
        {value: 'Blau', articles: 3},
        {value: 'Grün', articles: 0},
    ])
})

test('ein umbenannter Wert gilt nicht als entfernt', () => {
    const rows = toSelectRows(['Rot'])
    rows[0].value = 'Dunkelrot'

    assert.deepEqual(removedValues(rows, ['Rot'], {Rot: 5}), [])
    assert.deepEqual(renamesWithUsage(rows, {Rot: 5}), [{from: 'Rot', to: 'Dunkelrot', articles: 5}])
})

test('ein gelöschter und neu getippter Wert gilt als behalten', () => {
    const rows = toSelectRows(['Rot'])
    rows.splice(0, 1)
    rows.push(selectRow('Rot'))

    assert.deepEqual(removedValues(rows, ['Rot'], {Rot: 2}), [])
    assert.deepEqual(selectRenames(rows), [])
})

test('duplicateValues ignoriert Groß- und Kleinschreibung und Leerraum', () => {
    const rows = [selectRow('Rot'), selectRow(' rot '), selectRow('Blau'), selectRow('')]
    const duplicates = duplicateValues(rows)

    assert.deepEqual([...duplicates], ['rot'])
    assert.equal(isDuplicate(rows[0], duplicates), true)
    assert.equal(isDuplicate(rows[2], duplicates), false)
    assert.equal(isDuplicate(rows[3], duplicates), false)
})

test('nach Dateien lässt sich nicht filtern', () => {
    assert.equal(flagAvailable('is_filterable', 'file'), false)
    assert.equal(flagAvailable('is_filterable', 'text'), true)
    assert.equal(flagAvailable('show_in_list', 'file'), true)
})

test('blockingReason nennt den ersten Grund oder null', () => {
    assert.equal(blockingReason({name: '  ', type: 'text', rows: []}), 'Enter a name.')
    assert.equal(blockingReason({name: 'Farbe', type: 'text', rows: []}), null)
    assert.equal(
        blockingReason({name: 'Farbe', type: 'selection', rows: [selectRow('')]}),
        'A selection needs at least one value.'
    )
    assert.equal(
        blockingReason({name: 'Farbe', type: 'selection', rows: [selectRow('Rot'), selectRow('ROT')]}),
        'Each selection value may only occur once.'
    )
    assert.equal(blockingReason({name: 'Farbe', type: 'selection', rows: [selectRow('Rot')]}), null)
})

test('unlistedValues nennt Werte der Artikel, die nicht in der Liste stehen', () => {
    const rows = toSelectRows(['Holz', 'Leder'])
    const usage = {Holz: 10, Metall: 17, Glas: 1, Stoff: 10, Leer: 0}

    assert.deepEqual(unlistedValues(rows, ['Holz', 'Leder'], usage), [
        {value: 'Metall', articles: 17},
        {value: 'Stoff', articles: 10},
        {value: 'Glas', articles: 1},
    ])
})

test('unlistedValues lässt gerade entfernte, umbenannte und neu getippte Werte aus', () => {
    const rows = toSelectRows(['Holz', 'Plastik'])
    rows[1].value = 'Kunststoff'
    rows.push(selectRow(' metall '))
    const usage = {Holz: 10, Plastik: 1, Leder: 2, Kunststoff: 2, Metall: 17, Glas: 1}

    // Leder wurde eben entfernt (eigener Hinweis), Plastik wird umbenannt, Kunststoff und Metall stehen in der Liste
    assert.deepEqual(unlistedValues(rows, ['Leder', 'Holz', 'Plastik'], usage), [{value: 'Glas', articles: 1}])
})

test('toSelectRows lässt leere Einträge aus dem Altbestand aus', () => {
    assert.deepEqual(toSelectRows(['Rot', null, '', '  ', 'Blau']).map((row) => row.value), ['Rot', 'Blau'])
})

test('nur das erste Vorkommen einer Dublette gilt als gespeichert', () => {
    const rows = toSelectRows(['A', 'A', 'C'])
    assert.deepEqual(rows.map((row) => row.original), ['A', null, 'C'])

    // Die Dublette umzutippen legt einen neuen Wert an und benennt nichts um
    rows[1].value = 'B'
    assert.deepEqual(selectRenames(rows), [])
    assert.deepEqual(selectValues(rows), ['A', 'B', 'C'])
})

test('eine reine Änderung der Schreibweise ist eine Umbenennung', () => {
    const rows = toSelectRows(['rot'])
    rows[0].value = 'Rot'
    assert.deepEqual(selectRenames(rows), [{from: 'rot', to: 'Rot'}])
})

test('valuePrices führt den Preis unter dem aktuellen Namen der Antwort und folgt der Reihenfolge', () => {
    const stored = [{value: 'PK 1', type: 'amount', amount: 20}, {value: 'PK 2', type: 'percent', amount: -10}]
    const rows = toSelectRows(['PK 1', 'PK 2', 'PK 3'])
    rows.forEach((row) => {
        row.price = storedPrice(stored, row.original)
    })

    // umbenennen, umsortieren, eine Zeile ohne Preis und eine neue leere Zeile
    rows[0].value = ' Preisklasse 1 '
    rows.reverse()
    rows.push(selectRow(''))

    assert.deepEqual(valuePrices('selection', rows, emptyPrice()), [
        {value: 'PK 2', type: 'percent', amount: -10},
        {value: 'Preisklasse 1', type: 'amount', amount: 20},
    ])
})

test('valuePrices kennt bei der Checkbox eine Regel und bei anderen Typen keine', () => {
    assert.deepEqual(valuePrices('checkbox', [], {type: 'percent', amount: '5'}), [{value: '1', type: 'percent', amount: 5}])
    assert.deepEqual(valuePrices('checkbox', [], emptyPrice()), [])
    assert.deepEqual(valuePrices('text', toSelectRows(['A']), {type: 'amount', amount: 3}), [])
})

test('storedPrice liefert für neue Zeilen und unbekannte Antworten einen leeren Preis', () => {
    assert.deepEqual(storedPrice([{value: 'A', type: 'amount', amount: 1}], null), emptyPrice())
    assert.deepEqual(storedPrice(null, 'A'), emptyPrice())
    assert.deepEqual(storedPrice([{value: 'A', type: 'amount', amount: 1}], 'A'), {type: 'amount', amount: 1})
})
