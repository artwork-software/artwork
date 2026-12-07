import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('timeline icon in the shift plan event tile sits at the top, away from the cell "+" buttons in the bottom-right corner', () => {
    const source = read('resources/js/Pages/Shifts/Components/SingleEventInShiftPlan.vue');
    const timelineClick = source.indexOf('@click.stop="openTimelineModal"');

    assert.ok(timelineClick > -1, 'timeline icon missing in the event tile');

    const wrapperStart = source.lastIndexOf('<div', timelineClick);
    const wrapper = source.slice(wrapperStart, timelineClick);

    assert.match(wrapper, /\bself-start\b/, 'timeline icon must be aligned to the top of the tile');
    assert.doesNotMatch(wrapper, /\bself-(center|end)\b/, 'timeline icon must not sit in the middle or at the bottom');
});

test('the shift plan cell "+" buttons stay in the bottom-right corner at 28px', () => {
    const source = read('resources/js/Pages/Shifts/ShiftPlan.vue');

    assert.match(source, /group-hover:inline-flex hidden absolute bottom-2 right-1 z-20/);
    assert.match(source, /tooltip-text="\$t\('Add Shift'\)"[\s\S]*?classes-button="[^"]*\bsize-7\b/);
});
