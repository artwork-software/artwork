import assert from 'node:assert/strict';
import test from 'node:test';

import {
    componentTextCounter,
    componentTextLength,
    componentTextLimit,
} from '../../resources/js/Helper/componentTextLimit.js';

test('Grenze aus den Komponenten-Einstellungen: Zahl oder keine Begrenzung', () => {
    assert.equal(componentTextLimit({ max_length: 135 }), 135);
    assert.equal(componentTextLimit({ max_length: '40' }), 40);
    for (const data of [undefined, null, {}, { max_length: null }, { max_length: '' }, { max_length: 0 }, { max_length: -3 }, { max_length: 'x' }]) {
        assert.equal(componentTextLimit(data), null);
    }
});

test('Zeilenumbruch und Emoji zählen je als ein Zeichen (wie auf dem Server)', () => {
    assert.equal(componentTextLength('äö\r\n🎭ß'), 5);
    assert.equal(componentTextLength('a\nb'), 3);
    assert.equal(componentTextLength(null), 0);
});

test('Zähler zeigt Stand und Überschreitung, ohne Grenze gibt es keinen Zähler', () => {
    assert.equal(componentTextCounter('abc', {}), null);
    assert.deepEqual(componentTextCounter('abc', { max_length: 5 }), { length: 3, limit: 5, exceeded: false, label: '3 / 5' });
    assert.equal(componentTextCounter('abcdef', { max_length: 5 }).exceeded, true);
});
