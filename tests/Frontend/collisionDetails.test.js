import assert from 'node:assert/strict';
import test from 'node:test';
import { collisionDetailsKey, formatCollisionPeriod, germanDate, unlistedCollisionCount } from '../../resources/js/Helper/collisionDetails.js';

test('germanDate turns ISO dates into German notation', () => {
    assert.equal(germanDate('2027-01-12'), '12.01.2027');
    assert.equal(germanDate(null), '');
});

test('a same-day conflict shows date and time span', () => {
    assert.equal(
        formatCollisionPeriod({ start_date: '2027-01-12', end_date: '2027-01-12', start_time: '10:00', end_time: '12:00' }),
        '12.01.2027, 10:00–12:00',
    );
});

test('a conflict across midnight shows both dates', () => {
    assert.equal(
        formatCollisionPeriod({ start_date: '2027-01-12', end_date: '2027-01-13', start_time: '22:00', end_time: '02:00' }),
        '12.01.2027, 22:00 – 13.01.2027, 02:00',
    );
});

test('all-day conflicts show only the date with the label', () => {
    assert.equal(
        formatCollisionPeriod({ start_date: '2027-01-12', end_date: '2027-01-12', start_time: '00:00', end_time: '23:59', all_day: true }, 'Ganztägig'),
        '12.01.2027 (Ganztägig)',
    );
    assert.equal(
        formatCollisionPeriod({ start_date: '2027-01-12', end_date: '2027-01-14', start_time: '00:00', end_time: '23:59', all_day: true }, 'Ganztägig'),
        '12.01.2027 – 14.01.2027 (Ganztägig)',
    );
});

test('unlisted conflicts are the difference between total and listed events', () => {
    assert.equal(unlistedCollisionCount({ events: [{}, {}], total: 5 }), 3);
    assert.equal(unlistedCollisionCount({ events: [{}], total: 1 }), 0);
    assert.equal(unlistedCollisionCount(null), 0);
});

test('nothing is loaded without room, period or conflict', () => {
    assert.equal(collisionDetailsKey(null, 'a', 'b', null, 2), null);
    assert.equal(collisionDetailsKey(3, null, 'b', null, 2), null);
    assert.equal(collisionDetailsKey(3, 'a', 'b', null, 0), null);
    assert.equal(collisionDetailsKey(3, 'a', 'b', 7, 2), '3|a|b|7|2');
});
