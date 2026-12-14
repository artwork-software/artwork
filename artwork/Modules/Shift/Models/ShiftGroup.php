<?php

namespace Artwork\Modules\Shift\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftGroup extends Model
{
    /** @use HasFactory<\Database\Factories\Artwork\Modules\Shift\Models\ShiftGroupFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'color', 'icon'
    ];

    /**
     * Schichten dieser Gruppe (shifts.shift_group_id, beim Löschen der Gruppe auf null gesetzt).
     *
     * @return HasMany<Shift, $this>
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class, 'shift_group_id');
    }
}
