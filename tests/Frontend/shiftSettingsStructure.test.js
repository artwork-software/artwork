import test from 'node:test'
import assert from 'node:assert/strict'
import {
    SHIFT_SETTING_TABS,
    SHIFT_SETTINGS_SECTIONS,
    activeTemplateView,
    buildShiftSettingTabs,
    resolveShiftSettingHeading,
    sectionOfCard,
    shiftSettingsAreaAccess,
    shiftSettingsSectionFromSearch,
    shiftSettingsSectionKeys,
    templateViewTarget,
} from '../../resources/js/Pages/Settings/Components/shiftSettingTabs.js'
import {
    idsInOrder,
    orderChanged,
    positionPayload,
    presetGroupSummary,
    sortPresets,
    timeRange,
    toHourMinute,
} from '../../resources/js/Pages/Settings/ShiftSettingsComponents/shiftSettingsLists.js'

/** Ziggy-artiger Abgleich: Muster mit * am Ende gilt für alle Unterrouten */
function currentRoute(name) {
    return (pattern) => (pattern.endsWith('*') ? name.startsWith(pattern.slice(0, -1)) : name === pattern)
}

function tabsFor(routeName, overrides = {}) {
    return buildShiftSettingTabs({
        isCurrent: currentRoute(routeName),
        canViewArea: () => true,
        hasPermission: () => true,
        resolveHref: (name) => '/' + name,
        workTimeAccountingEnabled: true,
        ...overrides,
    })
}

function currentKeys(routeName) {
    return tabsFor(routeName).filter((tab) => tab.current).map((tab) => tab.key)
}

test('jede Seitenroute markiert genau ihren Reiter', () => {
    assert.deepEqual(currentKeys('shift.settings'), ['general'])
    assert.deepEqual(currentKeys('day-service.index'), ['day-services'])
    assert.deepEqual(currentKeys('shift.work-time-pattern'), ['work-time-patterns'])
    assert.deepEqual(currentKeys('shift-groups.index'), ['shift-groups'])
    assert.deepEqual(currentKeys('user-contract-settings.index'), ['user-contracts'])
    assert.deepEqual(currentKeys('shift-rules.index'), ['rules'])
    assert.deepEqual(currentKeys('shift-rules.pending'), ['violations'])
})

test('die Zuordnung nach Vertrag markiert den Reiter der Regeln', () => {
    assert.deepEqual(currentKeys('shift-rules.contracts.index'), ['rules'])
})

test('Schichtvorlagen und Vorlagengruppen teilen sich den Reiter Vorlagen', () => {
    assert.deepEqual(currentKeys('single-shift-presets.index'), ['templates'])
    assert.deepEqual(currentKeys('shift-preset-groups.index'), ['templates'])
    assert.equal(SHIFT_SETTING_TABS.filter((tab) => tab.area === 'shift_templates').length, 1)
})

test('der Reiter der allgemeinen Einstellungen gilt nicht für deren Speicherrouten', () => {
    assert.deepEqual(currentKeys('shift.settings.update.night-times'), [])
})

test('der Reiter der Verträge behält seinen Namen', () => {
    assert.equal(SHIFT_SETTING_TABS.find((tab) => tab.key === 'user-contracts').name, 'User Contracts')
})

test('Reiter ohne Bereichsrecht werden ausgeblendet', () => {
    const tabs = tabsFor('shift.settings', {canViewArea: (area) => area === 'general' || area === 'rules'})
    assert.deepEqual(
        tabs.filter((tab) => tab.permission).map((tab) => tab.key),
        ['general', 'rules', 'violations'],
    )
})

test('Regeln und Verstöße brauchen zusätzlich das Recht zum Planen von Schichten', () => {
    const tabs = tabsFor('shift.settings', {hasPermission: (permission) => permission !== 'can plan shifts'})
    const visible = tabs.filter((tab) => tab.permission).map((tab) => tab.key)
    assert.equal(visible.includes('rules'), false)
    assert.equal(visible.includes('violations'), false)
    assert.equal(visible.includes('templates'), true)
})

