<?php

namespace Artwork\Modules\ServiceProvider\Models;

use Artwork\Core\Database\Models\Model;
use Artwork\Modules\Contacts\Models\Traits\HasContacts;
use Artwork\Modules\Craft\Models\Craft;
use Artwork\Modules\Crm\Contracts\CrmEntity;
use Artwork\Modules\Crm\Traits\HasCrmContact;
use Artwork\Modules\Crm\Traits\DeletesMirroredCrmContact;
use Artwork\Modules\Crm\Traits\HasCrmFields;
use Artwork\Modules\DayService\Models\DayServiceable;
use Artwork\Modules\DayService\Models\Traits\CanHasDayServices;
use Artwork\Modules\IndividualTimes\Models\Traits\HasIndividualTimes;
use Artwork\Modules\Shift\Contracts\Employable;
use Artwork\Modules\Shift\Models\Traits\HasShiftPlanComments;
use Artwork\Modules\Shift\Models\Traits\HasShifts;
use Artwork\Modules\User\Models\Traits\HasProfilePhotoCustom;
use Artwork\Modules\Vacation\Models\GoesOnVacation;
use Artwork\Modules\Vacation\Models\Vacationer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

/**
 * @property int $id
 * @property string $profile_image
 * @property string $provider_name
 * @property string $work_name
 * @property string $work_description
 * @property string $email
 * @property string $phone_number
 * @property string $street
 * @property string $zip_code
 * @property string $location
 * @property string $note
 * @property int $salary_per_hour
 * @property string $salary_description
 * @property string $created_at
 * @property string $updated_at
 * @property int $can_work_shifts
 */
class ServiceProvider extends Model implements Vacationer, DayServiceable, Employable, CrmEntity
{
    use HasFactory;
    use CanHasDayServices;
    use HasIndividualTimes;
    use HasShiftPlanComments;
    use HasShifts;
    use GoesOnVacation;
    use Searchable;
    use HasContacts;
    use HasProfilePhotoCustom;
    use HasCrmContact;
    use HasCrmFields;
    use DeletesMirroredCrmContact;

    protected $fillable = [
        'profile_image',
        'provider_name',
        'email',
        'phone_number',
        'street',
        'zip_code',
        'location',
        'note',
        'salary_per_hour',
        'salary_description',
        'work_name',
        'work_description',
        'can_work_shifts',
        'type_of_provider'
    ];

    /**
     * Gage und interne Notiz nie roh serialisieren (Personenlisten, Schicht-Tab, Broadcasts); die Profilseite
     * gibt sie explizit über die ShowResource aus.
     */
    protected $hidden = [
        'salary_per_hour',
        'salary_description',
        'note',
    ];

    protected $appends = [
        'name',
        'type',
        'profile_photo_url',
        'assigned_craft_ids',
    ];

    protected $casts = [
        'can_work_shifts' => 'boolean'
    ];


    public function getNameAttribute(): string
    {
        return $this->provider_name;
    }

    public function getTypeAttribute(): string
    {
        return 'service_provider';
    }

    public function getProfilePhotoUrlAttribute(): string
    {
        $profileImage = $this->isStaleAvatarFallbackUrl($this->profile_image) ? null : $this->profile_image;

        $isUrl = filter_var($profileImage, FILTER_VALIDATE_URL);
        if ($isUrl) {
            return $profileImage;
        }

        if ($profileImage) {
            // profile_image kann via Storage::url() bereits mit '/storage/' beginnen
            $path = ltrim($profileImage, '/');
            return str_starts_with($path, 'storage/') ? asset($path) : asset('storage/' . $path);
        }

        // Buchstaben-Avatar als URL (siehe HasProfilePhotoCustom::letterAvatarUrl)
        return $this->letterAvatarUrl($this->initials());
    }

    private function initials(): string
    {
        $name = trim((string) ($this->provider_name ?? ''));

        if ($name === '') {
            $fallback = trim((string) ($this->work_name ?? $this->email ?? 'SP'));

            if (str_contains($fallback, '@')) {
                $fallback = Str::before($fallback, '@');
            }

            return Str::upper(Str::substr($fallback, 0, 2));
        }

        // Für provider_name: nimm die ersten 2 Buchstaben
        return Str::upper(Str::substr($name, 0, 2));
    }

    public function getCrmFields(): array
    {
        return array_merge(
            $this->getSharedCrmFields(),
            $this->getWorkProfileCrmFields(),
            $this->getAddressCrmFields(),
            ['Notiz' => 'note'],
        );
    }

    /**
     * Die interne Notiz sehen auf dem Profil nur Personal-/Externenverwaltung; im CRM daher nur in einer
     * vertraulichen Gruppe.
     *
     * @return array<int, string>
     */
    protected function confidentialCrmFields(): array
    {
        return ['Notiz'];
    }

    public function getCrmDisplayName(): string
    {
        return $this->provider_name;
    }

    public function getCrmContactTypeSlug(): string
    {
        return 'service_provider';
    }
}
