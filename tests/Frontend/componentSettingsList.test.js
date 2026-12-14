import test from 'node:test'
import assert from 'node:assert/strict'
import {
    FILTER_ALL,
    FILTER_SYSTEM,
    FILTER_UNUSED,
    buildComponentRows,
    componentFilterOptions,
    filterComponentRows,
    firstError,
    isNewDuplicateName,
    orderChanged,
    tabComponentCount,
    usageLines,
    usageSummary,
    validFilter,
} from '../../resources/js/Pages/Settings/ComponentManagement/componentSettingsList.js'

const grouped = {
    TextField: [{id: 1, name: 'Spielort', type: 'TextField', data: {label: 'Ort der Aufführung'}}],
    DropDown: [
        {id: 2, name: 'Sparte', type: 'DropDown'},
        {id: 3, name: 'Förderung', type: 'DropDown'},
    ],
}
const special = [{id: 9, name: 'Calendar', type: 'CalendarTab', special: true}]
const usages = {
    1: [
        {tab: 'Allgemein', folder: null, sidebar: null},
        {tab: 'Allgemein', folder: 'Details', sidebar: null},
        {tab: 'Technik', folder: null, sidebar: 'Infos'},
    ],
    9: [{tab: 'Kalender', folder: null, sidebar: null}],
}
const translate = (key) => ({Calendar: 'Kalender', DropDown: 'Auswahlliste', TextField: 'Textfeld'}[key] ?? key)
const rows = buildComponentRows(grouped, special, usages, translate)

test('Zeilen: eigene und Systemkomponenten in einer nach Namen sortierten Liste', () => {
    assert.deepEqual(rows.map((row) => row.displayName), ['Förderung', 'Kalender', 'Sparte', 'Spielort'])
    assert.equal(rows.find((row) => row.id === 9).special, true)
    assert.equal(rows.find((row) => row.id === 2).typeLabel, 'Auswahlliste')
    assert.equal(rows.find((row) => row.id === 1).usages.length, 3)
    assert.deepEqual(rows.find((row) => row.id === 3).usages, [])
})

test('Systemkomponente ohne ID bekommt trotzdem einen eindeutigen Schlüssel', () => {
    const [row] = buildComponentRows({}, [{name: 'Budget', type: 'BudgetTab'}])
    assert.equal(row.key, 'BudgetTab:Budget')
})

test('Verwendung: Zahl der Einsatzorte, Tabs, Ordner und Seitenleisten', () => {
    assert.deepEqual(usageSummary(usages[1]), {total: 3, tabs: 2, folders: 1, sidebars: 1})
    assert.deepEqual(usageSummary(undefined), {total: 0, tabs: 0, folders: 0, sidebars: 0})
    assert.deepEqual(usageLines(usages[1], {folder: 'Ordner', sidebar: 'Seitenleiste'}), [
        'Allgemein',
        'Allgemein → Ordner „Details“',
        'Technik → Seitenleiste „Infos“',
    ])
})

test('Filterchips: alle, vorhandene Typen mit Zahl, System und unbenutzt', () => {
    const options = componentFilterOptions(rows, {all: 'Alle', system: 'System', unused: 'Unbenutzt'})
    assert.deepEqual(options, [
        {value: FILTER_ALL, label: 'Alle', count: 4},
        {value: 'type:DropDown', label: 'Auswahlliste', count: 2},
        {value: 'type:TextField', label: 'Textfeld', count: 1},
        {value: FILTER_SYSTEM, label: 'System', count: 1},
        {value: FILTER_UNUSED, label: 'Unbenutzt', count: 2},
    ])
})

test('Filterchips ohne System- und ohne unbenutzte Komponenten', () => {
    const used = buildComponentRows({TextField: grouped.TextField}, [], usages)
    assert.deepEqual(componentFilterOptions(used).map((option) => option.value), [FILTER_ALL, 'type:TextField'])
})

test('Filter nach Typ, System und unbenutzt', () => {
    assert.deepEqual(filterComponentRows(rows, 'type:DropDown').map((row) => row.id), [3, 2])
    assert.deepEqual(filterComponentRows(rows, FILTER_SYSTEM).map((row) => row.id), [9])
    assert.deepEqual(filterComponentRows(rows, FILTER_UNUSED).map((row) => row.id), [3, 2])
    assert.equal(filterComponentRows(rows, FILTER_ALL).length, 4)
})

test('Suche findet Name, Typ und den Titel im Projekt, ohne Rücksicht auf Schreibweise', () => {
    assert.deepEqual(filterComponentRows(rows, FILTER_ALL, ' kalen ').map((row) => row.id), [9])
    assert.deepEqual(filterComponentRows(rows, FILTER_ALL, 'auswahl').map((row) => row.id), [3, 2])
    assert.deepEqual(filterComponentRows(rows, FILTER_ALL, 'aufführung').map((row) => row.id), [1])
    assert.deepEqual(filterComponentRows(rows, 'type:DropDown', 'spart').map((row) => row.id), [2])
    assert.deepEqual(filterComponentRows(rows, FILTER_SYSTEM, 'spart'), [])
})

test('Ein weggefallener Filter fällt auf „alle“ zurück', () => {
    const options = componentFilterOptions(rows)
    assert.equal(validFilter('type:DropDown', options), 'type:DropDown')
    assert.equal(validFilter('type:Title', options), FILTER_ALL)
})

test('Dublette: nur neue oder geänderte Namen werden geprüft', () => {
    assert.equal(isNewDuplicateName(['Sparte', 'Spielort'], ' sparte '), true)
    assert.equal(isNewDuplicateName(['Sparte', 'Spielort'], 'Genre'), false)
    assert.equal(isNewDuplicateName(['Sparte'], 'Sparte', 'sparte'), false)
    assert.equal(isNewDuplicateName(['Sparte'], 'Sparte', 'Genre'), true)
    assert.equal(isNewDuplicateName(undefined, 'Sparte'), false)
    assert.equal(isNewDuplicateName(['Sparte'], '   '), false)
})

test('orderChanged erkennt nur echte Umstellungen', () => {
    const items = [{id: 1}, {id: 2}, {id: 3}]
    assert.equal(orderChanged(items, [...items]), false)
    assert.equal(orderChanged(items, [items[1], items[0], items[2]]), true)
    assert.equal(orderChanged(items, items.slice(0, 2)), true)
})

test('Komponentenzahl eines Tabs zählt Hauptbereich, Ordner-Inhalte und Seitenleisten', () => {
    const tab = {
        components: [
            {id: 1, disclosure_components: [{id: 10}, {id: 11}]},
            {id: 2},
        ],
        sidebar_tabs: [{components_in_sidebar: [{id: 20}]}, {components_in_sidebar: []}],
    }
    assert.equal(tabComponentCount(tab), 5)
    assert.equal(tabComponentCount({}), 0)
    assert.equal(tabComponentCount(null), 0)
})

test('firstError liefert die erste Meldung, auch aus Listen', () => {
    assert.equal(firstError({tab: 'Geschützt'}), 'Geschützt')
    assert.equal(firstError({name: ['Pflichtfeld', 'Zu lang']}), 'Pflichtfeld')
    assert.equal(firstError({}), '')
    assert.equal(firstError(undefined), '')
})
