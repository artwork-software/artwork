import test from 'node:test'
import assert from 'node:assert/strict'
import {readFileSync} from 'node:fs'
import {
    TOOL_SETTING_FALLBACK,
    TOOL_SETTING_TABS,
    buildToolSettingTabs,
    resolveToolSettingHeading,
} from '../../resources/js/Pages/ToolSettings/toolSettingTabs.js'
import {
    MODULE_SEARCH_THRESHOLD,
    activeApiKeyCount,
    activeEndpointCount,
    apiKeyStatus,
    bookingRange,
    changedFormatFields,
    filterModules,
    findOption,
    formatDateTime,
    isSageConfigured,
    moduleSwitches,
    sageFormDefaults,
    sageFormErrors,
    sageStatus,
    withModuleSwitch,
} from '../../resources/js/Pages/ToolSettings/toolSettingsUx.js'

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8')

/** Ziggy-Muster mit `*` wie `route().current()` */
const matches = (pattern, routeName) => new RegExp(
    '^' + pattern.split('*').map((part) => part.replace(/[.+?^${}()|[\]\\]/g, '\\$&')).join('.*') + '$'
).test(routeName)

const buildTabs = (currentRoute, permissions, {admin = false, ai = false} = {}) => buildToolSettingTabs(
    (pattern) => matches(pattern, currentRoute),
    (needed) => admin || needed.some((permission) => permissions.includes(permission)),
    (routeName) => '/' + routeName,
    ai,
)

test('jeder Reiter der Tool-Einstellungen hat Titel, Beschreibung, Route und Recht', () => {
    assert.equal(TOOL_SETTING_TABS.length, 9)
    for (const tab of TOOL_SETTING_TABS) {
        assert.ok(tab.title && tab.description && tab.routeName && tab.match.length > 0, tab.key)
        assert.ok(tab.permissions.includes('change tool settings'), tab.key)
    }
    assert.equal(new Set(TOOL_SETTING_TABS.map((tab) => tab.key)).size, TOOL_SETTING_TABS.length)
})

test('der aktive Reiter ergibt sich aus dem Routenmuster, auch auf Unterrouten', () => {
    const active = (routeName) => buildTabs(routeName, ['change tool settings'])
        .filter((tab) => tab.current)
        .map((tab) => tab.key)

    assert.deepEqual(active('tool.interfaces'), ['interfaces'])
    assert.deepEqual(active('tool.interfaces.sage.logs'), ['interfaces'])
    assert.deepEqual(active('tool.external-user-management'), ['external-user-management'])
    assert.deepEqual(active('tool.external-user-management.sources.index'), ['external-user-management'])
    assert.deepEqual(active('tool.module-settings.index'), ['module-settings'])
    assert.deepEqual(active('tool.formats'), ['formats'])
    assert.deepEqual(active('tool.file-settings.index'), ['file-settings'])
    assert.deepEqual(active('tool.mail'), ['mail'])
    assert.deepEqual(active('tool.branding'), ['branding'])
    assert.deepEqual(active('dashboard'), [])
})

test('Reiter ohne Recht werden ausgeblendet; Webhooks allein öffnen nur die Schnittstellen', () => {
    const visible = (tabs) => tabs.filter((tab) => tab.permission).map((tab) => tab.key)

    assert.deepEqual(visible(buildTabs('tool.interfaces', ['manage webhooks'])), ['interfaces'])
    assert.deepEqual(visible(buildTabs('tool.interfaces', [])), [])
    assert.equal(visible(buildTabs('tool.branding', ['change tool settings'])).length, 8)
})

test('der KI-Reiter braucht zusätzlich die KI-Freischaltung, auch für Admins', () => {
    const aiTab = (tabs) => tabs.find((tab) => tab.key === 'ai-assistant').permission

    assert.equal(aiTab(buildTabs('tool.branding', [], {admin: true})), false)
    assert.equal(aiTab(buildTabs('tool.branding', [], {admin: true, ai: true})), true)
    assert.equal(aiTab(buildTabs('tool.branding', ['manage webhooks'], {ai: true})), false)
})

test('Kopf: übergebene Texte gewinnen, sonst gilt der aktive Reiter, sonst der allgemeine Text', () => {
    const tabs = buildTabs('tool.formats', ['change tool settings'])
    const formats = TOOL_SETTING_TABS.find((tab) => tab.key === 'formats')

    assert.deepEqual(resolveToolSettingHeading(tabs), {title: formats.title, description: formats.description})
    // Fremde Seiten geben nur ihren Titel mit und bekommen die Beschreibung ihres Reiters
    assert.deepEqual(
        resolveToolSettingHeading(tabs, {title: 'Regionale Formate'}),
        {title: 'Regionale Formate', description: formats.description},
    )
    assert.deepEqual(
        resolveToolSettingHeading(buildTabs('dashboard', []), {}),
        {title: TOOL_SETTING_FALLBACK.title, description: TOOL_SETTING_FALLBACK.description},
    )
})

