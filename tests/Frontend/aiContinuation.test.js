import assert from 'node:assert/strict';
import test from 'node:test';

import { continuationFrom } from '../../resources/js/Components/AiAssistant/aiContinuation.js';

// ai-plan-continue / Protokoll 1.4: nach einer Bestaetigung laeuft ein Plan mit dem naechsten Schritt weiter.

test('a valid continue event is taken over', () => {
    assert.deepEqual(
        continuationFrom({ message: ' Weiter mit Schritt 2 von 3: Ton-Schicht anlegen ', step: 2, of: 3 }),
        { message: 'Weiter mit Schritt 2 von 3: Ton-Schicht anlegen', step: 2, of: 3 },
    );
});

test('malformed continue events are dropped', () => {
    assert.equal(continuationFrom(null), null);
    assert.equal(continuationFrom({ message: '', step: 2, of: 3 }), null);
    assert.equal(continuationFrom({ message: 'x'.repeat(301), step: 2, of: 3 }), null);
    assert.equal(continuationFrom({ message: 'Weiter', step: 1, of: 3 }), null);
    assert.equal(continuationFrom({ message: 'Weiter', step: 4, of: 3 }), null);
    assert.equal(continuationFrom({ message: 'Weiter', step: '2', of: 3 }), null);
});
