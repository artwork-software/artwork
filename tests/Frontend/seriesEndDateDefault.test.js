import assert from 'node:assert/strict';
import test from 'node:test';
import { defaultSeriesEndDate, followStartDate } from '../../resources/js/Helper/seriesEndDateDefault.js';

test('ticking the series checkbox prefills the end date with the start date', () => {
    assert.equal(defaultSeriesEndDate(true, null, '2027-03-15'), '2027-03-15');
    assert.equal(defaultSeriesEndDate(true, '', '2027-03-15'), '2027-03-15');
});

test('an existing end date is kept', () => {
    assert.equal(defaultSeriesEndDate(true, '2027-06-01', '2027-03-15'), null);
});

test('nothing is prefilled without series or without a valid start date', () => {
    assert.equal(defaultSeriesEndDate(false, null, '2027-03-15'), null);
    assert.equal(defaultSeriesEndDate(true, null, null), null);
    assert.equal(defaultSeriesEndDate(true, null, '15.03.2027'), null);
});

test('a prefilled end date follows a changed start date', () => {
    assert.equal(followStartDate('2027-03-15', '2027-03-15', '2027-04-01'), '2027-04-01');
    assert.equal(followStartDate(null, null, '2027-04-01'), '2027-04-01');
});

test('a hand-picked end date stays when the start date changes', () => {
    assert.equal(followStartDate('2027-06-30', '2027-03-15', '2027-04-01'), null);
});

test('no change for an invalid start date or an unchanged value', () => {
    assert.equal(followStartDate('2027-03-15', '2027-03-15', ''), null);
    assert.equal(followStartDate('2027-04-01', '2027-03-15', '2027-04-01'), null);
});
