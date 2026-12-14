<?php

namespace Artwork\Modules\Project\Models;

use Artwork\Modules\Project\Models\PrintLayoutComponents;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectPrintLayout extends Model
{
    use HasFactory;

    /** Höchste Einrückung vom linken Seitenrand (mm); mehr lässt auf A4 kaum Platz für Inhalt. */
    public const MAX_PAGE_MARGIN_LEFT_MM = 60;

    protected $fillable = [
        'name',
        'description',
        'is_default',
        'columns_header',
        'columns_footer',
        'columns_body',
        'page_margin_left_mm',
        'appearance',
        'order',
        'is_active',
        'user_id',
        'permission',
        'notes'
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'page_margin_left_mm' => 'integer',
        'appearance' => 'array',
        'notes' => 'array'
    ];


    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id', 'users');
    }

    /**
     * @return HasMany<PrintLayoutComponents, $this>
     */
    public function headerComponents(): HasMany
    {
        return $this->hasMany(
            PrintLayoutComponents::class,
            'project_print_layout_id',
            'id'
        )->where('type', 'header');
    }

    /**
     * @return HasMany<PrintLayoutComponents, $this>
     */
    public function footerComponents(): HasMany
    {
        return $this->hasMany(
            PrintLayoutComponents::class,
            'project_print_layout_id',
            'id'
        )->where('type', 'footer');
    }

    /**
     * @return HasMany<PrintLayoutComponents, $this>
     */
    public function bodyComponents(): HasMany
    {
        return $this->hasMany(
            PrintLayoutComponents::class,
            'project_print_layout_id',
            'id'
        )->where('type', 'body');
    }

    /**
     * @return HasMany<PrintLayoutComponents, $this>
     */
    public function components(): HasMany
    {
        return $this->hasMany(
            PrintLayoutComponents::class,
            'project_print_layout_id',
            'id'
        );
    }
}
