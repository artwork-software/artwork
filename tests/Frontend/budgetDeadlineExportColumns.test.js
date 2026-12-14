import test from 'node:test';
import assert from 'node:assert/strict';
import {
    aggregatedColumns,
    detailedColumns,
    initialColumnList,
    selectedColumnKeys,
    columnListFromTemplate,
} from '../../resources/js/Layouts/Components/Export/budgetDeadlineExportColumns.js';

test('KTR is the first column of both variants', () => {
    assert.equal(Object.keys(aggregatedColumns)[0], 'cost_center');
    assert.equal(Object.keys(detailedColumns)[0], 'cost_center');
});

test('variance columns exist only in the aggregated export, booking text only in the itemised one', () => {
    assert.ok('variance_costs' in aggregatedColumns);
    assert.ok(!('variance_costs' in detailedColumns));
    assert.ok('booking_text' in detailedColumns);
    assert.ok(!('booking_text' in aggregatedColumns));
});

test('selected keys follow the list order and skip unchecked columns', () => {
    const list = initialColumnList(aggregatedColumns);
    assert.equal(selectedColumnKeys(list).length, Object.keys(aggregatedColumns).length);

    const reordered = [list[2], list[0], { ...list[1], checked: false }];
    assert.deepEqual(selectedColumnKeys(reordered), ['project_name', 'cost_center']);
});

test('a template puts its columns first and leaves the rest unchecked', () => {
    const list = columnListFromTemplate(aggregatedColumns, ['sage', 'bogus', 'cost_center', 'sage']);

    assert.deepEqual(list.slice(0, 2).map((column) => column.key), ['sage', 'cost_center']);
    assert.ok(list.slice(0, 2).every((column) => column.checked));
    assert.ok(list.slice(2).every((column) => !column.checked));
    assert.equal(list.length, Object.keys(aggregatedColumns).length);
    assert.deepEqual(selectedColumnKeys(list), ['sage', 'cost_center']);
});
