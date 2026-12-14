<?php

namespace Artwork\Modules\Project\Models;

use Artwork\Core\Database\Models\Model;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vorlage des Budget-Exports nach Stichtag.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_detailed aufgeschlüsselte statt aggregierte Projekte
 * @property array<int, string> $columns Spalten-Keys in Export-Reihenfolge
 * @property \Illuminate\Support\Carbon|null $start_date
 * @property \Illuminate\Support\Carbon|null $end_date
 * @property int|null $created_by
 */
class BudgetDeadlineExportTemplate extends Model
{
    use HasFactory;

    protected $table = 'budget_deadline_export_templates';

    protected $fillable = [
        'name',
        'is_detailed',
        'columns',
        'start_date',
        'end_date',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_detailed' => 'boolean',
            'columns' => 'array',
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
