import test from 'node:test';
import assert from 'node:assert/strict';
import {
    NO_CONTRACT_STATUS,
    contractStatusFromOption,
    contractStatusOptions,
} from '../../resources/js/Helper/contractStatusOptions.js';

const statuses = [{name: 'Final'}, {name: 'Gedruckt'}, {name: 'Unterschrieben'}];

test('options start with "no status" and list the maintained statuses', () => {
    assert.deepEqual(contractStatusOptions(statuses, '', 'Kein Status').map(option => option.value), [
        NO_CONTRACT_STATUS, 'Final', 'Gedruckt', 'Unterschrieben',
    ]);
    assert.equal(contractStatusOptions(statuses, null, 'Kein Status')[0].label, 'Kein Status');
});

test('an older free text stays selectable until it is changed', () => {
    const options = contractStatusOptions(statuses, 'liegt beim Anwalt', 'Kein Status');
    assert.equal(options.at(-1).value, 'liegt beim Anwalt');
    // Ein gepflegter Wert wird nicht doppelt aufgeführt
    assert.equal(contractStatusOptions(statuses, 'Final', 'Kein Status').length, 4);
});

test('the "no status" entry is stored as empty text', () => {
    assert.equal(contractStatusFromOption(NO_CONTRACT_STATUS), '');
    assert.equal(contractStatusFromOption(null), '');
    assert.equal(contractStatusFromOption('Final'), 'Final');
});
