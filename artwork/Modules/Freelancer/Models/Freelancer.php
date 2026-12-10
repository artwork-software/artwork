<?php

namespace Artwork\Modules\Freelancer\Models;

use Artwork\Core\Database\Models\Model;
use Artwork\Modules\Availability\Models\Available;
use Artwork\Modules\Availability\Models\HasAvailability;
use Artwork\Modules\Craft\Models\Craft;
use Artwork\Modules\DayService\Models\DayServiceable;
use Artwork\Modules\DayService\Models\Traits\CanHasDayServices;
use Artwork\Modules\IndividualTimes\Models\Traits\HasIndividualTimes;
use Artwork\Modules\Shift\Contracts\Employable;
use Artwork\Modules\Shift\Models\Traits\HasShiftPlanComments;
use Artwork\Modules\Shift\Models\Traits\HasShifts;
use Artwork\Modules\Crm\Contracts\CrmEntity;
use Artwork\Modules\Crm\Traits\HasCrmContact;
use Artwork\Modules\Crm\Traits\DeletesMirroredCrmContact;
use Artwork\Modules\Crm\Traits\HasCrmFields;
use Artwork\Modules\User\Models\Traits\HasProfilePhotoCustom;
use Artwork\Modules\Vacation\Models\GoesOnVacation;
use Artwork\Modules\Vacation\Models\Vacationer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

/**
 * @property int $id
 * @property string $position
 * @property string $business
 * @property string $profile_image
 * @property string $first_name
 * @property string $last_name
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
 * @property-read string $name
 * @property-read string $display_name
 * @property-read string $type
 * @property-read string $profile_photo_url
 * @property-read array<int> $assigned_craft_ids
 * @property-read Collection<int, Shift> $shifts
 * @property-read Collection<int, \Artwork\Modules\Shift\Models\ShiftQualification> $shiftQualifications
 * @property-read Collection<int, Craft> $assignedCrafts
 * @property-read Collection<int, Craft> $managingCrafts
 * @property-read Collection<int, \Artwork\Modules\Shift\Models\GlobalQualification> $globalQualifications
 *
 */
class Freelancer extends Model implements Vacationer, Available, DayServiceable, Employable, CrmEntity
{
    use HasFactory;
    use GoesOnVacation;
    use HasAvailability;
    use CanHasDayServices;
    use HasIndividualTimes;
    use HasShiftPlanComments;
    use HasShifts;
    use Searchable;
    use HasProfilePhotoCustom;
    use HasCrmContact;
    use HasCrmFields;
    use DeletesMirroredCrmContact;

    /**
     * @var string[]
     */
    //phpcs:ignore SlevomatCodingStandard.TypeHints.PropertyTypeHint.MissingNativeTypeHint
    protected $fillable = [
        'position',
        'business',
        'profile_image',
        'first_name',
        'last_name',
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
        'can_work_shifts'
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
        'display_name',
        'type',
        'profile_photo_url',
        'assigned_craft_ids',
    ];

    protected $casts = [
        'can_work_shifts' => 'boolean'
    ];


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
        $first = trim((string) ($this->first_name ?? ''));
        $last  = trim((string) ($this->last_name ?? ''));

        $a = $first !== '' ? Str::upper(Str::substr($first, 0, 1)) : '';
        $b = $last  !== '' ? Str::upper(Str::substr($last, 0, 1)) : '';

        $letters = $a . $b;

        if ($letters === '') {
            $fallback = trim((string) ($this->work_name ?? $this->email ?? 'F'));

            if (str_contains($fallback, '@')) {
                $fallback = Str::before($fallback, '@');
            }

            $letters = Str::upper(Str::substr($fallback, 0, 2));
        }

        return $letters;
    }

    public function getNameAttribute(): string
    {
        return $this->first_name . ' ' . $this->last_name;
    }

    public function getTypeAttribute(): string
    {
        return 'freelancer';
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->last_name . ', ' . $this->first_name;
    }

    public function getCrmFields(): array
    {
        return array_merge(
            $this->getSharedCrmFields(),
            [
                'Position' => 'position',
                'Business' => 'business',
            ],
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
        return trim($this->first_name . ' ' . $this->last_name);
    }

    public function getCrmContactTypeSlug(): string
    {
        return 'freelancer';
    }
}
