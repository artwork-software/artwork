import test from 'node:test';
import assert from 'node:assert/strict';
import {register} from 'node:module';

register('./support/viteAliasHooks.mjs', import.meta.url);

const listeners = new Map();
globalThis.window = {
    addEventListener: (type, handler) => listeners.set(type, handler),
    removeEventListener: (type) => listeners.delete(type),
};

const {sageDragState, startSageDrag, endSageDrag} = await import(
    '../../resources/js/Layouts/Components/Budget/sageDragState.js'
);

test('Ablagezonen sind nur während des Ziehens einer Sage-Buchung aktiv', () => {
    assert.equal(sageDragState.active, false);

    startSageDrag();
    assert.equal(sageDragState.active, true);

    endSageDrag();
    assert.equal(sageDragState.active, false);
});

test('das Ende wird am Fenster erkannt, auch wenn das gezogene Element nach dem Ablegen verschwindet', () => {
    startSageDrag();
    assert.ok(listeners.has('dragend'));
    assert.ok(listeners.has('drop'));

    // Ablegen: das Fenster meldet drop, das gezogene Element selbst meldet nichts mehr
    listeners.get('drop')();

    assert.equal(sageDragState.active, false);
    assert.equal(listeners.size, 0);
});
