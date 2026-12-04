import assert from 'node:assert/strict';
import test from 'node:test';
import { mergeShiftUpdate } from '../../resources/js/Helper/listViewShiftUpdate.js';

const existingShift = () => ({
    id: 7,
    start: '10:00',
    end: '14:00',
    start_date: '2026-12-14',
    end_date: '2026-12-14',
    description: 'Aufbau',
    craft_id: 1,
    craft: { id: 1, name: 'Ton', abbreviation: 'T', color: '#123456' },
    shift_group_id: null,
    is_committed: false,
    break_minutes: 0,
    workers: [{ id: 1, type: 'user', pivot: { id: 11, shift_qualification_id: 3 } }],
    shifts_qualifications: [{ shift_qualification_id: 3, value: 4 }],
    globalQualifications: [],
});

test('returns a new object so the shift component receives a changed prop', () => {
    // Nachgeladene Blöcke sind nicht reaktiv: nur eine neue Referenz erreicht SingleShiftInDailyShiftView
    const existing = existingShift();
    const workers = [...existing.workers, { id: 2, type: 'user', pivot: { id: 12, shift_qualification_id: 3 } }];

    const updated = mergeShiftUpdate(existing, { id: 7, workers });

    assert.notEqual(updated, existing);
    assert.deepEqual(updated.workers.map((worker) => worker.id), [1, 2]);
    assert.equal(existing.workers.length, 1, 'the loaded shift stays untouched');
    assert.equal(updated.start_date, '2026-12-14');
    assert.equal(updated.description, 'Aufbau');
});

test('applies a cleared description and keeps fields the broadcast does not carry', () => {
    const updated = mergeShiftUpdate(existingShift(), { id: 7, description: null, isCommitted: true });

    assert.equal(updated.description, null);
    assert.equal(updated.is_committed, true);
    assert.equal(updated.start, '10:00');
    assert.equal(updated.workers.length, 1);
});

test('resolves a changed craft from the page crafts when the broadcast only has the id', () => {
    const crafts = [{ id: 2, name: 'Licht', abbreviation: 'L', color: '#abcdef', extra: 'ignored' }];

    const updated = mergeShiftUpdate(existingShift(), { id: 7, craftId: 2 }, crafts);

    assert.equal(updated.craft_id, 2);
    assert.deepEqual(updated.craft, { id: 2, name: 'Licht', abbreviation: 'L', color: '#abcdef' });
});

test('takes over a shift group change including the reset to no group', () => {
    const grouped = mergeShiftUpdate(existingShift(), { id: 7, shiftGroupId: 5 });
    assert.equal(grouped.shift_group_id, 5);

    const ungrouped = mergeShiftUpdate({ ...existingShift(), shift_group_id: 5 }, { id: 7, shiftGroupId: null });
    assert.equal(ungrouped.shift_group_id, null);
});
