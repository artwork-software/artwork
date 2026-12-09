import assert from 'node:assert/strict';
import test from 'node:test';
import {
    decimalSeparatorOf,
    editableNumber,
    formatAmount,
    formatQuantity,
    lineTotal,
    normalizePositions,
    parseDecimal,
    positionTotals,
    storedPositions,
    taxRateOf,
} from '../../resources/js/Helper/positionTable.js';
import { isPrintComponentEmpty } from '../../resources/js/Helper/printLayoutEmptiness.js';
import { componentHasNonDefaultValue } from '../../resources/js/Helper/ProjectComponentValueState.js';

test('parseDecimal reads German, Swiss and plain number input', () => {
    assert.equal(parseDecimal('1.234,50'), 1234.5);
    assert.equal(parseDecimal('1’234.50'), 1234.5);
    assert.equal(parseDecimal("4'800.00"), 4800);
    assert.equal(parseDecimal('1 234,5'), 1234.5);
    assert.equal(parseDecimal('12,5'), 12.5);
    assert.equal(parseDecimal('12.5'), 12.5);
    assert.equal(parseDecimal('1.200'), 1200);
    assert.equal(parseDecimal('1,200'), 1200);
    assert.equal(parseDecimal('1.200.000'), 1200000);
    assert.equal(parseDecimal('-50'), -50);
    assert.equal(parseDecimal(7.25), 7.25);
    assert.equal(parseDecimal(''), 0);
    assert.equal(parseDecimal('abc'), 0);
    assert.equal(parseDecimal(null), 0);
    // drei Nachkommastellen: nur mit dem Dezimaltrennzeichen der Instanz eindeutig
    assert.equal(parseDecimal('1,125', ','), 1.125);
    assert.equal(parseDecimal('1.125', ','), 1125);
    assert.equal(parseDecimal('1.125', '.'), 1.125);
    assert.equal(decimalSeparatorOf('de-DE'), ',');
    assert.equal(decimalSeparatorOf('en-US'), '.');
    assert.equal(editableNumber(1234.5, 'de-DE', 2), '1234,5');
    assert.equal(parseDecimal(editableNumber(1.125, 'de-DE', 3), ','), 1.125);
});

test('normalizePositions drops empty rows and defaults the quantity to one', () => {
    assert.deepEqual(normalizePositions([
        { description: ' Saalmiete ', quantity: '2', unit: ' Tage ', unit_price: "1'200,456" },
        { description: 'Endreinigung', quantity: '', unit: '', unit_price: '380' },
        { description: '', quantity: '3', unit: 'Stk', unit_price: '' },
        { description: 'Hinweis ohne Preis', unit_price: 0 },
    ]), [
        { description: 'Saalmiete', quantity: 2, unit: 'Tage', unit_price: 1200.46 },
        { description: 'Endreinigung', quantity: 1, unit: '', unit_price: 380 },
        { description: 'Hinweis ohne Preis', quantity: 1, unit: '', unit_price: 0 },
    ]);
    assert.deepEqual(normalizePositions(null), []);
    assert.deepEqual(storedPositions(undefined), []);
});

test('totals are calculated from quantity and unit price and rounded to cents', () => {
    const positions = [
        { description: 'Raummiete', quantity: 2, unit_price: 2400 },
        { description: 'Technik', quantity: 1, unit_price: 2350 },
        { description: 'Personal', quantity: 16, unit_price: 120 },
        { description: 'Zusatz', quantity: 1, unit_price: 780 },
    ];
    assert.equal(lineTotal(positions[2]), 1920);
    assert.deepEqual(positionTotals(positions, 8.1), { net: 9850, tax: 797.85, gross: 10647.85, taxRate: 8.1 });
    assert.deepEqual(positionTotals(positions, 0), { net: 9850, tax: 0, gross: 9850, taxRate: 0 });
    assert.deepEqual(positionTotals([], 19), { net: 0, tax: 0, gross: 0, taxRate: 19 });
    // Binärfehler: 1.005 * 100 = 100.49999…
    assert.equal(lineTotal({ quantity: 1, unit_price: 1.005 }), 1.01);
    assert.equal(lineTotal({ quantity: 3, unit_price: 0.1 }), 0.3);
});

test('tax rate of the component falls back to no tax', () => {
    assert.equal(taxRateOf({ tax_rate: '8,1' }), 8.1);
    assert.equal(taxRateOf({ tax_rate: 19 }), 19);
    assert.equal(taxRateOf({ tax_rate: -5 }), 0);
    assert.equal(taxRateOf({}), 0);
    assert.equal(taxRateOf(null), 0);
});

test('amounts carry the currency code and two decimals', () => {
    assert.equal(formatAmount(1234.5, { locale: 'de-DE', currency: 'EUR' }), 'EUR 1.234,50');
    assert.equal(formatAmount(0, { locale: 'en-US' }), '0.00');
    assert.equal(formatQuantity(2, 'de-DE'), '2');
    assert.equal(formatQuantity(1.5, 'de-DE'), '1,5');
});

test('print layout and value state treat a table without positions as empty', () => {
    const table = { id: 5, type: 'PositionTable' };
    assert.equal(isPrintComponentEmpty(table, {}), true);
    assert.equal(isPrintComponentEmpty(table, { PositionTable: { 5: { data: { positions: [] } } } }), true);
    // ohne Projektwert liefert der Controller die Komponentendaten (kein data-Schlüssel)
    assert.equal(isPrintComponentEmpty(table, { PositionTable: { 5: { label: 'Kosten', tax_rate: 8.1 } } }), true);
    assert.equal(isPrintComponentEmpty(table, {
        PositionTable: { 5: { data: { positions: [{ description: 'Miete', unit_price: 100 }] } } },
    }), false);

    assert.equal(componentHasNonDefaultValue({ type: 'PositionTable', data: {}, project_value: { data: { positions: [] } } }), false);
    assert.equal(componentHasNonDefaultValue({
        type: 'PositionTable',
        data: {},
        project_value: { data: { positions: [{ description: 'Miete', unit_price: 100 }] } },
    }), true);
});
