/**
 * Gängige Etikettenformate als Vorlage für das Etiketten-Layout. Maße in Millimetern; die Werte lassen
 * sich danach frei anpassen (Drucker ziehen das Papier unterschiedlich ein).
 */
export const LABEL_PRESETS = [
    {
        id: 'sheet-3x8',
        name: 'A4 sheet, 3 × 8 labels (63.5 × 33.9 mm)',
        layout: {
            mode: 'sheet', label_width_mm: 63.5, label_height_mm: 33.9, columns: 3, rows: 8,
            page_margin_top_mm: 13, page_margin_left_mm: 7.2, gap_x_mm: 2.5, gap_y_mm: 0,
        },
    },
    {
        id: 'sheet-3x7',
        name: 'A4 sheet, 3 × 7 labels (70 × 42.3 mm)',
        layout: {
            mode: 'sheet', label_width_mm: 70, label_height_mm: 42.3, columns: 3, rows: 7,
            page_margin_top_mm: 0, page_margin_left_mm: 0, gap_x_mm: 0, gap_y_mm: 0,
        },
    },
    {
        id: 'sheet-4x10',
        name: 'A4 sheet, 4 × 10 labels (48.5 × 25.4 mm)',
        layout: {
            mode: 'sheet', label_width_mm: 48.5, label_height_mm: 25.4, columns: 4, rows: 10,
            page_margin_top_mm: 21.5, page_margin_left_mm: 8, gap_x_mm: 0, gap_y_mm: 0,
        },
    },
    { id: 'roll-57x32', name: 'Roll label 57 × 32 mm', layout: { mode: 'single', label_width_mm: 57, label_height_mm: 32 } },
    { id: 'roll-50x25', name: 'Roll label 50 × 25 mm', layout: { mode: 'single', label_width_mm: 50, label_height_mm: 25 } },
    { id: 'roll-62x29', name: 'Roll label 62 × 29 mm', layout: { mode: 'single', label_width_mm: 62, label_height_mm: 29 } },
    { id: 'roll-40x20', name: 'Roll label 40 × 20 mm', layout: { mode: 'single', label_width_mm: 40, label_height_mm: 20 } },
]

/** Übernimmt eine Vorlage in das Layout; Angaben, die die Vorlage nicht kennt (Beschriftung), bleiben. */
export function applyLabelPreset(layout, presetId) {
    const preset = LABEL_PRESETS.find((entry) => entry.id === presetId)

    return preset ? { ...layout, ...preset.layout } : layout
}

/** Vorlage, die genau zum Layout passt, oder null (eigene Maße). */
export function matchingLabelPreset(layout) {
    return LABEL_PRESETS.find((preset) => Object.entries(preset.layout)
        .every(([key, value]) => (typeof value === 'number' ? Number(layout[key]) === value : layout[key] === value))) ?? null
}
