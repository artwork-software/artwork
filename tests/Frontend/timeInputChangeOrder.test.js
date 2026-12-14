import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('BaseInput completes a short time like "9" before the parent change handler runs', () => {
    const source = read('resources/js/Artwork/Inputs/BaseInput.vue');

    assert.match(source, /onChange: _onChange, \.\.\.rest } = attrs/, 'parent onChange must not be bound before the own change handler');
    assert.match(source, /@change="handleChange"/);

    const handler = source.slice(source.indexOf('function handleChange('), source.indexOf('function handleEnter('));
    assert.ok(handler.indexOf('maybeAutofillTime(e)') > -1, 'handleChange must normalize the time');
    assert.ok(
        handler.indexOf('maybeAutofillTime(e)') < handler.indexOf('attrs.onChange'),
        'time must be normalized before the parent change handler is called',
    );
});

test('the event dialog sends no collision count for a half-typed time and ignores stale answers', () => {
    const source = read('resources/js/Layouts/Components/EventComponent.vue');
    const check = source.slice(source.indexOf('async function checkCollisions()'), source.indexOf('function checkYear('));

    assert.match(check, /if \(!startFull \|\| !endFull\) return/);
    assert.ok(
        check.indexOf('if (!startFull || !endFull) return') < check.indexOf("axios.post('/collision/room'"),
        'invalid times must be filtered before the request',
    );
    assert.match(check, /if \(requestId !== collisionCountRequestId\) return/);
});
