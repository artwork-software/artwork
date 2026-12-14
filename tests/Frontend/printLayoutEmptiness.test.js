import assert from 'node:assert/strict';
import test from 'node:test';
import { isPlacedComponentVisible, isPrintComponentEmpty, visibleBodyRows } from '../../resources/js/Helper/printLayoutEmptiness.js';

const textField = { id: 1, type: 'TextField' };

test('value components are empty without stored text or selection', () => {
    assert.equal(isPrintComponentEmpty(textField, {}), true);
    assert.equal(isPrintComponentEmpty(textField, { TextField: { 1: { data: { text: '   ' } } } }), true);
    assert.equal(isPrintComponentEmpty(textField, { TextField: { 1: { data: { text: 'Regie' } } } }), false);
    assert.equal(isPrintComponentEmpty({ id: 2, type: 'DropDown' }, { DropDown: { 2: { data: { selected: [] } } } }), true);
    assert.equal(isPrintComponentEmpty({ id: 2, type: 'DropDown' }, { DropDown: { 2: { data: { selected: 'A' } } } }), false);
    assert.equal(isPrintComponentEmpty({ id: 3, type: 'LinkList' }, { LinkList: { 3: { data: { links: [{ url: '' }] } } } }), true);
    assert.equal(isPrintComponentEmpty({ id: 3, type: 'LinkList' }, { LinkList: { 3: { data: { links: [{ url: 'https://x.org' }] } } } }), false);
});

test('fixed components are never empty', () => {
    for (const type of ['Title', 'SeparatorComponent', 'ProjectTitleComponent', 'Checkbox', 'BiKeyFiguresDisplay', 'ProjectBasicDataDisplayComponent']) {
        assert.equal(isPrintComponentEmpty({ id: 9, type }, {}), false, type);
    }
});

test('special components are empty without data', () => {
    assert.equal(isPrintComponentEmpty({ id: 1, type: 'ProjectTeamComponent' }, { team: [], teamCrmContacts: [] }), true);
    assert.equal(isPrintComponentEmpty({ id: 1, type: 'ProjectTeamComponent' }, { team: [{ id: 1 }] }), false);
    assert.equal(isPrintComponentEmpty({ id: 1, type: 'ProjectAttributesComponent' }, { attributes: { Categories: [], Genres: [], Sectors: [] } }), true);
    assert.equal(isPrintComponentEmpty({ id: 1, type: 'ProjectAttributesComponent' }, { attributes: { Categories: [{ id: 1 }], Genres: [] } }), false);
    assert.equal(isPrintComponentEmpty({ id: 1, type: 'ProjectMaterialIssueComponent' }, { material_issues: { internal: [] } }), true);
    assert.equal(isPrintComponentEmpty({ id: 4, type: 'CrmContactListComponent' }, { crm_contact_lists: { 4: [] } }), true);
    assert.equal(isPrintComponentEmpty({ id: 4, type: 'CrmContactListComponent' }, { crm_contact_lists: { 4: [{ id: 1 }] } }), false);
    assert.equal(isPrintComponentEmpty({ id: 1, type: 'ProjectGroupComponent' }, { is_group: false, group: [] }), true);
    assert.equal(isPrintComponentEmpty({ id: 1, type: 'ProjectGroupComponent' }, { is_group: true, projectsOfGroup: [{ id: 2 }] }), false);
});

test('unknown component types are printed', () => {
    assert.equal(isPrintComponentEmpty({ id: 1, type: 'SomethingNew' }, {}), false);
});

test('placed components without component data are not printed', () => {
    assert.equal(isPlacedComponentVisible({ row: 1 }, {}), false);
    assert.equal(isPlacedComponentVisible({ row: 1, component: { id: 5, type: 'Title' } }, {}), true);
});

test('only body rows with visible content are printed, in order', () => {
    const project = { TextField: { 1: { data: { text: 'x' } } } };
    const body = [
        { row: 3, component: { id: 1, type: 'TextField' } },
        { row: 1, component: { id: 7, type: 'Title' } },
        { row: 2, component: { id: 8, type: 'TextArea' } },
        { row: 4 },
    ];
    assert.deepEqual(visibleBodyRows(body, project), [1, 3]);
});

test('component defaults without a stored project value count as empty for text renderers', () => {
    // Controller liefert ohne Projektwert die Komponentendaten; der Text-Renderer liest nur data.text
    assert.equal(isPrintComponentEmpty(textField, { TextField: { 1: { label: 'Regie', text: 'Vorgabe' } } }), true);
    // Auswahl-Renderer zeigen dagegen auch die Vorauswahl der Komponente
    assert.equal(isPrintComponentEmpty({ id: 2, type: 'DropDown' }, { DropDown: { 2: { selected: 'Vorauswahl' } } }), false);
});
