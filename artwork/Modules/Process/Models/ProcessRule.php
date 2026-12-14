<?php

namespace Artwork\Modules\Process\Models;

use Artwork\Core\Database\Models\Model;

/**
 * Regel des Prozessbaukastens.
 *
 * @property int $id
 * @property string $name
 * @property string $trigger
 * @property bool $is_active
 * @property int $position
 * @property array<int, array{type: string, params: array<string, mixed>}> $conditions
 * @property array<int, array{type: string, params: array<string, mixed>}> $actions
 * @property array<string, mixed>|null $options
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 */
class ProcessRule extends Model
{
    protected $fillable = [
        'name',
        'trigger',
        'is_active',
        'position',
        'conditions',
        'actions',
        'options',
    ];

    protected $attributes = [
        'is_active' => true,
        'position' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'position' => 'integer',
            'conditions' => 'array',
            'actions' => 'array',
            'options' => 'array',
        ];
    }
}
