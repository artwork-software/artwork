import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {
    EVENT_SETTING_TABS,
    buildEventSettingTabs,
    resolveEventSettingHeading,
} from '../../resources/js/Pages/Settings/EventSettingComponents/eventSettingTabs.js';
import {
    isValidDuration,
    isValidTime,
    normalizeDefaults,
    normalizeTime,
    validateDefaults,
} from '../../resources/js/Pages/Settings/EventSettingComponents/standardEventValues.js';
import {
    formatPresetTime,
    sortPresetTimes,
} from '../../resources/js/Pages/TimelinePreset/Components/timelinePresetTimes.js';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

/** Bildet route().current() mit Platzhaltern nach */
const currentRoute = (name) => (pattern) => new RegExp(
    '^' + pattern.split('*').map((part) => part.replace(/[.+?^${}()|[\]\\]/g, '\\$&')).join('.*') + '$'
).test(name);

const tabsFor = (routeName, permissions = null) => buildEventSettingTabs(
    currentRoute(routeName),
    (needed) => permissions === null || needed.some((permission) => permissions.includes(permission)),
    (name) => `/${name}`,
);

test('every tab of the event settings has its own title and description', () => {
    const titles = new Set(EVENT_SETTING_TABS.map((tab) => tab.title));
    const descriptions = new Set(EVENT_SETTING_TABS.map((tab) => tab.description));

    assert.equal(titles.size, EVENT_SETTING_TABS.length);
    assert.equal(descriptions.size, EVENT_SETTING_TABS.length);
    for (const tab of EVENT_SETTING_TABS) {
        assert.ok(tab.description.length > 20, tab.key);
        assert.notEqual(tab.description, 'Set global event settings.', tab.key);
        assert.doesNotMatch(tab.routeName, /\*/, tab.key);
    }
});

test('the header falls back to the active tab when no title is passed', () => {
    const cases = {
        'event_types.management': 'Event Types',
        'event_types.bi_tags': 'BI Tags',
        'event.standard.values': 'Standard values',
        'holiday.management': 'Public holidays & school holidays',
        'event_status.management': 'Event Status',
        'event_settings.event_properties.index': 'Event properties',
        'shifts.timeline-presets.index': 'Timeline Presets',
    };

    for (const [routeName, title] of Object.entries(cases)) {
        const tabs = tabsFor(routeName);
        assert.deepEqual(tabs.filter((tab) => tab.current).map((tab) => tab.title), [title], routeName);

        const heading = resolveEventSettingHeading(tabs, {title: '', description: ''});
        assert.equal(heading.title, title);
        assert.equal(heading.description, tabs.find((tab) => tab.current).description);
    }
});

test('explicit title and description win over the tab texts', () => {
    const tabs = tabsFor('event_status.management');

    assert.deepEqual(
        resolveEventSettingHeading(tabs, {title: 'Own title', description: 'Own description'}),
        {title: 'Own title', description: 'Own description'},
    );
    // Nur der Titel gesetzt: die Beschreibung kommt weiter vom Reiter
    assert.equal(
        resolveEventSettingHeading(tabs, {title: 'Own title'}).description,
        tabs.find((tab) => tab.current).description,
    );
});

test('an unknown route keeps the general event settings heading', () => {
    assert.deepEqual(resolveEventSettingHeading(tabsFor('dashboard')), {
        title: 'Event Settings',
        description: 'Set global event settings.',
    });
});

test('sub routes mark their tab and exactly one tab is active', () => {
    assert.equal(tabsFor('holiday.special-day.update').find((tab) => tab.current).key, 'holidays');
    assert.equal(tabsFor('event_status.reorder').find((tab) => tab.current).key, 'event-status');
    assert.equal(tabsFor('event_settings.event_properties.update').find((tab) => tab.current).key, 'event-properties');
    assert.equal(tabsFor('event.standard.values.update').find((tab) => tab.current).key, 'standard-values');
    assert.equal(tabsFor('timeline-preset.duplicate').find((tab) => tab.current).key, 'timeline-presets');

    // Termintypen und BI-Tags teilen sich das Präfix event_types und dürfen sich nicht gegenseitig markieren
    assert.deepEqual(tabsFor('event_types.bi_tags').filter((tab) => tab.current).map((tab) => tab.key), ['bi-tags']);
    assert.deepEqual(
        tabsFor('event_types.management').filter((tab) => tab.current).map((tab) => tab.key),
        ['event-types'],
    );
});

test('tabs are hidden when the page behind them would answer with 403', () => {
    const visible = (permissions) => tabsFor('shifts.timeline-presets.index', permissions)
        .filter((tab) => tab.permission)
        .map((tab) => tab.key);

    assert.equal(visible(['change event settings']).length, EVENT_SETTING_TABS.length);
    assert.deepEqual(visible(['can plan shifts']), ['holidays', 'timeline-presets']);
    assert.deepEqual(visible(['shift.settings_view_edit']), ['timeline-presets']);
    assert.deepEqual(visible([]), []);
});

