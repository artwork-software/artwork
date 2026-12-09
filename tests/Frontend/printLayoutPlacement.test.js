import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    PLACEMENT_BODY_COLUMNS_SPECIAL,
    PLACEMENT_HEADER_FOOTER_SPECIAL,
    bodyRowCount,
    groupPickerComponents,
    normalizeSearch,
    placementErrorKey,
} from '../../resources/js/Helper/printLayoutPlacement.js';

const layout = (body = 1) => ({columns_header: 2, columns_body: body, columns_footer: 1});

test('normale Komponenten dürfen überall liegen', () => {
    const textField = {sidebar_enabled: true};
    for (const section of ['header', 'body', 'footer']) {
        assert.equal(placementErrorKey(textField, section, layout(3)), null);
    }
    assert.equal(placementErrorKey({sidebar_enabled: 1}, 'header', layout()), null);
});

test('Spezialkomponenten nur im einspaltigen Hauptteil', () => {
    const special = {sidebar_enabled: false};
    assert.equal(placementErrorKey(special, 'header', layout()), PLACEMENT_HEADER_FOOTER_SPECIAL);
    assert.equal(placementErrorKey(special, 'footer', layout()), PLACEMENT_HEADER_FOOTER_SPECIAL);
    assert.equal(placementErrorKey(special, 'body', layout(2)), PLACEMENT_BODY_COLUMNS_SPECIAL);
    assert.equal(placementErrorKey(special, 'body', layout(1)), null);
    assert.equal(placementErrorKey({sidebar_enabled: '0'}, 'body', layout(2)), PLACEMENT_BODY_COLUMNS_SPECIAL);
});

test('Suche ignoriert Groß- und Kleinschreibung und Akzente', () => {
    assert.equal(normalizeSearch('  Übersicht '), 'ubersicht');
});

const translations = {
    TextField: 'Textfeld',
    TextArea: 'Textbereich',
    ProjectTeamComponent: 'Projektteam',
    'Project team': 'Projektteam',
};
const translate = (value) => translations[value] ?? value;

const components = [
    {id: 1, name: 'Regie', type: 'TextField', special: false, data: {label: 'Regie und Leitung'}},
    {id: 2, name: 'Besetzung', type: 'TextArea', special: false, data: {}},
    {id: 3, name: 'Aktenzeichen', type: 'TextField', special: false, data: {}},
    {id: 4, name: 'Project team', type: 'ProjectTeamComponent', special: true, data: {}},
];

test('ohne Suchbegriff alle Komponenten, nach Typ gruppiert, Spezial zuletzt', () => {
    const groups = groupPickerComponents(components, '', translate);
    assert.deepEqual(groups.map((group) => group.key), ['TextArea', 'TextField', '__special']);
    assert.deepEqual(groups[1].components.map((component) => component.id), [3, 1]);
});

test('Suche findet über übersetzten Namen, Typ und Label', () => {
    const ids = (query) => groupPickerComponents(components, query, translate)
        .flatMap((group) => group.components.map((component) => component.id));

    assert.deepEqual(ids('projektteam'), [4]);
    assert.deepEqual(ids('textfeld'), [3, 1]);
    assert.deepEqual(ids('leitung'), [1]);
    assert.deepEqual(ids('regie textfeld'), [1]);
    assert.deepEqual(ids('regie textbereich'), []);
});

test('Zeilenzahl des Hauptteils', () => {
    assert.equal(bodyRowCount({body_components: []}), 0);
    assert.equal(bodyRowCount({body_components: [{row: 1}, {row: 3}, {row: 2}]}), 3);
    assert.equal(bodyRowCount(null), 0);
});
