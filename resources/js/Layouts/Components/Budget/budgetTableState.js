/**
 * Geteilter, flüchtiger Zustand der Budgettabelle. Haupt-, Unterpositionen und die
 * BudgetComponent leben im selben Fenster und greifen gemeinsam darauf zu, statt
 * Auswahl, Suchtreffer und "wird gelöscht" über mehrere Ebenen durchzureichen.
 */
import { reactive } from 'vue';

export const budgetCellSelection = reactive({
    // cellId -> true
    ids: {},
    // Ausgangszelle für die Bereichsauswahl per Umschalt-Klick
    anchorId: null,
});

export function clearBudgetCellSelection() {
    budgetCellSelection.ids = {};
    budgetCellSelection.anchorId = null;
}

export const budgetSearchState = reactive({
    // "row:12" / "sub:3" / "main:1" -> true
    matchedKeys: {},
    activeKey: null,
});

export function resetBudgetSearchState() {
    budgetSearchState.matchedKeys = {};
    budgetSearchState.activeKey = null;
}

export const budgetPendingDeletes = reactive({
    // "row:12" / "sub:3" / "main:1" / "column:7" -> true, solange "Rückgängig" möglich ist
    keys: {},
});

/**
 * Neu angelegte Zeilen und Positionen: das Budget lädt nach dem Anlegen neu, die Antwort nennt
 * die neue ID nicht. Vor dem Anlegen merken wir uns die bekannten Geschwister; die Liste, die
 * danach einen unbekannten Eintrag enthält, bekommt Fokus und Hervorhebung.
 */
export const budgetNewEntry = reactive({
    // { kind: 'row'|'sub'|'main', parentId, knownIds: { [id]: true } }
    expected: null,
    // "sub:3" / "main:1": Namensfeld öffnet sich, sobald die Komponente eingehängt ist
    editKey: null,
    // "row:12" / "sub:3" / "main:1": kurz hervorgehoben
    highlightKey: null,
});

let highlightTimeout = null;

export function expectBudgetEntry(kind, parentId, siblings) {
    budgetNewEntry.expected = {
        kind,
        parentId,
        knownIds: Object.fromEntries((siblings ?? []).map(entry => [entry.id, true])),
    };
}

export function claimNewBudgetEntry(kind, parentId, entries) {
    const expected = budgetNewEntry.expected;
    if (!expected || expected.kind !== kind || expected.parentId !== parentId) {
        return null;
    }
    const fresh = (entries ?? []).find(entry => !expected.knownIds[entry.id]);
    if (!fresh) {
        return null;
    }
    budgetNewEntry.expected = null;
    budgetNewEntry.highlightKey = `${kind}:${fresh.id}`;
    window.clearTimeout(highlightTimeout);
    highlightTimeout = window.setTimeout(() => {
        budgetNewEntry.highlightKey = null;
    }, 2500);
    return fresh;
}
