import test from 'node:test'
import assert from 'node:assert/strict'
import {readFileSync} from 'node:fs'
import {
    PROJECT_SETTING_FALLBACK,
    PROJECT_SETTING_TABS,
    buildProjectSettingTabs,
    resolveProjectSettingHeading,
} from '../../resources/js/Pages/Settings/Components/projectSettingTabs.js'
import {
    MASTER_DATA_LISTS,
    entryPayload,
    firstErrorFor,
    idsInOrder,
    isPlanningEntry,
    needsSearch,
    orderChanged,
    usageMessage,
} from '../../resources/js/Pages/Settings/ProjectSettingComponents/masterDataLists.js'
import {
    CREATION_FIELDS,
    normalizeCreationSettings,
    withSwitch,
} from '../../resources/js/Pages/Settings/ProjectSettingComponents/projectCreationSettings.js'
import {
    invalidResidencyFields,
    moveItem,
    normalizeResidencySettings,
    residencyPayload,
    toggleId,
} from '../../resources/js/Pages/Settings/ProjectSettingComponents/artistResidencySettings.js'

const buildTabs = (currentRoute, permissions) => buildProjectSettingTabs(
    (pattern) => pattern === currentRoute,
    (needed) => needed.some((permission) => permissions.includes(permission)),
    (routeName) => '/' + routeName,
)

test('Stammdaten und Projekterstellung sind zwei eigene Reiter mit eigener Adresse', () => {
    const keys = PROJECT_SETTING_TABS.map((tab) => tab.key)
    assert.deepEqual(keys.slice(0, 2), ['master-data', 'creation'])

    const tabs = buildTabs('project.settings.creation', ['change project settings'])
    assert.deepEqual(tabs.filter((tab) => tab.current).map((tab) => tab.key), ['creation'])
    assert.equal(tabs.find((tab) => tab.key === 'creation').href, '/project.settings.creation')
})

test('Reiter ohne Recht werden ausgeblendet', () => {
    const tabs = buildTabs('project.settings', ['change project settings'])
    // BI-Felder sind auch mit dem Projekt-Einstellungsrecht erreichbar
    assert.equal(tabs.find((tab) => tab.key === 'bi-fields').permission, true)
    assert.equal(tabs.find((tab) => tab.key === 'roles').permission, true)
    assert.equal(buildTabs('project.settings', []).some((tab) => tab.permission), false)

    const toolTabs = buildTabs('bi.settings.index', ['change tool settings'])
    assert.deepEqual(toolTabs.filter((tab) => tab.permission).map((tab) => tab.key), ['bi-fields'])
})

test('Jeder Reiter hat eigenen Titel und eigene Beschreibung', () => {
    for (const tab of PROJECT_SETTING_TABS) {
        assert.ok(tab.title && tab.description, tab.key)
        assert.notEqual(tab.description, PROJECT_SETTING_FALLBACK.description, tab.key)
    }
})

test('Kopf: übergebene Texte gewinnen, allgemeine Texte weichen den Texten des Reiters', () => {
    const tabs = buildTabs('tab.index', ['change project settings'])
    const generic = ['Project Settings', 'Define global settings for projects.', 'Definiere globale Einstellungen für Projekte.']

    assert.deepEqual(resolveProjectSettingHeading(tabs, {title: 'Eigener Titel', description: 'Eigener Text'}, generic), {
        title: 'Eigener Titel',
        description: 'Eigener Text',
    })

    const fallback = resolveProjectSettingHeading(
        tabs,
        {title: 'Tab-Einstellungen', description: 'Definiere globale Einstellungen für Projekte.'},
        generic,
    )
    assert.equal(fallback.title, 'Tab-Einstellungen')
    assert.equal(fallback.description, PROJECT_SETTING_TABS.find((tab) => tab.key === 'tabs').description)

    assert.deepEqual(resolveProjectSettingHeading(buildTabs('unknown', []), {}, generic), PROJECT_SETTING_FALLBACK)
})

test('Stammdatenlisten: jede Liste kennt ihre drei Routen und ihre Zählbasis', () => {
    assert.deepEqual(
        MASTER_DATA_LISTS.map((list) => list.prop),
        ['genres', 'categories', 'sectors', 'states', 'contractTypes', 'contractStatuses', 'companyTypes', 'currencies'],
    )
    for (const list of MASTER_DATA_LISTS) {
        assert.deepEqual(Object.keys(list.routes), ['store', 'update', 'destroy'], list.key)
        assert.ok(['projects', 'contracts'].includes(list.usage), list.key)
    }
    assert.deepEqual(MASTER_DATA_LISTS.filter((list) => list.planningFlag).map((list) => list.key), ['states'])
})

test('Verwendungstext unterscheidet Projekte, Verträge, Einzahl und unbenutzt', () => {
    assert.deepEqual(usageMessage({usage_count: 0}, 'projects'), {key: 'Not in use.', params: {}})
    assert.deepEqual(usageMessage(null, 'projects'), {key: 'Not in use.', params: {}})
    assert.deepEqual(usageMessage({usage_count: 1}, 'projects'), {key: 'Used by 1 project.', params: {}})
    assert.deepEqual(usageMessage({usage_count: 4}, 'projects'), {key: 'Used by {count} projects.', params: {count: 4}})
    assert.deepEqual(usageMessage({usage_count: 1}, 'contracts'), {key: 'Used by 1 contract.', params: {}})
    assert.deepEqual(usageMessage({usage_count: 3}, 'contracts'), {key: 'Used by {count} contracts.', params: {count: 3}})
})

