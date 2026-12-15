import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { buildCollisionTooltip } from '../../resources/js/Composeables/shiftCollisionTooltip.js';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const labels = { heading: 'Kollisionen:', individualTimeLabel: 'Individuelle Zeit', allDayLabel: 'ganztags' };
const day = (value) => new Date(value).toLocaleDateString();

test('the collision tooltip separates its lines with line breaks instead of HTML', () => {
    const text = buildCollisionTooltip([
        { start: '2026-09-14 12:00', end: '2026-09-14 20:00', craftAbbreviation: 'TON' },
        { start: '2026-09-14 22:00', end: '2026-09-15 03:00', craftAbbreviation: '' },
    ], labels);

    assert.doesNotMatch(text, /</);
    assert.deepEqual(text.split('\n'), [
        'Kollisionen:',
        `TON ${day('2026-09-14T12:00')} 12:00 - 20:00`,
        `${day('2026-09-14T22:00')} 22:00 - ${day('2026-09-15T03:00')} 03:00`,
    ]);
});

test('the collision tooltip names individual times by title and marks full days', () => {
    const text = buildCollisionTooltip([
        { isIndividualTime: true, title: 'Probe', start: '2026-09-14 09:00', end: '2026-09-14 11:00', fullDay: false },
        { isIndividualTime: true, title: null, start: '2026-09-14 00:00', end: '2026-09-15 00:00', fullDay: true },
    ], labels);

    assert.deepEqual(text.split('\n'), [
        'Kollisionen:',
        `Probe ${day('2026-09-14T09:00')} 09:00 - 11:00`,
        `Individuelle Zeit ${day('2026-09-14T00:00')} (ganztags)`,
    ]);
});

test('the assignment menu builds its collision tooltip without <br>', () => {
    const source = read('resources/js/Pages/Shifts/DailyViewComponents/SingleShiftInDailyShiftView.vue');

    assert.match(source, /buildCollisionTooltip\(user\.collisionShifts/);
    assert.doesNotMatch(source, /<br>/);
});

test('the individual shift note is edited on a local draft so the clear button empties the field', () => {
    const source = read('resources/js/Pages/Shifts/DailyViewComponents/SingleEntityInShift.vue');

    assert.match(source, /v-model="shortDescriptionDraft"/);
    assert.doesNotMatch(source, /v-model="person\.pivot\.short_description"/);
    assert.match(source, /short_description: shortDescription,/);
});

test('a shift card in the calendar day view fills the height of its time span', () => {
    const source = read('resources/js/Components/Calendar/Elements/ShiftInCalendarCell.vue');

    assert.match(source, /isInDailyView \? 'h-full hover:h-auto hover:min-h-full' : ''/);
});
