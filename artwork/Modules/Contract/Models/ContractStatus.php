<?php

namespace Artwork\Modules\Contract\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Auswählbarer Status für Verträge und Dokumentenanfragen (Stammdaten). Gespeichert wird am Vertrag
 * weiterhin der Name als Text (contract_state), damit ältere Freitexte erhalten bleiben.
 *
 * @property int $id
 * @property string $name
 * @property string|null $color
 */
class ContractStatus extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'color',
    ];
}
