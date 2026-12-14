<?php

namespace Artwork\Modules\ExternalIssue\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Freie Position einer Ausleihe mit Betrag, etwa Reinigung, Verspätungsgebühr oder Schadenersatz.
 *
 * @property int $id
 * @property int $external_issue_id
 * @property string $name
 * @property string $amount
 */
class ExternalIssueCharge extends Model
{
    protected $fillable = [
        'external_issue_id',
        'name',
        'amount',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<ExternalIssue, $this>
     */
    public function externalIssue(): BelongsTo
    {
        return $this->belongsTo(ExternalIssue::class);
    }
}