test('der Kopf behält seine Schnittstelle: title als Prop, Standard-Slot, Version und Changelog', () => {
    const source = read('resources/js/Pages/ToolSettings/ToolSettingsHeader.vue')
    assert.match(source, /title: \{type: String, default: ''\}/)
    assert.match(source, /<slot><\/slot>/)
    assert.ok(source.includes("$t('Installed version')"))
    assert.ok(source.includes('buildToolSettingTabs'))
})

test('Modulschalter: Werte vom Server werden zu Wahrheitswerten', () => {
    assert.deepEqual(
        moduleSwitches({projects: true, crm: false, tasks: 1, users: 0, inventory: '1'}),
        [
            {menu: 'projects', enabled: true},
            {menu: 'crm', enabled: false},
            {menu: 'tasks', enabled: true},
            {menu: 'users', enabled: false},
            {menu: 'inventory', enabled: true},
        ],
    )
    assert.deepEqual(moduleSwitches(null), [])
})

test('Modulschalter: Umlegen ändert die alte Liste nicht (Grundlage für das Zurücksetzen)', () => {
    const before = moduleSwitches({projects: true, crm: false})
    const after = withModuleSwitch(before, 'crm', true)

    assert.equal(before[1].enabled, false)
    assert.equal(after[1].enabled, true)
    assert.equal(after[0], before[0])
})

test('Modulsuche arbeitet auf dem übersetzten Namen', () => {
    const switches = moduleSwitches({projects: true, shift_plan: true, crm: true})
    const names = {projects: 'Projekte', shift_plan: 'Schichten', crm: 'CRM'}
    const translate = (key) => names[key] ?? key

    assert.deepEqual(filterModules(switches, 'schicht', translate).map((entry) => entry.menu), ['shift_plan'])
    assert.equal(filterModules(switches, '  ', translate).length, 3)
    assert.deepEqual(filterModules(switches, 'xyz', translate), [])
    assert.ok(MODULE_SEARCH_THRESHOLD >= 5)
})

