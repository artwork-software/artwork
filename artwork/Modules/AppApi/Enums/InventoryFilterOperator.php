<?php

namespace Artwork\Modules\AppApi\Enums;

/**
 * How a property filter of the inventory compares (InventoryArticleRepository::applyFilters), and which
 * property types the web's filter offers each operator for. Types without operators filter with `like`.
 */
enum InventoryFilterOperator: string
{
    case Like = 'like';
    case StartsWith = 'starts_with';
    case EndsWith = 'ends_with';
    case Exact = 'exact';
    case LessThan = 'less_than';
    case GreaterThan = 'greater_than';
    case Until = 'until';
    case From = 'from';
    case EqualTo = 'equals';
    case NotEqualTo = 'not_equals';
    case IsEmpty = 'is_null';
    case NotLike = 'not_like';
    case DateBefore = 'date_before';
    case DateAfter = 'date_after';

    /**
     * The web's operator choice for a property type, in its order.
     *
     * @return list<self>
     */
    public static function forType(InventoryEditorPropertyType $type): array
    {
        return match ($type) {
            InventoryEditorPropertyType::Date => [
                self::Exact,
                self::LessThan,
                self::GreaterThan,
                self::Until,
                self::From,
                self::EqualTo,
                self::NotEqualTo,
                self::IsEmpty,
                self::DateBefore,
                self::DateAfter,
            ],
            InventoryEditorPropertyType::Room, InventoryEditorPropertyType::Manufacturer => [
                self::Like,
                self::StartsWith,
                self::EndsWith,
                self::EqualTo,
            ],
            InventoryEditorPropertyType::Time, InventoryEditorPropertyType::DateTime => [
                self::DateBefore,
                self::DateAfter,
            ],
            default => [],
        };
    }
}