test('Arbeitszeitmuster nur mit eingeschalteter Arbeitszeitberechnung', () => {
    const off = tabsFor('shift.settings', {workTimeAccountingEnabled: false})
    assert.equal(off.find((tab) => tab.key === 'work-time-patterns').permission, false)
    assert.equal(tabsFor('shift.settings').find((tab) => tab.key === 'work-time-patterns').permission, true)
})

test('Bereichsrechte: einfacher Modus, Admin und granulare Rechte', () => {
    const simple = shiftSettingsAreaAccess({granular: false, isAdmin: false, can: () => false})
    assert.equal(simple.canView('general'), true)
    assert.equal(simple.canEdit('general'), true)

    const admin = shiftSettingsAreaAccess({granular: true, isAdmin: true, can: () => false})
    assert.equal(admin.canEdit('shift_groups'), true)

    const granted = ['shift.settings.shift_groups.view', 'shift.settings.day_services.edit']
    const granular = shiftSettingsAreaAccess({granular: true, isAdmin: false, can: (name) => granted.includes(name)})
    assert.equal(granular.canView('shift_groups'), true)
    assert.equal(granular.canEdit('shift_groups'), false)
    // Bearbeiten schließt Ansehen ein
    assert.equal(granular.canView('day_services'), true)
    assert.equal(granular.canEdit('day_services'), true)
    assert.equal(granular.canView('general'), false)
})

test('Kopf: übergebene Texte gewinnen, sonst der aktive Reiter, sonst der allgemeine Text', () => {
    const tabs = tabsFor('shift-groups.index')
    assert.equal(resolveShiftSettingHeading(tabs).title, 'shift groups')
    assert.equal(resolveShiftSettingHeading(tabs, {title: 'Eigener Titel'}).title, 'Eigener Titel')
    assert.equal(
        resolveShiftSettingHeading(tabs, {title: 'Eigener Titel'}).description,
        'Manage shift groups used to categorize shifts.',
    )
    assert.equal(resolveShiftSettingHeading(tabsFor('dashboard')).title, 'Shift Settings')
})

test('jeder Reiter hat eigenen Titel und eigene Beschreibung', () => {
    SHIFT_SETTING_TABS.forEach((tab) => {
        assert.ok(tab.title, tab.key)
        assert.ok(tab.description, tab.key)
    })
    assert.equal(new Set(SHIFT_SETTING_TABS.map((tab) => tab.description)).size, SHIFT_SETTING_TABS.length)
})

test('Unterreiter der Schicht-Einstellungen: jede Karte liegt in genau einem Unterreiter', () => {
    const cards = SHIFT_SETTINGS_SECTIONS.flatMap((section) => section.cards)
    assert.equal(new Set(cards).size, cards.length)
    assert.deepEqual(shiftSettingsSectionKeys(), ['general', 'crafts', 'qualifications', 'planning', 'release'])
    assert.equal(sectionOfCard('crafts'), 'crafts')
    assert.equal(sectionOfCard('craft-functions'), 'qualifications')
    assert.equal(sectionOfCard('global-qualifications'), 'qualifications')
    assert.equal(sectionOfCard('release-workflow'), 'release')
    assert.equal(sectionOfCard('overbooking'), 'planning')
    assert.equal(sectionOfCard('night-times'), 'general')
    assert.equal(sectionOfCard('unbekannt'), 'general')
})

test('Termintypen und Zeitvorlagen gehören nicht mehr zu den Schicht-Einstellungen', () => {
    const cards = SHIFT_SETTINGS_SECTIONS.flatMap((section) => section.cards)
    assert.equal(cards.includes('event-types'), false)
    assert.equal(cards.includes('time-presets'), false)
})

test('Unterreiter aus der Adresse: nur bekannte Schlüssel, sonst Allgemein', () => {
    assert.equal(shiftSettingsSectionFromSearch('?tab=crafts'), 'crafts')
    assert.equal(shiftSettingsSectionFromSearch('?foo=1&tab=release'), 'release')
    assert.equal(shiftSettingsSectionFromSearch('?tab=time-presets'), 'general')
    assert.equal(shiftSettingsSectionFromSearch(''), 'general')
    assert.equal(shiftSettingsSectionFromSearch(undefined), 'general')
})

