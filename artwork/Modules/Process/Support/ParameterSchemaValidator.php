<?php

namespace Artwork\Modules\Process\Support;

/**
 * Prüft Parameter gegen eine Feld-Beschreibung und liefert bereinigte Werte: unbekannte Schlüssel und
 * Felder, die wegen showIf nicht gelten, fallen weg; fehlende Werte bekommen ihren Standard.
 */
class ParameterSchemaValidator
{
    /**
     * @param array<int, array<string, mixed>> $schema
     * @param array<string, mixed> $input
     * @return array{values: array<string, mixed>, errors: array<string, string>}
     */
    public function validate(array $schema, array $input): array
    {
        $values = [];
        $errors = [];

        foreach ($schema as $field) {
            $key = (string) $field['key'];
            if (!$this->isVisible($field, $values)) {
                continue;
            }

            $raw = array_key_exists($key, $input) ? $input[$key] : ($field['default'] ?? null);
            $error = null;
            $values[$key] = $this->normalize($field, $raw, $error);
            if ($error !== null) {
                $errors[$key] = $error;
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $values bereits geprüfte, sichtbare Felder
     */
    private function isVisible(array $field, array $values): bool
    {
        if (empty($field['show_if'])) {
            return true;
        }

        $other = (string) $field['show_if']['field'];

        return array_key_exists($other, $values)
            && in_array((string) $values[$other], $field['show_if']['in'], true);
    }

    /**
     * @param array<string, mixed> $field
     */
    //phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh
    private function normalize(array $field, mixed $raw, ?string &$error): mixed
    {
        if ($field['type'] !== 'entity' && $raw !== null && !is_scalar($raw)) {
            $error = __('Please choose one of the options.');

            return $field['default'] ?? null;
        }

        switch ($field['type']) {
            case 'text':
                $text = trim((string) ($raw ?? ''));
                if (mb_strlen($text) > (int) $field['max']) {
                    $error = __('The text is too long.');
                }

                return $text === '' ? null : $text;
            case 'select':
                $allowed = array_column($field['options'], 'value');
                if (!in_array((string) $raw, $allowed, true)) {
                    $error = __('Please choose one of the options.');

                    return $field['default'];
                }

                return (string) $raw;
            case 'boolean':
                return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
            case 'integer':
            case 'duration':
                if (!is_numeric($raw) || (int) $raw != $raw) {
                    $error = __('Please enter a whole number.');

                    return (int) $field['default'];
                }
                if ((int) $raw < (int) $field['min'] || (int) $raw > (int) $field['max']) {
                    $error = __('The value is outside the allowed range.');
                }

                return (int) $raw;
            case 'time':
                if (!is_string($raw) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $raw)) {
                    $error = __('Please enter a time.');

                    return $field['default'];
                }

                return $raw;
            case 'entity':
                return $this->normalizeEntity($field, $raw, $error);
        }

        $error = __('Unknown field type.');

        return null;
    }

    /**
     * @param array<string, mixed> $field
     * @return int|array<int, int>|null
     */
    private function normalizeEntity(array $field, mixed $raw, ?string &$error): int|array|null
    {
        if (!empty($field['multiple'])) {
            $ids = array_values(array_unique(array_map(
                'intval',
                array_filter(is_array($raw) ? $raw : [], 'is_numeric')
            )));
            if ($ids === []) {
                $error = __('Please select at least one entry.');
            }

            return $ids;
        }

        if (!is_numeric($raw)) {
            $error = __('Please select an entry.');

            return null;
        }

        return (int) $raw;
    }
}
