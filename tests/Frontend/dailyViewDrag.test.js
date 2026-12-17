import test from 'node:test';
import assert from 'node:assert/strict';
import {
    clockMinutes,
    dayDistance,
    dayOf,
    drawnRange,
    droppedStartMinutes,
    durationMinutes,
    formatStart,
    isDraggableEvent,
    isSamePlace,
    shiftDay,
} from '../../resources/js/Helper/dailyViewDrag.js';

const event = (overrides = {}) => ({
    id: 1,
    start: '2026-12-17T10:00:00+01:00',
    end: '2026-12-17T12:30:00+01:00',
    roomId: 3,
    allDay: false,
    ...overrides,
});

test('liest Uhrzeit und Tag aus ISO- und Klartext-Datumsangaben', () => {
    assert.equal(clockMinutes('2026-12-17T10:45:00+01:00'), 645);
    assert.equal(clockMinutes('2026-12-17 08:05'), 485);
    assert.equal(dayOf('2026-12-17T10:45:00+01:00'), '2026-12-17');
    assert.equal(durationMinutes(event()), 150);
});

test('nur eintägige Termine mit Uhrzeit lassen sich ziehen', () => {
    assert.equal(isDraggableEvent(event()), true);
    assert.equal(isDraggableEvent(event({ allDay: true })), false);
    assert.equal(isDraggableEvent(event({ isShift: true })), false);
    assert.equal(isDraggableEvent(event({ end: '2026-12-18T02:00:00+01:00' })), false);
    assert.equal(isDraggableEvent(null), false);
});

test('rastet die neue Startzeit auf Viertelstunden ein', () => {
    assert.equal(droppedStartMinutes({ hour: 14, offsetY: 0, rowHeight: 100, duration: 60 }), 840);
    assert.equal(droppedStartMinutes({ hour: 14, offsetY: 27, rowHeight: 100, duration: 60 }), 855);
    assert.equal(droppedStartMinutes({ hour: 14, offsetY: 95, rowHeight: 100, duration: 60 }), 900);
});

test('der Termin endet nach dem Ablegen am selben Tag', () => {
    assert.equal(droppedStartMinutes({ hour: 23, offsetY: 80, rowHeight: 100, duration: 150 }), 1290);
    assert.equal(droppedStartMinutes({ hour: 0, offsetY: -40, rowHeight: 100, duration: 150 }), 0);
});

test('formatiert den Start für den Server und erkennt unveränderte Ablagen', () => {
    assert.equal(formatStart('2026-12-17', 485), '2026-12-17 08:05');
    assert.equal(isSamePlace(event(), { day: '2026-12-17', roomId: 3, minutes: 600 }), true);
    assert.equal(isSamePlace(event(), { day: '2026-12-17', roomId: 4, minutes: 600 }), false);
    assert.equal(isSamePlace(event(), { day: '2026-12-18', roomId: 3, minutes: 600 }), false);
    assert.equal(isSamePlace(event(), { day: '2026-12-17', roomId: 3, minutes: 615 }), false);
});

test('Tage verschieben und Abstand zwischen Tagen, auch über Monats- und Jahresgrenzen', () => {
    assert.equal(shiftDay('2026-12-31', 1), '2027-01-01');
    assert.equal(shiftDay('2027-03-01', -1), '2027-02-28');
    assert.equal(shiftDay('2026-12-17', 0), '2026-12-17');
    assert.equal(dayDistance('2026-12-30', '2027-01-02'), 3);
    assert.equal(dayDistance('2027-03-29', '2027-03-27'), -2);
    // Zeitumstellung (28.03.2027) verschiebt den Abstand nicht
    assert.equal(dayDistance('2027-03-27', '2027-03-29'), 2);
});

test('aufgezogener Zeitraum rastet ein, gilt in beide Richtungen und ist mindestens einen Schritt lang', () => {
    assert.deepEqual(drawnRange(604, 728), { start: 600, end: 735 });
    assert.deepEqual(drawnRange(728, 604), { start: 600, end: 735 });
    assert.deepEqual(drawnRange(600, 602), { start: 600, end: 615 });
    assert.deepEqual(drawnRange(1438, 1439), { start: 1425, end: 1440 });
    assert.deepEqual(drawnRange(0, 0), { start: 0, end: 15 });
});
