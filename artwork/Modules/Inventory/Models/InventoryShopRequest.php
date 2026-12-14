<?php

namespace Artwork\Modules\Inventory\Models;

use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\Inventory\Enums\InventoryShopRequestStatusEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $organization
 * @property string|null $message
 * @property \Illuminate\Support\Carbon|null $start_date
 * @property \Illuminate\Support\Carbon|null $end_date
 * @property InventoryShopRequestStatusEnum $status
 * @property string|null $decline_reason
 * @property int|null $external_issue_id
 * @property int|null $handled_by_id
 * @property \Illuminate\Support\Carbon|null $handled_at
 */
class InventoryShopRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'public_token',
        'name',
        'email',
        'phone',
        'organization',
        'message',
        'start_date',
        'end_date',
        'status',
        'decline_reason',
        'decline_reason_shared',
        'external_issue_id',
        'handled_by_id',
        'handled_at',
    ];

    protected $attributes = [
        'status' => 'open',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decline_reason_shared' => 'boolean',
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'status' => InventoryShopRequestStatusEnum::class,
            'handled_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<InventoryShopRequestItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InventoryShopRequestItem::class);
    }

    /**
     * @return BelongsTo<ExternalIssue, $this>
     */
    public function externalIssue(): BelongsTo
    {
        return $this->belongsTo(ExternalIssue::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by_id');
    }

    /**
     * @param Builder<InventoryShopRequest> $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', InventoryShopRequestStatusEnum::Open);
    }

    /**
     * @param Builder<InventoryShopRequest> $query
     */
    public function scopeHandled(Builder $query): void
    {
        $query->where('status', '!=', InventoryShopRequestStatusEnum::Open);
    }

    public function isOpen(): bool
    {
        return $this->status === InventoryShopRequestStatusEnum::Open;
    }
}
