/**
 * Erscheinungsbild eines Drucklayouts. Spiegelt Artwork\Modules\Project\Support\PrintLayoutAppearance;
 * Standardwerte und erlaubte Werte in beiden Dateien synchron halten.
 */

export const DEFAULT_ACCENT_COLOR = '#27406b';

/** Der erste Wert ist jeweils der Standard. */
export const APPEARANCE_CHOICES = {
    font: ['sans', 'serif', 'lexend'],
    font_size: ['normal', 'small', 'large'],
    density: ['normal', 'compact', 'airy'],
    label_style: ['caps', 'bold', 'side'],
    block_style: ['divider', 'plain', 'card', 'accent'],
    header_style: ['line', 'plain', 'band'],
    title_block: ['compact', 'none', 'large'],
    table_style: ['striped', 'lines', 'grid'],
    page_margin: ['normal', 'narrow', 'wide'],
};

export const APPEARANCE_TOGGLES = {
    show_logo: true,
    show_key_visual: true,
    repeat_header_footer: true,
    show_page_numbers: true,
    show_print_date: true,
};

export const ACCENT_SWATCHES = ['#27406b', '#1f6f5c', '#8a2d3b', '#6b4ea0', '#b4651c', '#3f3f46'];

/**
 * Vorlagen setzen mehrere Werte auf einmal; die Farbe bleibt, wie sie ist.
 */
export const APPEARANCE_PRESETS = {
    clear: {
        label: 'Tidy',
        description: 'Small caps labels, thin dividers, compact title block.',
        values: {
            font: 'sans', font_size: 'normal', density: 'normal', label_style: 'caps', block_style: 'divider',
            header_style: 'line', title_block: 'compact', table_style: 'striped', page_margin: 'normal',
        },
    },
    cards: {
        label: 'Cards',
        description: 'Each component in its own box, coloured header band, large title block.',
        values: {
            font: 'sans', font_size: 'normal', density: 'normal', label_style: 'caps', block_style: 'card',
            header_style: 'band', title_block: 'large', table_style: 'striped', page_margin: 'normal',
        },
    },
    elegant: {
        label: 'Elegant',
        description: 'Serif font, labels beside the values, generous margins.',
        values: {
            font: 'serif', font_size: 'normal', density: 'airy', label_style: 'side', block_style: 'divider',
            header_style: 'line', title_block: 'large', table_style: 'lines', page_margin: 'wide',
        },
    },
    compact: {
        label: 'Compact',
        description: 'Small font, little spacing, no title block. As much as possible on one page.',
        values: {
            font: 'sans', font_size: 'small', density: 'compact', label_style: 'bold', block_style: 'plain',
            header_style: 'plain', title_block: 'none', table_style: 'lines', page_margin: 'narrow',
        },
    },
};

const HEX_COLOR = /^#[0-9a-f]{6}$/i;

export function defaultAppearance() {
    const defaults = {accent_color: DEFAULT_ACCENT_COLOR};
    for (const [key, values] of Object.entries(APPEARANCE_CHOICES)) {
        defaults[key] = values[0];
    }
    return {...defaults, ...APPEARANCE_TOGGLES};
}

/**
 * Ergänzt fehlende Werte mit dem Standard und verwirft unbekannte (wie der Server).
 */
export function resolveAppearance(raw) {
    const appearance = raw && typeof raw === 'object' ? raw : {};
    const resolved = defaultAppearance();

    if (typeof appearance.accent_color === 'string' && HEX_COLOR.test(appearance.accent_color)) {
        resolved.accent_color = appearance.accent_color.toLowerCase();
    }
    for (const [key, values] of Object.entries(APPEARANCE_CHOICES)) {
        if (values.includes(appearance[key])) {
            resolved[key] = appearance[key];
        }
    }
    for (const key of Object.keys(APPEARANCE_TOGGLES)) {
        if (key in appearance) {
            resolved[key] = appearance[key] === true || appearance[key] === 1 || appearance[key] === '1';
        }
    }
    return resolved;
}

/**
 * Welche Vorlage passt genau zu den Werten (ohne Farbe und Schalter)? null = eigene Einstellung.
 */