test('Ansichten des Reiters Vorlagen aus Route und Adresse', () => {
    assert.equal(activeTemplateView('single-shift-presets.index', ''), 'templates')
    assert.equal(activeTemplateView('single-shift-presets.index', '?tab=time-presets'), 'time-presets')
    assert.equal(activeTemplateView('single-shift-presets.index', '?tab=groups'), 'templates')
    assert.equal(activeTemplateView('shift-preset-groups.index', '?tab=time-presets'), 'groups')
})

test('Ziele der Ansichten: beide bisherigen Routen bleiben erreichbar', () => {
    assert.deepEqual(templateViewTarget('templates'), {routeName: 'single-shift-presets.index', query: {}})
    assert.deepEqual(templateViewTarget('groups'), {routeName: 'shift-preset-groups.index', query: {}})
    assert.deepEqual(
        templateViewTarget('time-presets'),
        {routeName: 'single-shift-presets.index', query: {tab: 'time-presets'}},
    )
    assert.deepEqual(templateViewTarget('unbekannt'), {routeName: 'single-shift-presets.index', query: {}})
})

test('Reihenfolge: Änderung erkennen und Nutzlasten bauen', () => {
    const items = [{id: 3, name: 'Ton'}, {id: 1, name: 'Licht'}, {id: 7, name: 'Bühne'}]
    assert.equal(orderChanged(items, [...items]), false)
    assert.equal(orderChanged(items, [items[1], items[0], items[2]]), true)
    assert.equal(orderChanged(items, items.slice(0, 2)), true)
    assert.deepEqual(idsInOrder(items), [3, 1, 7])
    assert.deepEqual(positionPayload(items), [
        {id: 3, position: 1},
        {id: 1, position: 2},
        {id: 7, position: 3},
    ])
    assert.deepEqual(positionPayload(undefined), [])
})

test('Uhrzeiten als HH:MM und als Zeitraum', () => {
    assert.equal(toHourMinute('08:00:00'), '08:00')
    assert.equal(toHourMinute('8:30'), '08:30')
    assert.equal(toHourMinute('2026-01-01T17:45:00Z'), '17:45')
    assert.equal(toHourMinute(null), '')
    assert.equal(toHourMinute('abc'), '')
    assert.equal(timeRange('08:00:00', '16:00'), '08:00–16:00')
    assert.equal(timeRange('08:00', ''), '')
})

test('Kennzahlen einer Vorlagengruppe', () => {
    const group = {
        presets: [
            {start_time: '14:00', end_time: '22:00', craft: {name: 'Ton', abbreviation: 'TON'}},
            {start_time: '08:00', end_time: '16:00', craft: {name: 'Licht', abbreviation: ''}},
            {start_time: '09:00', end_time: '12:00', craft: {name: 'Ton', abbreviation: 'TON'}},
        ],
    }
    assert.deepEqual(presetGroupSummary(group), {total: 3, timeRange: '08:00–22:00', crafts: ['TON', 'Licht']})
    assert.deepEqual(presetGroupSummary({}), {total: 0, timeRange: '', crafts: []})
})

test('Schichtvorlagen nach Beginn oder Name sortieren', () => {
    const presets = [
        {id: 1, name: 'Spät', start_time: '14:00'},
        {id: 2, name: 'Früh 10', start_time: '06:00'},
        {id: 3, name: 'Früh 2', start_time: '06:00'},
    ]
    assert.deepEqual(sortPresets(presets, 'start_time').map((preset) => preset.id), [3, 2, 1])
    assert.deepEqual(sortPresets(presets, 'name').map((preset) => preset.id), [3, 2, 1])
    assert.deepEqual(sortPresets(undefined, 'name'), [])
    // die Eingabe bleibt unverändert
    assert.equal(presets[0].id, 1)
})