test('Nutzlast eines Eintrags: Name ohne Rand, Farbe mit Vorgabe, Planungskennzeichen nur beim Status', () => {
    const genres = MASTER_DATA_LISTS.find((list) => list.key === 'genres')
    const states = MASTER_DATA_LISTS.find((list) => list.key === 'states')

    assert.deepEqual(entryPayload(genres, {name: '  Tanz ', color: '#112233'}, true), {name: 'Tanz', color: '#112233'})
    assert.deepEqual(entryPayload(states, {name: 'Offen', color: ''}, 1), {name: 'Offen', color: '#FCFCFB', is_planning: true})
    assert.equal(isPlanningEntry({is_planning: 1}), true)
    assert.equal(isPlanningEntry({is_planning: '0'}), false)
    assert.equal(isPlanningEntry({}), false)
})

test('Suche ab mehr als fünf Einträgen, Reihenfolge-Nutzlast und Änderungsprüfung', () => {
    assert.equal(needsSearch([1, 2, 3, 4, 5]), false)
    assert.equal(needsSearch([1, 2, 3, 4, 5, 6]), true)

    const before = [{id: 1}, {id: 2}, {id: 3}]
    assert.equal(orderChanged(before, [{id: 1}, {id: 2}, {id: 3}]), false)
    assert.equal(orderChanged(before, [{id: 2}, {id: 1}, {id: 3}]), true)
    assert.deepEqual(idsInOrder([{id: 2}, {id: 1}, {id: 3}]), [2, 1, 3])
})

test('Fehler verschachtelter Felder werden gefunden', () => {
    const errors = {'artist_residency_name_columns.1.key': 'Ungültig', other: 'x'}
    assert.equal(firstErrorFor(errors, 'artist_residency_name_columns'), 'Ungültig')
    assert.equal(firstErrorFor({artist_residency_name_columns: ['Pflicht']}, 'artist_residency_name_columns'), 'Pflicht')
    assert.equal(firstErrorFor(errors, 'artist_residency'), '')
    assert.equal(firstErrorFor(null, 'x'), '')
})

test('Projekterstellung: ein Schalter ändert nur sein Feld, gesendet wird immer der ganze Satz', () => {
    const settings = normalizeCreationSettings({attributes: 1, state: true, state_required: 0})
    assert.deepEqual(Object.keys(settings), CREATION_FIELDS)
    assert.equal(settings.attributes, true)
    assert.equal(settings.crm_contacts_in_team, false)

    const next = withSwitch(settings, 'state_required', true)
    assert.equal(next.state_required, true)
    assert.equal(settings.state_required, false)
    assert.deepEqual(Object.keys(next), CREATION_FIELDS)
})

test('Projekterstellung: Erfolg nur in onSuccess, kein Erfolg in onFinish', () => {
    const source = readFileSync(
        new URL('../../resources/js/Pages/Settings/ProjectCreationSettings.vue', import.meta.url),
        'utf8',
    )
    const onFinish = source.slice(source.indexOf('onFinish:'), source.indexOf('})', source.indexOf('onFinish:')))
    assert.ok(!onFinish.includes("'success'"))
    assert.ok(source.includes('onSuccess: () => {'))
    assert.ok(!/<input\b/.test(source))
})

test('Künstler*innenaufenthalte: Formularstand, Prüfung, Nutzlast und Verschieben', () => {
    const props = {
        breakfastDeductionPerDay: 5.6,
        artistResidencyDoNotSaveDefault: true,
        artistResidencyDailyAllowanceDefault: 12,
        artistResidencyNameColumns: [{key: 'last_name', enabled: 1}, {key: 'name', enabled: 0}],
    }
    const form = normalizeResidencySettings(props)
    assert.deepEqual(form.artist_residency_name_columns, [{key: 'last_name', enabled: true}, {key: 'name', enabled: false}])
    assert.notEqual(form.artist_residency_name_columns[0], props.artistResidencyNameColumns[0])
    assert.equal(normalizeResidencySettings({}).artist_residency_name_columns.length, 3)

    assert.deepEqual(invalidResidencyFields(form), [])
    assert.deepEqual(
        invalidResidencyFields({breakfast_deduction_per_day: '', artist_residency_daily_allowance_default: -1}),
        ['breakfast_deduction_per_day', 'artist_residency_daily_allowance_default'],
    )
    // Alle Namensspalten dürfen ausgeschaltet sein: dafür gibt es bewusst keine Regel
    assert.deepEqual(invalidResidencyFields({
        ...form,
        artist_residency_name_columns: form.artist_residency_name_columns.map((column) => ({...column, enabled: false})),
    }), [])

    assert.equal(residencyPayload({...form, breakfast_deduction_per_day: '4.50'}).breakfast_deduction_per_day, 4.5)

    const columns = ['a', 'b', 'c']
    assert.deepEqual(moveItem(columns, 0, 1), ['b', 'a', 'c'])
    assert.deepEqual(moveItem(columns, 2, -1), ['a', 'c', 'b'])
    assert.equal(moveItem(columns, 0, -1), columns)
    assert.equal(moveItem(columns, 2, 1), columns)
})

test('Adressbücher für Aufenthalte: Auswahl als Zahlen, sortiert und ohne Doppelte', () => {
    assert.deepEqual(normalizeResidencySettings({}).artist_residency_contact_type_ids, [])
    assert.deepEqual(
        normalizeResidencySettings({artistResidencyContactTypeIds: ['7', 3]}).artist_residency_contact_type_ids,
        [7, 3],
    )

    assert.deepEqual(toggleId([7, 3], 5, true), [3, 5, 7])
    assert.deepEqual(toggleId([3, 5, 7], '5', true), [3, 5, 7])
    assert.deepEqual(toggleId([3, 5, 7], 5, false), [3, 7])
    assert.deepEqual(toggleId(undefined, 4, false), [])
})
