import test from 'node:test';
import assert from 'node:assert/strict';
import { isEventTypeHighlighted, NEUTRAL_EVENT_COLOR } from '../../resources/js/Helper/eventTypeHighlight.js';

test('without marked event types every event keeps its colour', () => {
    assert.equal(isEventTypeHighlighted({ id: 3 }, []), true);
    assert.equal(isEventTypeHighlighted({ id: 3 }, undefined), true);
    assert.equal(isEventTypeHighlighted(null, []), true);
});

test('with marked event types only those are coloured', () => {
    assert.equal(isEventTypeHighlighted({ id: 3 }, [3, 4]), true);
    assert.equal(isEventTypeHighlighted({ id: '4' }, [3, 4]), true);
    assert.equal(isEventTypeHighlighted({ id: 5 }, [3, 4]), false);
    assert.equal(isEventTypeHighlighted(null, [3, 4]), false);
});

test('neutral colour is the grey of events without project', () => {
    assert.equal(NEUTRAL_EVENT_COLOR, '#9E9E9E');
});
