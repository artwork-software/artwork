<?php

namespace Artwork\Modules\Shift\Models;

use Artwork\Core\Casts\TimeWithoutSeconds;
use Artwork\Modules\Freelancer\Models\Freelancer;
use Artwork\Modules\ServiceProvider\Models\ServiceProvider;
use Artwork\Modules\Shift\Contracts\Employable;
use Artwork\Modules\Shift\Models\ShiftQualification;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * @property int|null $shift_qualification_id
 * @property bool $is_overbooked
 */
class ShiftWorker extends MorphPivot
{
    use SoftDeletes;

    public const CONFIRMATION_ACCEPTED = 'accepted';

    public const CONFIRMATION_DECLINED = 'declined';

    protected $table = 'shift_workers';

    protected $guarded = [];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'start_time' => TimeWithoutSeconds::class,
        'end_time' => TimeWithoutSeconds::class,
        'is_overbooked' => 'boolean',
        'confirmation_at' => 'datetime',
        'confirmation_reset_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Zentral statt an jeder Zuweisungsstelle: erfasst auch attach()-Pfade
        // über die Pivot-Klasse; Seeder/Konsole ohne Auth bleiben null.
        static::creating(function (ShiftWorker $shiftWorker): void {
            $shiftWorker->assigned_by_user_id ??= Auth::id();
        });
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmationBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmation_by_user_id');
    }

    /**
     * @return BelongsTo<ShiftQualification, $this>
     */
    public function shiftQualification(): BelongsTo
    {
        return $this->belongsTo(ShiftQualification::class);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public function workWindow(): ?array
    {
        return $this->shift?->workWindow($this);
    }

    public function getEmployableAttribute(): ?Employable
    {
        $employableType = $this->employable_type;
        $employableId = $this->employable_id;

        if (!$employableType || !$employableId) {
            return null;
        }

        return $employableType::find($employableId);
    }


    public function scopeAllByShiftIdAndShiftQualificationId(
        Builder $builder,
        int $shiftId,
        int $shiftQualificationId
    ): Builder {
        return $builder
            ->where('shift_id', $shiftId)
            ->where('shift_qualification_id', $shiftQualificationId);
    }

    public function scopeByEmployableIdAndShiftId(
        Builder $builder,
        string $employableType,
        int $employableId,
        int $shiftId
    ): Builder {
        return $builder
            ->where('employable_type', $employableType)
            ->where('employable_id', $employableId)
            ->where('shift_id', $shiftId);
    }

    public function scopeByEmployableType(
        Builder $builder,
        string $employableType
    ): Builder {
        return $builder->where('employable_type', $employableType);
    }
}
