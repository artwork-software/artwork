<?php

namespace Artwork\Modules\Crm\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Benannte Verknüpfung eines Kontakts mit einer Organisation, z. B. "Schulrektorin" an einer Schule.
 * Eine Person kann zu mehreren Organisationen gehören und an einer Organisation mehrere Verknüpfungen
 * mit unterschiedlicher Bezeichnung haben.
 *
 * @property int $id
 * @property int $crm_contact_id
 * @property int $organization_crm_contact_id
 * @property string|null $label
 */
class CrmContactLink extends Model
{
    protected $fillable = [
        'crm_contact_id',
        'organization_crm_contact_id',
        'label',
    ];

    /**
     * @return BelongsTo<CrmContact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(CrmContact::class, 'crm_contact_id');
    }

    /**
     * @return BelongsTo<CrmContact, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(CrmContact::class, 'organization_crm_contact_id');
    }
}
