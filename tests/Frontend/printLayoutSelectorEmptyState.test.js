import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const source = readFileSync(
    new URL('../../resources/js/Pages/Projects/Components/PrintLayoutSelectorModal.vue', import.meta.url),
    'utf8'
);

test('empty state depends on the layout list, not on the description of the selected layout', () => {
    const emptyState = source.match(/<EmptyState[^>]*>/s)?.[0] ?? '';

    assert.match(emptyState, /v-if="activePrintLayouts\.length === 0"/);
    assert.doesNotMatch(emptyState, /v-else/);
});
