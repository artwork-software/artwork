import test from 'node:test';
import assert from 'node:assert/strict';
import {register} from 'node:module';

register('./support/viteAliasHooks.mjs', import.meta.url);

const {buildHistoryDays, appendHistoryGroups, groupLegacyHistory} = await import('../../resources/js/Layouts/Components/projectHistoryRows.js');
const {latestChangeFor, setLatestChange} = await import('../../resources/js/Pages/Projects/projectLatestChange.js');

const entry = (id, at) => ({id, key: `Eintrag ${id}`, values: [], at});
const jannik = {id: 1, first_name: 'Jannik'};
const other = {id: 2, first_name: 'Ada'};

test('ab drei Einträgen wird gebündelt, darunter bleibt jede Änderung eine eigene Zeile', () => {
    const days = buildHistoryDays([
        {id: 9, changer: jannik, at: '2026-12-14T10:12:00', entries: [entry(9, '2026-12-14T10:12:00'), entry(8, '2026-12-14T10:08:00'), entry(7, '2026-12-14T10:00:00')]},
        {id: 6, changer: other, at: '2026-12-14T09:00:00', entries: [entry(6, '2026-12-14T09:00:00'), entry(5, '2026-12-14T08:58:00')]},
        {id: 4, changer: jannik, at: '2026-12-13T23:00:00', entries: [entry(4, '2026-12-13T23:00:00')]},
    ]);

    assert.equal(days.length, 2);
    assert.deepEqual(days[0].rows.map(row => row.type), ['bundle', 'entry', 'entry']);
    assert.equal(days[0].rows[0].entries.length, 3);
    assert.deepEqual(days[0].rows.slice(1).map(row => row.entry.id), [6, 5]);
    assert.deepEqual(days[1].rows.map(row => row.id), ['entry-4']);
});

test('leere Gruppen und fehlende Daten ergeben keine Zeilen', () => {
    assert.deepEqual(buildHistoryDays(undefined), []);
    assert.deepEqual(buildHistoryDays([{id: 1, changer: jannik, at: '2026-12-14T10:00:00', entries: []}]), []);
});

test('eine nachgeladene Seite setzt ein Bündel über die Seitengrenze fort', () => {
    const first = [{id: 9, changer: jannik, at: '2026-12-14T10:12:00', entries: [entry(9, '2026-12-14T10:12:00'), entry(8, '2026-12-14T10:08:00')]}];
    const merged = appendHistoryGroups(first, [
        {id: 7, changer: jannik, at: '2026-12-14T10:03:00', entries: [entry(7, '2026-12-14T10:03:00')]},
        {id: 6, changer: jannik, at: '2026-12-14T08:00:00', entries: [entry(6, '2026-12-14T08:00:00')]},
    ]);

    assert.deepEqual(merged.map(group => group.entries.map(e => e.id)), [[9, 8, 7], [6]]);
    assert.equal(first[0].entries.length, 2, 'die geladene Seite bleibt unverändert');
});

test('andere Person oder zu große Lücke bleiben getrennt', () => {
    const first = [{id: 9, changer: jannik, at: '2026-12-14T10:12:00', entries: [entry(9, '2026-12-14T10:12:00')]}];

    assert.equal(appendHistoryGroups(first, [{id: 7, changer: other, at: '2026-12-14T10:11:00', entries: [entry(7, '2026-12-14T10:11:00')]}]).length, 2);
    assert.equal(appendHistoryGroups(first, [{id: 7, changer: jannik, at: '2026-12-14T09:30:00', entries: [entry(7, '2026-12-14T09:30:00')]}]).length, 2);
});

test('der Projektkopf nimmt die gemeldete Änderung nur für das eigene Projekt', () => {
    const fallback = {created_at: 'gestern'};
    assert.equal(latestChangeFor(5, fallback), fallback);

    setLatestChange(5, {created_at: 'vor 0 Sekunden'});
    assert.equal(latestChangeFor(5, fallback).created_at, 'vor 0 Sekunden');
    assert.equal(latestChangeFor('5', fallback).created_at, 'vor 0 Sekunden');
    assert.equal(latestChangeFor(6, fallback), fallback);

    setLatestChange(5, null);
    assert.equal(latestChangeFor(5, fallback).created_at, 'vor 0 Sekunden', 'ohne neue Angabe bleibt der letzte Stand');
});

const legacy = (id, at, changer, key = `Eintrag ${id}`) => ({
    id, at, created_at: 'vor 2 Stunden', change_by: changer,
    changes: [{type: 'project', translationKey: key, translationKeyPlaceholderValues: ['x']}],
});

test('fertige Verlaufslisten werden wie der Projektverlauf gruppiert, auch unsortiert', () => {
    const groups = groupLegacyHistory([
        legacy(1, '2026-12-14T10:00:00', jannik),
        legacy(3, '2026-12-14T10:08:00', jannik),
        legacy(2, '2026-12-14T10:04:00', jannik),
        legacy(4, '2026-12-14T11:30:00', other),
        {id: 5, at: '2026-12-14T12:00:00', changes: []},
    ]);

    assert.deepEqual(groups.map(group => [group.changer.id, group.entries.map(e => e.id)]), [[2, [4]], [1, [3, 2, 1]]]);
    assert.deepEqual(groups[0].entries[0].values, ['x']);
    assert.equal(buildHistoryDays(groups)[0].rows[1].type, 'bundle');
});

test('Urheber aus allen drei bisherigen Formen, Objekt statt Liste, kein Urheber wird nicht gebündelt', () => {
    const inline = {id: 1, at: '2026-12-14T10:00:00', changes: [{translationKey: 'A', changed_by: other}]};
    const asChanger = {id: 2, at: '2026-12-13T10:00:00', changer: jannik, changes: [{translationKey: 'B'}]};
    assert.deepEqual(groupLegacyHistory({0: inline, 1: asChanger}).map(g => g.changer.id), [2, 1]);

    const anonymous = [1, 2, 3].map(id => ({id, at: `2026-12-14T10:0${id}:00`, changes: [{translationKey: 'C'}]}));
    assert.equal(groupLegacyHistory(anonymous).length, 3);
    assert.deepEqual(groupLegacyHistory(null), []);
});

test('ohne exakten Zeitpunkt bleibt die Reihenfolge, die fertige Zeitangabe und ein Block ohne Tag', () => {
    const groups = groupLegacyHistory([
        {created_at: '01.12.2026, 10:00', change_by: jannik, changes: [{translationKey: 'Neu'}]},
        {created_at: '30.11.2026, 09:00', change_by: jannik, changes: [{translationKey: 'Alt'}]},
    ]);
    const days = buildHistoryDays(groups);

    assert.equal(days.length, 1);
    assert.equal(days[0].at, null);
    assert.deepEqual(days[0].rows.map(row => [row.type, row.entry.key, row.entry.label, row.at]), [
        ['entry', 'Neu', '01.12.2026, 10:00', null],
        ['entry', 'Alt', '30.11.2026, 09:00', null],
    ]);
});
