import test from 'node:test'
import assert from 'node:assert/strict'
import {
    ENTRY_KINDS,
    filterEntryRows,
    isDuplicateNumber,
    toEntryRows,
} from '../../resources/js/Pages/BudgetSettingsAccountManagement/Components/entryKinds.js'
import {
    isDuplicateName,
    matchesQuery,
    namesExcept,
    sortByName,
} from '../../resources/js/Artwork/Settings/settingsList.js'

const accounts = [
    {id: 1, account_number: '4711', title: 'Honorare', is_account_for_revenue: false},
    {id: 2, account_number: '80', title: 'Ticketerlöse', is_account_for_revenue: true},
    {id: 3, account_number: '500', title: 'Technik', is_account_for_revenue: false},
]

test('toEntryRows sortiert Nummern als Zahlen und trägt die Verwendung ein', () => {
    const rows = toEntryRows(accounts, 'account', {'4711': 3})

    assert.deepEqual(rows.map((row) => row.number), ['80', '500', '4711'])
    assert.equal(rows.find((row) => row.number === '4711').rows, 3)
    assert.equal(rows.find((row) => row.number === '80').rows, 0)
    assert.equal(rows.find((row) => row.number === '80').isRevenue, true)
})

test('toEntryRows liest Kostenstellen über ihr eigenes Nummernfeld', () => {
    const rows = toEntryRows([{id: 9, cost_unit_number: 'K-1', title: 'Bühne'}], 'cost_unit', {'K-1': 2})

    assert.equal(ENTRY_KINDS.cost_unit.numberField, 'cost_unit_number')
    assert.deepEqual(rows.map((row) => [row.number, row.title, row.rows]), [['K-1', 'Bühne', 2]])
})

test('filterEntryRows sucht in Nummer und Bezeichnung ohne Rücksicht auf Großschreibung', () => {
    const rows = toEntryRows(accounts, 'account', {})

    assert.deepEqual(filterEntryRows(rows, 'TECH').map((row) => row.id), [3])
    assert.deepEqual(filterEntryRows(rows, '47').map((row) => row.id), [1])
    assert.deepEqual(filterEntryRows(rows, '  ').length, 3)
})

test('filterEntryRows trennt Ausgabe- und Einnahmekonten', () => {
    const rows = toEntryRows(accounts, 'account', {})

    assert.deepEqual(filterEntryRows(rows, '', 'revenue').map((row) => row.id), [2])
    assert.deepEqual(filterEntryRows(rows, '', 'expense').map((row) => row.id), [3, 1])
    assert.deepEqual(filterEntryRows(rows, 'honorar', 'revenue'), [])
})

test('isDuplicateNumber erkennt vergebene Nummern, aber nicht den bearbeiteten Eintrag', () => {
    const rows = toEntryRows(accounts, 'account', {})

    assert.equal(isDuplicateNumber(rows, ' 4711 '), true)
    assert.equal(isDuplicateNumber(rows, '4711', 1), false)
    assert.equal(isDuplicateNumber(rows, '9999'), false)
    assert.equal(isDuplicateNumber(rows, ''), false)
})

test('isDuplicateName vergleicht ohne Leerzeichen am Rand und ohne Großschreibung', () => {
    assert.equal(isDuplicateName(['Förderung', 'Sponsoring'], '  förderung '), true)
    assert.equal(isDuplicateName(['Förderung'], 'Spende'), false)
    assert.equal(isDuplicateName(['Förderung'], '   '), false)
})

test('namesExcept lässt den bearbeiteten Eintrag aus', () => {
    const items = [{id: 1, name: 'A'}, {id: 2, name: 'B'}]

    assert.deepEqual(namesExcept(items, 1), ['B'])
    assert.deepEqual(namesExcept(items), ['A', 'B'])
})

test('matchesQuery und sortByName arbeiten auf frei wählbaren Feldern', () => {
    const items = [{id: 1, name: 'Saal 10'}, {id: 2, name: 'Saal 2'}, {id: 3, name: 'Foyer'}]

    assert.deepEqual(matchesQuery(items, 'saal').map((item) => item.id), [1, 2])
    assert.deepEqual(matchesQuery(items, '').length, 3)
    assert.deepEqual(sortByName(items).map((item) => item.name), ['Foyer', 'Saal 2', 'Saal 10'])
})
