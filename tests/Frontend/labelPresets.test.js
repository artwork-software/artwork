import test from 'node:test'
import assert from 'node:assert/strict'
import { LABEL_PRESETS, applyLabelPreset, matchingLabelPreset } from '../../resources/js/Pages/InventorySetting/Components/labelPresets.js'

const layout = {
    mode: 'sheet', label_width_mm: 63.5, label_height_mm: 33.9, columns: 3, rows: 8,
    page_margin_top_mm: 13, page_margin_left_mm: 7.2, gap_x_mm: 2.5, gap_y_mm: 0,
    show_name: false, show_inventory_number: true,
}

test('a preset replaces the measures and keeps what it does not know', () => {
    const roll = applyLabelPreset(layout, 'roll-57x32')

    assert.equal(roll.mode, 'single')
    assert.equal(roll.label_width_mm, 57)
    assert.equal(roll.label_height_mm, 32)
    assert.equal(roll.show_name, false)
    // Bogen-Angaben bleiben für einen späteren Wechsel zurück erhalten
    assert.equal(roll.columns, 3)
    assert.equal(applyLabelPreset(layout, 'gibt-es-nicht'), layout)
})

test('the matching preset is recognised, also for values saved as strings', () => {
    assert.equal(matchingLabelPreset(layout).id, 'sheet-3x8')
    assert.equal(matchingLabelPreset({ ...layout, label_width_mm: '63.5', columns: '3' }).id, 'sheet-3x8')
    assert.equal(matchingLabelPreset({ ...layout, label_width_mm: 60 }), null)
    assert.equal(matchingLabelPreset(applyLabelPreset(layout, 'roll-40x20')).id, 'roll-40x20')
})

test('every sheet preset fits on an A4 page', () => {
    for (const preset of LABEL_PRESETS.filter((entry) => entry.layout.mode === 'sheet')) {
        const { layout: l } = preset
        const width = l.page_margin_left_mm + l.columns * l.label_width_mm + (l.columns - 1) * l.gap_x_mm
        const height = l.page_margin_top_mm + l.rows * l.label_height_mm + (l.rows - 1) * l.gap_y_mm
        assert.ok(width <= 210.05, preset.id + ' width ' + width)
        assert.ok(height <= 297.05, preset.id + ' height ' + height)
    }
})
