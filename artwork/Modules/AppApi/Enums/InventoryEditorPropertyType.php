<?php

namespace Artwork\Modules\AppApi\Enums;

/**
 * The input an inventory property gets in the editor, from the types core's property settings offer
 * plus the system properties room and manufacturer. Values are stored as strings: number as digits,
 * date Y-m-d, year YYYY, time H:i, datetime Y-m-d\TH:i, checkbox "1"/"0", selection one of the
 * property's select_values, room/manufacturer an id, file a stored path (uploaded in the web).
 */
enum InventoryEditorPropertyType: string
{
    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case Year = 'year';
    case Time = 'time';
    case DateTime = 'datetime';
    case Checkbox = 'checkbox';
    case Selection = 'selection';
    case File = 'file';
    case Room = 'room';
    case Manufacturer = 'manufacturer';

    /** Anything else the settings ever stored renders as a plain input in the web, so as text here. */
    public static function fromStored(string $type): self
    {
        return $type === 'datetime-local' ? self::DateTime : (self::tryFrom($type) ?? self::Text);
    }
}