test('tab permissions mirror the route middleware', () => {
    const routes = read('routes/web.php');
    const permissionsOf = (key) => EVENT_SETTING_TABS.find((tab) => tab.key === key).permissions;

    assert.match(
        routes,
        /->middleware\('permission:can plan shifts\|change event settings\|shift\.settings_view_edit'\)\s*->name\('shifts\.timeline-presets\.index'\)/,
    );
    assert.deepEqual(
        [...permissionsOf('timeline-presets')].sort(),
        ['can plan shifts', 'change event settings', 'shift.settings_view_edit'],
    );
    assert.match(
        routes,
        /->middleware\('permission:change event settings\|can plan shifts'\)\s*->name\('holiday\.management'\)/,
    );
    assert.deepEqual([...permissionsOf('holidays')].sort(), ['can plan shifts', 'change event settings']);
    assert.match(
        routes,
        /->middleware\('can:change event settings'\)\s*->name\('event\.standard\.values'\)/,
    );
    assert.deepEqual(permissionsOf('standard-values'), ['change event settings']);
});

test('header keeps its interface: title, description and the actions slot', () => {
    const header = read('resources/js/Pages/Settings/EventSettingComponents/EventSettingHeader.vue');

    assert.match(header, /title: \{type: String, default: ''\}/);
    assert.match(header, /description: \{type: String, default: ''\}/);
    assert.match(header, /<slot name="actions"><\/slot>/);
    assert.match(header, /resolveEventSettingHeading\(tabs\.value, props\)/);
});

test('default duration accepts whole minutes between 1 and 1440 only', () => {
    for (const valid of [1, 60, 1440, '90']) {
        assert.equal(isValidDuration(valid), true, String(valid));
    }
    for (const invalid of ['', null, undefined, 0, -5, 1441, 60.5, '60.5', 'abc', NaN]) {
        assert.equal(isValidDuration(invalid), false, String(invalid));
    }
});

test('default start time must be a real time of day', () => {
    for (const valid of ['00:00', '09:00', '23:59']) {
        assert.equal(isValidTime(valid), true, valid);
    }
    for (const invalid of ['', null, '9:00', '24:00', '12:60', '12:30:00', 'morgens']) {
        assert.equal(isValidTime(invalid), false, String(invalid));
    }
});

test('stored values are normalized for the form', () => {
    assert.equal(normalizeTime('9:00'), '09:00');
    assert.equal(normalizeTime('09:00:00'), '09:00');
    assert.equal(normalizeTime('morgens'), 'morgens');

    assert.deepEqual(
        normalizeDefaults({event_time_length_minutes: '45', event_start_time: '8:30:00', event_all_day_default: 1}),
        {event_time_length_minutes: 45, event_start_time: '08:30', event_all_day_default: true},
    );
    assert.deepEqual(
        normalizeDefaults({}),
        {event_time_length_minutes: 60, event_start_time: '09:00', event_all_day_default: false},
    );
});

test('validateDefaults names the invalid fields', () => {
    assert.deepEqual(validateDefaults({event_time_length_minutes: 60, event_start_time: '09:00'}), []);
    assert.deepEqual(validateDefaults({event_time_length_minutes: '', event_start_time: '09:00'}), ['event_time_length_minutes']);
    assert.deepEqual(
        validateDefaults({event_time_length_minutes: 2000, event_start_time: ''}),
        ['event_time_length_minutes', 'event_start_time'],
    );
});

test('frontend limits match the backend validation', () => {
    const controller = read('app/Http/Controllers/EventController.php');

    assert.match(controller, /'event_time_length_minutes' => \['sometimes', 'required', 'integer', 'min:1', 'max:1440'\]/);
    assert.match(controller, /'event_start_time' => \['sometimes', 'required', 'date_format:H:i'\]/);
});

test('standard values page separates the form from the immediately saved switches', () => {
    const page = read('resources/js/Pages/Settings/StandardEventValues.vue');

    assert.match(page, /useUnsavedChangesGuard\(\(\) => form\.isDirty\)/);
    assert.equal((page.match(/<SettingsCard/g) ?? []).length, 2);
    assert.match(page, /if \(!saved\) state\.value = previous/);
    assert.doesNotMatch(page, /<input|<Switch|@focusout/);
});

test('preset times are shown as a range, an open start or an open end', () => {
    const words = {from: 'ab', until: 'bis'};

    assert.equal(formatPresetTime({start: '18:00', end: '19:30'}, words), '18:00 bis 19:30');
    assert.equal(formatPresetTime({start: '18:00', end: null}, words), 'ab 18:00');
    assert.equal(formatPresetTime({start: null, end: '19:30'}, words), 'bis 19:30');
    assert.equal(formatPresetTime({}, words), '');
});

test('preset times are sorted by the time of day without changing the source', () => {
    const times = [
        {id: 1, start: '19:00', end: null},
        {id: 2, start: null, end: '08:00'},
        {id: 3, start: '09:30', end: '10:00'},
    ];

    assert.deepEqual(sortPresetTimes(times).map((time) => time.id), [2, 3, 1]);
    assert.deepEqual(times.map((time) => time.id), [1, 2, 3]);
    assert.deepEqual(sortPresetTimes(null), []);
});

test('timeline preset settings create, duplicate and delete on the page itself', () => {
    const page = read('resources/js/Pages/Settings/TimelinePresetSettings.vue');
    const row = read('resources/js/Pages/TimelinePreset/Components/SingleTimelinePreset.vue');

    assert.match(page, /label="New timeline preset"/);
    assert.match(page, /timelinePresets\.length > 5/);
    assert.match(page, /<AddEditTimelinePresetModal v-if="creating"/);
    assert.doesNotMatch(page, /AddEditTimelineModal\b/);

    assert.match(row, /route\('timeline-preset\.duplicate'/);
    assert.match(row, /route\('timeline-preset\.destroy'/);
    assert.match(row, /:loading="deleting"/);
    assert.match(row, /\{name: timelinePreset\.name, count: times\.length\}/);
});