export function matchingPreset(appearance) {
    const resolved = resolveAppearance(appearance);
    const match = Object.entries(APPEARANCE_PRESETS)
        .find(([, preset]) => Object.entries(preset.values).every(([key, value]) => resolved[key] === value));
    return match ? match[0] : null;
}

const FONT_STACKS = {
    sans: "Inter, 'Helvetica Neue', Arial, sans-serif",
    serif: "Georgia, 'Times New Roman', serif",
    lexend: "Lexend, Inter, Arial, sans-serif",
};
const FONT_SIZES_PT = {small: 8.5, normal: 9.5, large: 11};
const GAPS_MM = {compact: 2.5, normal: 4.5, airy: 7};
export const PAGE_MARGINS_MM = {narrow: 8, normal: 14, wide: 20};

/**
 * Mischt die Akzentfarbe mit Weiß (0 = Farbe, 1 = Weiß) für Flächen, die auch ohne
 * color-mix-Unterstützung im Druck gleich aussehen.
 */
export function tint(hex, amount) {
    const color = HEX_COLOR.test(hex) ? hex : DEFAULT_ACCENT_COLOR;
    const channels = [1, 3, 5].map((index) => parseInt(color.slice(index, index + 2), 16));
    const mixed = channels.map((channel) => Math.round(channel + (255 - channel) * amount));
    return '#' + mixed.map((channel) => channel.toString(16).padStart(2, '0')).join('');
}

/**
 * CSS-Variablen und data-Attribute für das Wurzelelement `.pl-doc`.
 */
export function appearanceRootAttributes(raw) {
    const appearance = resolveAppearance(raw);
    return {
        style: {
            '--pl-accent': appearance.accent_color,
            '--pl-accent-soft': tint(appearance.accent_color, 0.9),
            '--pl-accent-line': tint(appearance.accent_color, 0.7),
            '--pl-font': FONT_STACKS[appearance.font],
            '--pl-heading-font': appearance.font === 'serif' ? FONT_STACKS.serif : FONT_STACKS.lexend,
            '--pl-base': FONT_SIZES_PT[appearance.font_size] + 'pt',
            '--pl-gap': GAPS_MM[appearance.density] + 'mm',
        },
        'data-label-style': appearance.label_style,
        'data-block-style': appearance.block_style,
        'data-header-style': appearance.header_style,
        'data-table-style': appearance.table_style,
        'data-title-block': appearance.title_block,
    };
}

const cssString = (value) => '"' + String(value).replace(/\\/g, '\\\\').replace(/"/g, '\\"').replace(/[\r\n]+/g, ' ') + '"';

/**
 * Inhalt einer CSS-Eigenschaft `content` aus einer übersetzten Vorlage wie "Seite {0} von {1}".
 */
export function pageNumberContent(template) {
    const parts = String(template).split(/(\{0\}|\{1\})/).filter((part) => part !== '');
    return parts.map((part) => {
        if (part === '{0}') {
            return 'counter(page)';
        }
        if (part === '{1}') {
            return 'counter(pages)';
        }
        return cssString(part);
    }).join(' ');
}

/**
 * @page-Regeln: Seitenränder, Seitenzahl und Druckdatum in den Randfeldern der Seite.
 * Randfelder unterstützt Chrome ab Version 131; andere Browser lassen sie weg.
 */
export function pageCss(raw, {pageNumberTemplate = 'Page {0} of {1}', footerNote = ''} = {}) {
    const appearance = resolveAppearance(raw);
    const margin = PAGE_MARGINS_MM[appearance.page_margin];
    const needsMarginBox = appearance.show_page_numbers || (appearance.show_print_date && footerNote);
    const bottom = needsMarginBox ? Math.max(margin, 13) : margin;
    const box = `font-family: ${FONT_STACKS[appearance.font]}; font-size: 7.5pt; color: #6b7280;`;

    const marginBoxes = [];
    if (appearance.show_page_numbers) {
        marginBoxes.push(`@bottom-right { content: ${pageNumberContent(pageNumberTemplate)}; ${box} }`);
    }
    if (appearance.show_print_date && footerNote) {
        marginBoxes.push(`@bottom-left { content: ${cssString(footerNote)}; ${box} }`);
    }

    return `@page { size: A4 portrait; margin: ${margin}mm ${margin}mm ${bottom}mm ${margin}mm; ${marginBoxes.join(' ')} }`;
}
