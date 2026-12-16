import assert from 'node:assert/strict';
import test from 'node:test';
import {
    MANUAL_BASE_URL,
    SETTINGS_GUIDE_AREAS_WITHOUT_MANUAL,
    changelogManualPath,
    displaySettingsManualPath,
    manualLanguage,
    manualUrl,
    settingsGuideManualPath,
} from '../../resources/js/Helper/manualLinks.js';

test('manual language follows the app locale, German is the fallback', () => {
    assert.equal(manualLanguage('en'), 'en');
    assert.equal(manualLanguage('en-GB'), 'en');
    assert.equal(manualLanguage('de'), 'de');
    assert.equal(manualLanguage(''), 'de');
    assert.equal(manualLanguage(null), 'de');
    assert.equal(manualLanguage('fr'), 'de');
});

test('manual URLs point to /<lang>/docs and keep anchors', () => {
    assert.equal(manualUrl('', 'de'), `${MANUAL_BASE_URL}/de/docs`);
    assert.equal(manualUrl(undefined, 'en'), `${MANUAL_BASE_URL}/en/docs`);
    assert.equal(
        manualUrl('/calendar/views-and-display-settings#navigation', 'de'),
        `${MANUAL_BASE_URL}/de/docs/calendar/views-and-display-settings#navigation`,
    );
    assert.equal(manualUrl('start', 'en'), `${MANUAL_BASE_URL}/en/docs/start`);
});

test('display settings link to the calendar or shift plan page by view', () => {
    for (const view of ['calendar', 'calendar_daily', 'planning', 'planning_daily']) {
        assert.equal(displaySettingsManualPath(view), 'calendar/views-and-display-settings');
    }
    for (const view of ['shift_week', 'shift_day', 'project_shift_tab', 'shift_list']) {
        assert.equal(displaySettingsManualPath(view), 'shift-plan/views-and-display-settings');
    }
});

test('settings guide banners resolve tab first, then area', () => {
    assert.equal(settingsGuideManualPath('settings-guide.shift.rules'), 'shift-plan/rules-and-compensation');
    assert.equal(settingsGuideManualPath('settings-guide.shift.general'), 'shift-plan/settings');
    assert.equal(settingsGuideManualPath('settings-guide.shift.general.craft-functions'), 'shift-plan/settings');
    assert.equal(settingsGuideManualPath('settings-guide.tool.mail'), 'system/tool-settings#mail');
    assert.equal(
        settingsGuideManualPath('settings-guide.tool.communication-and-legal.letterhead'),
        'system/tool-settings#kommunikation--rechtliches',
    );
    assert.equal(settingsGuideManualPath('settings-guide.material-sets.index'), 'inventory/material-sets');
    assert.equal(settingsGuideManualPath('settings-guide.unknown-area.x'), null);
    assert.equal(settingsGuideManualPath('crm-settings-workflow-help-collapsed'), null);
    assert.equal(settingsGuideManualPath(null), null);
});

test('every storage key used by a settings banner has a manual page', async () => {
    const { readFileSync, readdirSync, statSync } = await import('node:fs');
    const { join } = await import('node:path');
    const root = new URL('../../resources/js', import.meta.url).pathname;
    const files = [];
    const walk = (dir) => {
        for (const name of readdirSync(dir)) {
            const full = join(dir, name);
            if (statSync(full).isDirectory()) walk(full);
            else if (name.endsWith('.vue')) files.push(full);
        }
    };
    walk(root);
    const keys = new Set();
    for (const file of files) {
        for (const match of readFileSync(file, 'utf8').matchAll(/settings-guide\.[a-z0-9.-]+/g)) {
            keys.add(match[0]);
        }
    }
    const missing = [...keys].filter((key) => settingsGuideManualPath(key) === null
        && !SETTINGS_GUIDE_AREAS_WITHOUT_MANUAL.includes(key.split('.')[1]));
    assert.deepEqual(missing, []);
});

test('installed version links to its changelog page, everything else to the overview', () => {
    assert.equal(changelogManualPath('1.8.1'), 'changelog/v1.8.1');
    assert.equal(changelogManualPath('1.7'), 'changelog/v1.7');
    assert.equal(changelogManualPath(' v1.8.0 '), 'changelog/v1.8.0');
    assert.equal(changelogManualPath('1.9.0-dev'), 'changelog');
    assert.equal(changelogManualPath(''), 'changelog');
    assert.equal(changelogManualPath(null), 'changelog');
    assert.equal(changelogManualPath(undefined), 'changelog');
    assert.equal(
        manualUrl(changelogManualPath('1.8.1'), 'en'),
        `${MANUAL_BASE_URL}/en/docs/changelog/v1.8.1`,
    );
});

test('the manual entry of the navigation opens the chapter of the current page', async () => {
    const { manualPathForPage, DEFAULT_MANUAL_PAGE } = await import('../../resources/js/Helper/manualLinks.js')

    assert.equal(manualPathForPage('/calendar/view?date=2026-12-16'), 'calendar/calendar-view')
    assert.equal(manualPathForPage('/shifts/view'), 'shift-plan/duty-roster')
    assert.equal(manualPathForPage('/projects'), 'projects')
    assert.equal(manualPathForPage('/projects/12/tab/3'), 'projects/project-view')
    assert.equal(manualPathForPage('/users/7/info'), 'users/profiles-and-work-data')
    assert.equal(manualPathForPage('/users'), 'users')
    assert.equal(manualPathForPage('/inventory-management/article/planning'), 'inventory/article-planning')
    assert.equal(manualPathForPage('/inventory/'), 'inventory/catalog')
    assert.equal(manualPathForPage('/tool/branding'), 'system/tool-settings')
    assert.equal(manualPathForPage('/trashedProjects'), 'recycle-bin')
    // Unbekannte Seiten und Ähnlichkeiten im Präfix führen zum Einstieg, nicht in ein falsches Kapitel
    assert.equal(manualPathForPage('/projectsettings'), DEFAULT_MANUAL_PAGE)
    assert.equal(manualPathForPage('/something/else'), DEFAULT_MANUAL_PAGE)
    assert.equal(manualPathForPage(null), DEFAULT_MANUAL_PAGE)
})
