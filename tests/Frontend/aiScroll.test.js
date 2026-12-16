import assert from 'node:assert/strict';
import test from 'node:test';

import { isNearBottom, STICK_THRESHOLD_PX } from '../../resources/js/Components/AiAssistant/aiScroll.js';

// KI-Bar: mitscrollen nur, solange die Person unten ist.

test('at the bottom or within the threshold the bar sticks to new content', () => {
    assert.equal(isNearBottom({ scrollHeight: 1000, scrollTop: 600, clientHeight: 400 }), true);
    assert.equal(isNearBottom({ scrollHeight: 1000, scrollTop: 600 - STICK_THRESHOLD_PX, clientHeight: 400 }), true);
});

test('after scrolling up the bar stays where the person is reading', () => {
    assert.equal(isNearBottom({ scrollHeight: 1000, scrollTop: 200, clientHeight: 400 }), false);
});

test('without a scroll area there is nothing to keep', () => {
    assert.equal(isNearBottom(null), true);
});
