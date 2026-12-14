import test from 'node:test';
import assert from 'node:assert/strict';
import {
    budgetNewEntry,
    claimNewBudgetEntry,
    expectBudgetEntry,
} from '../../resources/js/Layouts/Components/Budget/budgetTableState.js';

// claimNewBudgetEntry setzt die Hervorhebung über window.setTimeout zurück
globalThis.window = globalThis.window ?? {
    setTimeout: () => 0,
    clearTimeout: () => {},
};

const reset = () => {
    budgetNewEntry.expected = null;
    budgetNewEntry.editKey = null;
    budgetNewEntry.highlightKey = null;
};

test('ohne Erwartung wird nach dem Nachladen kein Eintrag als neu erkannt', () => {
    reset();
    assert.equal(claimNewBudgetEntry('row', 5, [{id: 1}, {id: 2}]), null);
    assert.equal(budgetNewEntry.highlightKey, null);
});

test('der unbekannte Eintrag der erwarteten Liste wird erkannt und hervorgehoben', () => {
    reset();
    expectBudgetEntry('row', 5, [{id: 1}, {id: 2}]);

    const fresh = claimNewBudgetEntry('row', 5, [{id: 1}, {id: 9}, {id: 2}]);

    assert.deepEqual(fresh, {id: 9});
    assert.equal(budgetNewEntry.highlightKey, 'row:9');
    assert.equal(budgetNewEntry.expected, null);
});

test('eine andere Liste oder Ebene löst die Erwartung nicht ein', () => {
    reset();
    expectBudgetEntry('row', 5, [{id: 1}]);

    assert.equal(claimNewBudgetEntry('row', 6, [{id: 1}, {id: 9}]), null);
    assert.equal(claimNewBudgetEntry('sub', 5, [{id: 1}, {id: 9}]), null);
    assert.notEqual(budgetNewEntry.expected, null);
});

test('die Erwartung bleibt bestehen, solange die Liste noch den alten Stand zeigt', () => {
    reset();
    expectBudgetEntry('main', 'BUDGET_TYPE_COST', [{id: 1}]);

    assert.equal(claimNewBudgetEntry('main', 'BUDGET_TYPE_COST', [{id: 1}]), null);
    assert.deepEqual(claimNewBudgetEntry('main', 'BUDGET_TYPE_COST', [{id: 1}, {id: 2}]), {id: 2});
});

test('in einer leeren Liste ist der erste Eintrag der neue', () => {
    reset();
    expectBudgetEntry('sub', 3, []);

    assert.deepEqual(claimNewBudgetEntry('sub', 3, [{id: 4}]), {id: 4});
    assert.equal(budgetNewEntry.highlightKey, 'sub:4');
});
