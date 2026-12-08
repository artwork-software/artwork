import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    APPEARANCE_CHOICES,
    APPEARANCE_PRESETS,
    DEFAULT_ACCENT_COLOR,
    appearanceRootAttributes,
    defaultAppearance,
    matchingPreset,
    pageCss,
    pageNumberContent,
    resolveAppearance,
    tint,
} from '../../resources/js/Helper/printLayoutAppearance.js';

test('ohne gespeichertes Erscheinungsbild gelten die Standardwerte', () => {
    const resolved = resolveAppearance(null);
    assert.deepEqual(resolved, defaultAppearance());
    assert.equal(resolved.accent_color, DEFAULT_ACCENT_COLOR);
    assert.equal(resolved.label_style, 'caps');
    assert.equal(resolved.repeat_header_footer, true);
});

test('unbekannte Werte fallen auf den Standard zurück, gültige bleiben', () => {
    const resolved = resolveAppearance({
        accent_color: 'red', font: 'comic', label_style: 'side', show_logo: false, extra: 'x',
    });
    assert.equal(resolved.accent_color, DEFAULT_ACCENT_COLOR);
    assert.equal(resolved.font, 'sans');
    assert.equal(resolved.label_style, 'side');
    assert.equal(resolved.show_logo, false);
    assert.equal('extra' in resolved, false);
    assert.equal(resolveAppearance({accent_color: '#AABBCC'}).accent_color, '#aabbcc');
});

test('jede Vorlage nutzt nur erlaubte Werte und wird wiedererkannt', () => {
    for (const [key, preset] of Object.entries(APPEARANCE_PRESETS)) {
        for (const [field, value] of Object.entries(preset.values)) {
            assert.ok(APPEARANCE_CHOICES[field].includes(value), `${key}.${field}`);
        }
        assert.equal(matchingPreset({...preset.values, accent_color: '#123456', show_logo: false}), key);
    }
    assert.equal(matchingPreset(null), 'clear');
    assert.equal(matchingPreset({label_style: 'side'}), null);
});

test('Tönung mischt mit Weiß', () => {
    assert.equal(tint('#000000', 0.5), '#808080');
    assert.equal(tint('#27406b', 0), '#27406b');
    assert.equal(tint('#27406b', 1), '#ffffff');
    assert.equal(tint('kaputt', 1), '#ffffff');
});

test('Wurzelattribute tragen Variablen und Stilschalter', () => {
    const attributes = appearanceRootAttributes({font_size: 'large', block_style: 'card', accent_color: '#000000'});
    assert.equal(attributes.style['--pl-base'], '11pt');
    assert.equal(attributes.style['--pl-accent'], '#000000');
    assert.equal(attributes.style['--pl-accent-soft'], '#e6e6e6');
    assert.equal(attributes['data-block-style'], 'card');
    assert.equal(attributes['data-label-style'], 'caps');
});

test('Seitenzahl wird aus der übersetzten Vorlage gebaut', () => {
    assert.equal(pageNumberContent('Seite {0} von {1}'), '"Seite " counter(page) " von " counter(pages)');
    assert.equal(pageNumberContent('{0} / {1}'), 'counter(page) " / " counter(pages)');
});

test('@page-Regeln folgen Rand, Seitenzahl und Druckdatum', () => {
    const css = pageCss({page_margin: 'wide'}, {pageNumberTemplate: 'Seite {0} von {1}', footerNote: 'Faust "A" · 08.12.2026'});
    assert.match(css, /margin: 20mm 20mm 20mm 20mm/);
    assert.match(css, /@bottom-right \{ content: "Seite " counter\(page\)/);
    assert.match(css, /@bottom-left \{ content: "Faust \\"A\\" · 08.12.2026"/);

    const narrow = pageCss({page_margin: 'narrow'}, {footerNote: 'x'});
    assert.match(narrow, /margin: 8mm 8mm 13mm 8mm/);

    const bare = pageCss({page_margin: 'narrow', show_page_numbers: false, show_print_date: false});
    assert.match(bare, /margin: 8mm 8mm 8mm 8mm/);
    assert.doesNotMatch(bare, /@bottom/);
});
