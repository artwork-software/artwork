<?php

namespace Artwork\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryArticleProperties extends Model
{
    use HasFactory;

    /** Typen, die sich in den Einstellungen anlegen lassen */
    public const array CREATABLE_TYPES = [
        'text',
        'number',
        'date',
        'year',
        'time',
        'datetime-local',
        'checkbox',
        'selection',
        'file',
    ];

    /** Typen der mitgelieferten Eigenschaften „Raum“ und „Hersteller“: weder anlegbar noch änderbar */
    public const array SYSTEM_TYPES = ['room', 'manufacturer'];

    protected $fillable = [
        'name',
        'type',
        'select_values',
        'value_prices',
        'is_filterable',
        'show_in_list',
        'show_in_shop',
        'shop_quick_filter',
        'tooltip_text',
        'is_required',
        'is_deletable',
        'across_articles',
        'individual_value',
        'order',
    ];

    /**
     * @var string<> The table associated with the model.
     */
    protected $casts = [
        'is_filterable' => 'boolean',
        'show_in_list' => 'boolean',
        'show_in_shop' => 'boolean',
        'shop_quick_filter' => 'boolean',
        'is_required' => 'boolean',
        'is_deletable' => 'boolean',
        'select_values' => 'array',
        'value_prices' => 'array',
        'across_articles' => 'boolean',
        'individual_value' => 'boolean',
        'order' => 'integer',
    ];


    public function scopeFilterable($query)
    {
        // Nach Dateien lässt sich nicht filtern, auch wenn der Schalter aus dem Altbestand noch gesetzt ist
        return $query->where('is_filterable', true)->where('type', '!=', 'file');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('order')->orderBy('id');
    }
}
