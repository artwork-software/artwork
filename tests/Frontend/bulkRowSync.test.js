import assert from 'node:assert/strict';
import test from 'node:test';
import {
    comparableAfterRemoteUpdate,
    comparableEvent,
    describeRowPosition,
    formatMoveDay,
    hasRowMoved,
    isRowSaving,
    locallyDirtyKeys,
    rememberRejectedSave,
    runRowSave,
    sortSnapshot,
    wasJustRejected,
} from '../../resources/js/Pages/Projects/Components/BulkComponents/bulkRowSync.js';

const row = (overrides = {}) => ({
    id: 7,
    name: 'Probe',
    type: {id: 1, name: 'Proben'},
    room: {id: 3, name: 'Kleiner Saal'},
    day: '2027-01-12',
    end_day: '2027-01-12',
    start_time: '09:00',
    end_time: '17:00',
    admission_time: null,
    is_planning: false,
    status: {id: 2},
    ...overrides,
});

test('nothing is dirty without a saved state or without local changes', () => {
    assert.equal(locallyDirtyKeys(row(), null).size, 0);
    assert.equal(locallyDirtyKeys(null, comparableEvent(row())).size, 0);
    assert.equal(locallyDirtyKeys(row(), comparableEvent(row())).size, 0);
});

test('unsaved local changes are reported by row field', () => {
    const saved = comparableEvent(row());
    const edited = row({start_time: '10:00', room: {id: 4, name: 'Studio B'}});

    assert.deepEqual([...locallyDirtyKeys(edited, saved)].sort(), ['room', 'start_time']);
});

test('a remote update becomes the saved state except for locally changed fields', () => {
    const saved = comparableEvent(row());
    // lokal: Startzeit geändert (ungespeichert); von außen kam eine neue Endzeit, die übernommen wurde
    const merged = row({start_time: '10:00', end_time: '18:00'});

    const next = comparableAfterRemoteUpdate(merged, saved, new Set(['start_time']));

    assert.equal(next.end_time, '18:00');
    assert.equal(next.start_time, '09:00');
    // die Startzeit gilt weiter als ungespeichert, die Endzeit nicht
    assert.deepEqual([...locallyDirtyKeys(merged, next)], ['start_time']);
    assert.deepEqual(comparableAfterRemoteUpdate(merged, saved, new Set()), comparableEvent(merged));
});

test('a kept room keeps its saved name for the reset after a failed room change', () => {
    const saved = comparableEvent(row());
    const merged = row({room: {id: 4, name: 'Studio B'}});

    const next = comparableAfterRemoteUpdate(merged, saved, new Set(['room']));

    assert.equal(next.roomId, 3);
    assert.equal(next.roomName, 'Kleiner Saal');
});

test('the sort snapshot holds exactly the values the list sorts and groups by', () => {
    const event = row();
    assert.deepEqual(sortSnapshot(event), {
        day: '2027-01-12', start_time: '09:00', room: event.room, type: event.type,
    });
});

test('a row has moved when other rows changed sides', () => {
    assert.equal(hasRowMoved(['a', 'b', 'c'], ['a', 'c', 'b'], 'b'), true);
    assert.equal(hasRowMoved(['a', 'b', 'c'], ['b', 'a', 'c'], 'b'), true);
    assert.equal(hasRowMoved(['a', 'b', 'c'], ['a', 'b', 'c'], 'b'), false);
});

test('added or removed neighbours are not a move', () => {
    assert.equal(hasRowMoved(['a', 'b', 'c'], ['a', 'x', 'b', 'c'], 'b'), false);
    assert.equal(hasRowMoved(['a', 'b', 'c'], ['b', 'c'], 'b'), false);
    assert.equal(hasRowMoved(['a', 'b'], ['a'], 'b'), false);
    assert.equal(hasRowMoved(['a'], ['a', 'b'], 'b'), false);
});

test('the new position is described by the active sorting', () => {
    const event = row();
    assert.equal(formatMoveDay('2027-01-12'), 'Di., 12.01.2027');
    assert.equal(formatMoveDay(null), '');
    assert.equal(describeRowPosition(event, 3), 'Di., 12.01.2027, 09:00 · Kleiner Saal');
    assert.equal(describeRowPosition(event, 1), 'Kleiner Saal · Di., 12.01.2027, 09:00');
    assert.equal(describeRowPosition(event, 2), 'Proben · Di., 12.01.2027, 09:00');
    assert.equal(describeRowPosition(row({start_time: '', room: null}), 0), 'Di., 12.01.2027');
});

test('a change during a running save is saved afterwards instead of being dropped', async () => {
    const calls = [];
    let release;
    const first = runRowSave(1, () => new Promise((resolve) => {
        calls.push('first');
        release = resolve;
    }));
    assert.equal(isRowSaving(1), true);

    // zwei weitere Änderungen während des Speicherns: die letzte gewinnt, genau ein Nachlauf
    await runRowSave(1, async () => calls.push('dropped'));
    await runRowSave(1, async () => calls.push('second'));
    assert.deepEqual(calls, ['first']);

    release();
    await first;
    assert.deepEqual(calls, ['first', 'second']);
    assert.equal(isRowSaving(1), false);
});

test('saves of different events do not wait for each other', async () => {
    const calls = [];
    let release;
    const first = runRowSave('a', () => new Promise((resolve) => { release = resolve; }));
    await runRowSave('b', async () => calls.push('b'));
    assert.deepEqual(calls, ['b']);
    release();
    await first;
});

test('a failing save frees the event for the next save', async () => {
    await assert.rejects(runRowSave(9, async () => { throw new Error('boom'); }));
    assert.equal(isRowSaving(9), false);
});

test('a state the server just rejected is not sent again right away', () => {
    const state = comparableEvent(row({start_time: '10:00'}));
    assert.equal(wasJustRejected(7, state, 1000), false);

    rememberRejectedSave(7, state, 1000);
    assert.equal(wasJustRejected(7, comparableEvent(row({start_time: '10:00'})), 1500), true);
    // eine andere Eingabe und ein anderer Termin speichern normal
    assert.equal(wasJustRejected(7, comparableEvent(row({start_time: '11:00'})), 1500), false);
    assert.equal(wasJustRejected(8, state, 1500), false);
    // später darf derselbe Stand erneut versucht werden
    assert.equal(wasJustRejected(7, state, 4000), false);
});
