<?php

namespace Artwork\Modules\Process\Support;

/**
 * Baut Feld-Beschreibungen für Parameter von Bedingungen und Aktionen.
 *
 * Feldtypen: text, select, entity (Raum, Termintyp, Status; einzeln oder mehrfach), boolean, integer,
 * time (HH:MM), duration (Minuten; mit signed auch negativ). Mit showIf hängt ein Feld an einem anderen:
 * es gilt nur, wenn das andere Feld sichtbar ist und einen der genannten Werte hat. help steht als Text unter dem
 * Feld, hint als Tooltip am Label. group fasst aufeinanderfolgende Felder in der Oberfläche zu einer Karte zusammen.
 */
class ParameterSchema
{
    public const ENTITY_ROOM = 'room';
    public const ENTITY_EVENT_TYPE = 'event_type';
    public const ENTITY_EVENT_STATUS = 'event_status';

    /**
     * @return array<string, mixed>
     */
    public static function text(string $key, string $label, int $max = 255): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'text', 'max' => $max, 'default' => null];
    }

    /**
     * @param array<string, string> $options Wert → Beschriftung
     * @return array<string, mixed>
     */
    public static function select(string $key, string $label, array $options, string $default): array
    {
        $list = [];
        foreach ($options as $value => $optionLabel) {
            $list[] = ['value' => (string) $value, 'label' => $optionLabel];
        }

        return ['key' => $key, 'label' => $label, 'type' => 'select', 'options' => $list, 'default' => $default];
    }

    /**
     * @return array<string, mixed>
     */
    public static function entity(string $key, string $label, string $entity, bool $multiple = false): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'type' => 'entity',
            'entity' => $entity,
            'multiple' => $multiple,
            'required' => true,
            'default' => $multiple ? [] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function boolean(string $key, string $label, bool $default): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'boolean', 'default' => $default];
    }

    /**
     * @return array<string, mixed>
     */
    public static function integer(string $key, string $label, int $default, int $min, int $max): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'type' => 'integer',
            'default' => $default,
            'min' => $min,
            'max' => $max,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function time(string $key, string $label, string $default): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'time', 'default' => $default, 'required' => true];
    }

    /**
     * @return array<string, mixed>
     */
    public static function duration(string $key, string $label, int $default, bool $signed, int $max): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'type' => 'duration',
            'default' => $default,
            'signed' => $signed,
            'min' => $signed ? -$max : 1,
            'max' => $max,
        ];
    }

    /**
     * @param array<string, mixed> $field
     * @param array<int, string> $values
     * @return array<string, mixed>
     */
    public static function showIf(array $field, string $otherKey, array $values): array
    {
        $field['show_if'] = ['field' => $otherKey, 'in' => $values];

        return $field;
    }

    /**
     * @param array<string, mixed> $field
     * @return array<string, mixed>
     */
    public static function help(array $field, string $help): array
    {
        $field['help'] = $help;

        return $field;
    }

    /**
     * Erklärung als Tooltip am Label (help steht dagegen dauerhaft unter dem Feld).
     *
     * @param array<string, mixed> $field
     * @return array<string, mixed>
     */
    public static function hint(array $field, string $hint): array
    {
        $field['hint'] = $hint;

        return $field;
    }

    /**
     * Fasst Felder zu einer Karte mit Überschrift zusammen; die Felder bleiben in der flachen Liste.
     *
     * @param array<int, array<string, mixed>> $fields
     * @return array<int, array<string, mixed>>
     */
    public static function group(string $key, string $label, string $help, array $fields): array
    {
        return array_map(static function (array $field) use ($key, $label, $help): array {
            $field['group'] = ['key' => $key, 'label' => $label, 'help' => $help];

            return $field;
        }, $fields);
    }
}
