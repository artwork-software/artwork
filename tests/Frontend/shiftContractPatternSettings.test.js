import assert from 'node:assert/strict';
import test from 'node:test';
import {
    WEEKDAYS,
    contractFacts,
    contractNumberErrors,
    dailyTargetMinutes,
    invalidWeekdays,
    isValidDailyTarget,
    toHourMinute,
    weeklyTotal,
    workingDays,
} from '../../resources/js/Pages/Settings/WorkTimePattern/workTimePatternList.js';
import {filterRules, ruleActiveState} from '../../resources/js/Pages/ShiftWarnings/ruleList.js';

test('Zeitwerte werden auf HH:MM gekürzt', () => {
    assert.equal(toHourMinute('08:00:00'), '08:00');
    assert.equal(toHourMinute('8:30'), '08:30');
    assert.equal(toHourMinute(null), '');
    assert.equal(toHourMinute('acht'), 'acht');
});

test('Tagessollzeit: leer ist erlaubt, mehr als 23:59 nicht', () => {
    assert.equal(isValidDailyTarget(''), true);
    assert.equal(isValidDailyTarget(null), true);
    assert.equal(isValidDailyTarget('23:59'), true);
    assert.equal(isValidDailyTarget('24:00'), false);
    assert.equal(isValidDailyTarget('08:60'), false);
    assert.equal(isValidDailyTarget('8 Stunden'), false);
});

test('Wochensumme zählt über 24 Stunden hinaus und ignoriert ungültige Tage', () => {
    const pattern = {
        monday: '08:00:00', tuesday: '08:00:00', wednesday: '08:00:00', thursday: '08:00:00',
        friday: '07:30:00', saturday: null, sunday: 'kaputt',
    };
    assert.equal(weeklyTotal(pattern), '39:30');
    assert.equal(weeklyTotal({}), '0:00');
    assert.equal(weeklyTotal(null), '0:00');
    assert.equal(dailyTargetMinutes('07:30'), 450);
    assert.equal(dailyTargetMinutes('25:00'), 0);
});

test('Arbeitstage: nur Tage mit Sollzeit über 0, in Wochenreihenfolge', () => {
    const days = workingDays({wednesday: '04:00:00', monday: '08:00', sunday: '00:00:00'});
    assert.deepEqual(days.map((day) => day.key), ['monday', 'wednesday']);
    assert.deepEqual(days.map((day) => day.value), ['08:00', '04:00']);
    assert.equal(WEEKDAYS.length, 7);
});

test('Ungültige Wochentage werden vor dem Absenden benannt', () => {
    assert.deepEqual(invalidWeekdays({monday: '08:00', tuesday: '26:00', friday: 'x'}), ['tuesday', 'friday']);
    assert.deepEqual(invalidWeekdays({}), []);
});

test('Vertragsvorlage: Pflichtfelder, ganze Zahlen und Wertebereiche', () => {
    const valid = {
        free_full_days_per_week: 2,
        free_half_days_per_week: 0,
        compensation_period: 30,
        free_sundays_per_season: 12,
        days_off_first_26_weeks: 1.5,
        annual_vacation_days: '',
        overtime_compensation_period: null,
    };
    assert.deepEqual(contractNumberErrors(valid), {});

    const errors = contractNumberErrors({
        ...valid,
        free_full_days_per_week: 8,
        free_half_days_per_week: '',
        compensation_period: 1.5,
        free_sundays_per_season: 'viele',
        overtime_compensation_period: 0,
    });
    assert.deepEqual(errors, {
        free_full_days_per_week: 'range',
        free_half_days_per_week: 'required',
        compensation_period: 'integer',
        free_sundays_per_season: 'integer',
        overtime_compensation_period: 'range',
    });
});

test('Kernwerte einer Vertragsvorlage fallen auf 0 zurück', () => {
    assert.deepEqual(contractFacts({free_full_days_per_week: 2}).map((fact) => fact.value), [2, 0, 0]);
    assert.deepEqual(contractFacts(null).map((fact) => fact.value), [0, 0, 0]);
});

test('Regelsuche findet über Name, Beschreibung und Typbezeichnung', () => {
    const rules = [
        {id: 1, name: 'Ruhezeit', description: 'Elf Stunden zwischen zwei Schichten', trigger_type: 'minRest'},
        {id: 2, name: 'Tageslimit', description: null, trigger_type: 'maxWorkingHoursOnDay'},
    ];
    const typeLabel = (type) => (type === 'maxWorkingHoursOnDay' ? 'Höchstarbeitszeit' : 'Pause');

    assert.equal(filterRules(rules, '  ', typeLabel), rules);
    assert.deepEqual(filterRules(rules, 'ruhe', typeLabel).map((rule) => rule.id), [1]);
    assert.deepEqual(filterRules(rules, 'ELF', typeLabel).map((rule) => rule.id), [1]);
    assert.deepEqual(filterRules(rules, 'höchst', typeLabel).map((rule) => rule.id), [2]);
    assert.deepEqual(filterRules(rules, 'gibt es nicht', typeLabel), []);
});

test('Schalter „aktiv“: während des Speicherns gilt der gewählte Wert, danach der gespeicherte', () => {
    const rule = {id: 7, is_active: true};
    assert.equal(ruleActiveState(rule), true);
    assert.equal(ruleActiveState(rule, {7: false}), false);
    assert.equal(ruleActiveState(rule, {8: false}), true);
    assert.equal(ruleActiveState({id: 9, is_active: false}), false);
    assert.equal(ruleActiveState({id: 9, is_active: 0}), false);
    assert.equal(ruleActiveState({id: 10}), true);
});