test('die Modulseite setzt den Schalter nach einem Fehler zurück und meldet Erfolg selbst', () => {
    const source = read('resources/js/Pages/ModuleSettings/Index.vue')
    assert.match(source, /if \(!saved\) \{\s*switches\.value = previous/)
    assert.ok(source.includes("showAppToast('success'"))
    assert.doesNotMatch(source, /bg-success|flash\.success/)
    assert.doesNotMatch(source, /<input|<select/)
})

test('Sage: Status aus den gespeicherten Einstellungen', () => {
    const stored = {host: 'https://sage.test', endpoint: '/api', user: 'u', has_password: true, enabled: true}

    assert.equal(sageStatus(null), 'not_set_up')
    assert.equal(sageStatus({...stored, has_password: false}), 'not_set_up')
    assert.equal(sageStatus({...stored, enabled: false}), 'inactive')
    assert.equal(sageStatus(stored), 'active')
    assert.equal(isSageConfigured(stored), true)
})

test('Sage: Pflichtfelder und Passwort bei neuem Host', () => {
    const stored = {host: 'https://sage.test/', endpoint: '/api', user: 'u', has_password: true}

    assert.deepEqual(Object.keys(sageFormErrors({host: '', endpoint: ' ', user: null, password: ''}, null)).sort(),
        ['endpoint', 'host', 'password', 'user'])
    // Gleicher Host (ohne Rücksicht auf Schrägstrich und Großschreibung): Passwort darf leer bleiben
    assert.deepEqual(
        sageFormErrors({host: 'HTTPS://sage.test', endpoint: '/api', user: 'u', password: ''}, stored),
        {},
    )
    assert.deepEqual(
        sageFormErrors({host: 'https://other.test', endpoint: '/api', user: 'u', password: ''}, stored),
        {password: 'Enter the password again when changing the Sage host.'},
    )
    assert.deepEqual(
        sageFormErrors({host: 'https://other.test', endpoint: '/api', user: 'u', password: 'neu'}, stored),
        {},
    )
})

test('Sage: das Formular startet nie mit einem Passwort', () => {
    const defaults = sageFormDefaults({host: 'https://sage.test', endpoint: '/api', user: 'u', has_password: true, enabled: true})
    assert.equal(defaults.password, '')
    assert.equal(defaults.enabled, true)
    assert.equal(sageFormDefaults(null).verify_ssl, true)
    assert.equal(sageFormDefaults(null).enabled, false)
})

test('Sage: Import und Löschen brauchen KTR oder Zeitraum', () => {
    assert.equal(bookingRange('  ', null, null), null)
    assert.equal(bookingRange('', '', '2026-12-31'), null)
    assert.deepEqual(bookingRange(' R1 ', null, null), {ktr: 'R1', from: null, to: null})
    assert.deepEqual(bookingRange('', '2026-12-01', ''), {ktr: null, from: '2026-12-01', to: '2026-12-01'})
    assert.deepEqual(bookingRange('R1', '2026-12-01', '2026-12-05'), {ktr: 'R1', from: '2026-12-01', to: '2026-12-05'})
})

test('die Schnittstellenseite zeigt feste Karten statt eines Akkordeons', () => {
    const index = read('resources/js/Pages/Interfaces/Index.vue')
    assert.doesNotMatch(index, /openSection|toggleSection|IconChevronDown/)
    // Sage hängt nicht daran, ob schon Einstellungen gespeichert sind
    assert.match(index, /<SageApiSettings\s+v-if="canManageTokens"/)
    assert.ok(index.includes('useUnsavedChangesGuard'))

    const sage = read('resources/js/Pages/Interfaces/Sage/SageApiSettings.vue')
    assert.doesNotMatch(sage, /preserveState: false/)
    assert.doesNotMatch(sage, /success-modal|SuccessModal|error-component|<input|<select/)
    assert.ok(sage.includes('project.budget.updateTableColumnOrders'))

    for (const file of [
        'resources/js/Pages/Interfaces/Artwork/ArtworkApiSettings.vue',
        'resources/js/Pages/Interfaces/Webhooks/WebhookSettings.vue',
    ]) {
        const source = read(file)
        assert.doesNotMatch(source, /<table class="min-w-full divide-y divide-border-subtle">\s*<thead class="bg-surface-sunken">\s*<tr>\s*<th scope="col" class="px-6/, file)
        assert.doesNotMatch(source, /confirmation-component|<button/, file)
        assert.ok(source.includes('<InterfaceStatus'), file)
    }
})

test('API-Schlüssel: Zustand und Zahl der aktiven Schlüssel', () => {
    const now = new Date('2026-12-11T12:00:00Z')
    const tokens = [
        {revoked: false, expires_at: null},
        {revoked: false, expires_at: '2027-01-01T00:00:00Z'},
        {revoked: false, expires_at: '2026-01-01T00:00:00Z'},
        {revoked: true, expires_at: null},
    ]

    assert.deepEqual(tokens.map((token) => apiKeyStatus(token, now)), ['active', 'active', 'expired', 'revoked'])
    assert.equal(activeApiKeyCount(tokens, now), 2)
    assert.equal(activeApiKeyCount(null, now), 0)
    assert.equal(activeEndpointCount([{is_active: true}, {is_active: false}]), 1)
})

test('Zeitpunkt des letzten Abgleichs im Format DD.MM.YYYY HH:mm', () => {
    assert.equal(formatDateTime(new Date(2026, 11, 3, 7, 5)), '03.12.2026 07:05')
    assert.match(formatDateTime('2026-12-11T09:30:00Z'), /^\d{2}\.\d{2}\.2026 \d{2}:\d{2}$/)
    assert.equal(formatDateTime(null), '')
    assert.equal(formatDateTime('kein Datum'), '')
})

test('externe Nutzerverwaltung: Löschdialog für Gruppenzuordnungen, keine rohen Eingabeelemente', () => {
    const index = read('resources/js/Pages/ExternalUserManagement/Index.vue')
    assert.ok(index.includes('tool.external-user-management.group-mappings.destroy'))
    assert.ok(index.includes('affected_accounts_count'))
    assert.ok(index.includes(':loading="deletingMapping"'))
    assert.ok(index.includes('last_synced_at'))
    assert.doesNotMatch(index, /bg-success|<button|<input|<select/)

    const modal = read('resources/js/Pages/ExternalUserManagement/Components/SourceModal.vue')
    assert.doesNotMatch(modal, /<button|<input|<select/)
    // Secrets werden beim Bearbeiten nie vorbelegt
    assert.match(modal, /bind_password: '',\s*client_secret: '',/)
})

test('Formate: Auswahl und geänderte Felder', () => {
    const options = [{id: 'EUR'}, {id: 'CHF'}]
    assert.equal(findOption(options, 'CHF').id, 'CHF')
    assert.equal(findOption(options, 'USD').id, 'EUR')
    assert.equal(findOption([], 'USD'), null)

    const saved = {number_locale: 'de-DE', currency: 'EUR', date_format: 'DD.MM.YYYY'}
    assert.deepEqual(changedFormatFields(saved, {...saved, currency: 'CHF'}), ['currency'])
    assert.deepEqual(changedFormatFields(saved, saved), [])
})

test('die Formatseite speichert sofort, setzt bei Fehler zurück und fragt beim Währungswechsel nicht nach', () => {
    const source = read('resources/js/Pages/ToolSettings/Formats/Index.vue')
    assert.match(source, /if \(!saved\) \{\s*selected\.value = previous/)
    assert.doesNotMatch(source, /confirm|ConfirmDeleteModal|<select/i)
    assert.ok(source.includes("route('tool.formats.update')"))
})
