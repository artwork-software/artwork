<?php

namespace Artwork\Modules\Project\Support;

/**
 * Erscheinungsbild eines Drucklayouts: Standardwerte, erlaubte Werte und Normalisierung.
 * Gespiegelt in resources/js/Helper/printLayoutAppearance.js; beide Listen synchron halten.
 */
final class PrintLayoutAppearance
{
    public const DEFAULT_ACCENT_COLOR = '#27406b';

    /**
     * Auswahlfelder mit ihren erlaubten Werten; der erste Wert ist der Standard.
     *
     * @var array<string, list<string>>
     */
    public const CHOICES = [
        'font' => ['sans', 'serif', 'lexend'],
        'font_size' => ['normal', 'small', 'large'],
        'density' => ['normal', 'compact', 'airy'],
        'label_style' => ['caps', 'bold', 'side'],
        'block_style' => ['divider', 'plain', 'card', 'accent'],
        'header_style' => ['line', 'plain', 'band'],
        'title_block' => ['compact', 'none', 'large'],
        'table_style' => ['striped', 'lines', 'grid'],
        'page_margin' => ['normal', 'narrow', 'wide'],
    ];

    /**
     * Schalter mit ihrem Standardwert.
     *
     * @var array<string, bool>
     */
    public const TOGGLES = [
        'show_logo' => true,
        'show_key_visual' => true,
        'repeat_header_footer' => true,
        'show_page_numbers' => true,
        'show_print_date' => true,
    ];

    /**
     * @return array<string, string|bool>
     */
    public static function defaults(): array
    {
        $defaults = ['accent_color' => self::DEFAULT_ACCENT_COLOR];
        foreach (self::CHOICES as $key => $values) {
            $defaults[$key] = $values[0];
        }

        return $defaults + self::TOGGLES;
    }

    /**
     * Validierungsregeln für das Feld `appearance` einer Anfrage.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        $rules = [
            'appearance' => ['required', 'array'],
            'appearance.accent_color' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
        foreach (self::CHOICES as $key => $values) {
            $rules['appearance.' . $key] = ['sometimes', 'string', 'in:' . implode(',', $values)];
        }
        foreach (array_keys(self::TOGGLES) as $key) {
            $rules['appearance.' . $key] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /**
     * Füllt fehlende Werte mit dem Standard auf, ersetzt unbekannte Werte und verwirft fremde Schlüssel.
     *
     * @param array<string, mixed>|null $appearance
     * @return array<string, string|bool>
     */
    public static function normalize(?array $appearance): array
    {
        $appearance ??= [];
        $normalized = self::defaults();

        $accentColor = $appearance['accent_color'] ?? null;
        if (is_string($accentColor) && preg_match('/^#[0-9a-fA-F]{6}$/', $accentColor) === 1) {
            $normalized['accent_color'] = strtolower($accentColor);
        }
        foreach (self::CHOICES as $key => $values) {
            if (in_array($appearance[$key] ?? null, $values, true)) {
                $normalized[$key] = $appearance[$key];
            }
        }
        foreach (array_keys(self::TOGGLES) as $key) {
            if (array_key_exists($key, $appearance)) {
                $normalized[$key] = filter_var($appearance[$key], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $normalized;
    }
}
