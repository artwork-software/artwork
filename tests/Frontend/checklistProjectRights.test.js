import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const checklistFiles = [
    'resources/js/Components/Checklist/ChecklistFunctionBar.vue',
    'resources/js/Components/Checklist/ChecklistListView.vue',
    'resources/js/Components/Checklist/ChecklistKanbanView.vue',
    'resources/js/Components/Checklist/Components/SingleChecklistListView.vue',
    'resources/js/Components/Checklist/Components/SingleChecklistInKanbanView.vue',
    'resources/js/Components/Checklist/Components/SingleTaskInListView.vue',
    'resources/js/Components/Checklist/Components/SingleTaskInKanbanView.vue',
    'resources/js/Pages/Projects/Components/ChecklistComponent.vue',
    'resources/js/Pages/Projects/Components/ChecklistAllComponent.vue',
];

test('To-Do-Bausteine lesen das Projekt-Schreibrecht nicht aus project.write_auth', () => {
    // Das Feld gibt es am Projekt der Tab-Seite nicht: die Liste war immer leer, und Teammitglieder
    // mit Schreibrecht sahen weder "Neue Checkliste" noch die Menüs.
    for (const file of checklistFiles) {
        const source = read(file);
        assert.doesNotMatch(source, /write_auth/, file);
        assert.doesNotMatch(source, /projectCanWriteIds|project-can-write-ids/, file);
    }
});

test('"Neue Checkliste" im Projekt hängt allein an der Bearbeitbarkeit des Bausteins', () => {
    const bar = read('resources/js/Components/Checklist/ChecklistFunctionBar.vue');
    assert.match(bar, /v-if="canEditComponent \|\| !project"/);
});

test('Listen-Menü und Aufgaben-Verwaltung folgen ebenfalls nur canEditComponent', () => {
    for (const file of [
        'resources/js/Components/Checklist/Components/SingleChecklistListView.vue',
        'resources/js/Components/Checklist/Components/SingleChecklistInKanbanView.vue',
    ]) {
        assert.match(read(file), /<BaseMenu[^>]*v-if="canEditComponent \|\| isInOwnTaskManagement"/, file);
    }

    for (const file of [
        'resources/js/Components/Checklist/Components/SingleTaskInListView.vue',
        'resources/js/Components/Checklist/Components/SingleTaskInKanbanView.vue',
    ]) {
        assert.match(read(file), /return !!props\.canEditComponent \|\| !!props\.isInOwnTaskManagement/, file);
    }
});

test('canEditComponent deckt alle Wege zum Projekt-Schreibrecht ab', () => {
    const permission = read('resources/js/Composeables/Permission.js');
    assert.match(permission, /if \(can\('write projects'\)\) \{\s+return canSeeComponent\(component\);/);
    assert.match(permission, /headerObject\?\.canWriteProject/);
});

test('kein Projekt-Baustein liest das Schreibrecht aus project.write_auth der Projektseite', () => {
    // write_auth setzen nur die Projektübersicht, das Drucklayout und der nachgeladene Team-Baustein
    // (teamProject). Am Projekt der Tab-Seite fehlt das Feld.
    for (const file of [
        'resources/js/Pages/Projects/Components/ProjectStateComponent.vue',
        'resources/js/Pages/Projects/Components/ProjectAttributesComponent.vue',
        'resources/js/Pages/Projects/Components/ArtistNameDisplayComponent.vue',
    ]) {
        assert.doesNotMatch(read(file), /write_auth/, file);
    }
});

test('Projektstatus und Eigenschaften folgen der Bearbeitbarkeit des Bausteins', () => {
    const state = read('resources/js/Pages/Projects/Components/ProjectStateComponent.vue');
    assert.match(state, /canEdit\(\) \{[^}]*return !!this\.canEditComponent;/s);

    const attributes = read('resources/js/Pages/Projects/Components/ProjectAttributesComponent.vue');
    assert.match(attributes, /v-if="canEditComponent"/);
});

test('Projektkopf, Stammdaten, Kostenträger und Künstler*innen nutzen das Schreibrecht vom Server', () => {
    for (const file of [
        'resources/js/Pages/Projects/Tab/Components/ProjectHeaderComponent.vue',
        'resources/js/Pages/Projects/Components/ProjectBasicDataDisplayComponent.vue',
        'resources/js/Pages/Projects/Components/ProjectCostCenterDisplayComponent.vue',
        'resources/js/Pages/Projects/Components/ArtistNameDisplayComponent.vue',
    ]) {
        assert.match(read(file), /headerObject\?\.canWriteProject === true/, file);
    }
});
