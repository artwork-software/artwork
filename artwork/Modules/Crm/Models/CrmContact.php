<?php

namespace Artwork\Modules\Crm\Models;

use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Accommodation\Models\AccommodationRoomType;
use Artwork\Modules\ArtistResidency\Models\ArtistResidency;
use Artwork\Modules\Contacts\Models\Traits\HasContacts;
use Artwork\Modules\Crm\Contracts\CrmEntity;
use Artwork\Modules\Crm\Services\CrmPropertyFileService;
use Artwork\Modules\Project\Services\ProjectArtistService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class CrmContact extends Model
{
    use HasFactory;
    use SoftDeletes;
    use HasContacts;

    protected $fillable = [
        'crm_contact_type_id',
        'display_name',
        'profile_image',
        'is_active',
        'entity_type',
        'entity_id',
        'created_by_external_access_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Validierungsregel für Kontakt-IDs aus einem Request, die nur auf Kontakte eines bestimmten
     * Systemtyps zeigen dürfen (z. B. Künstler*in am Aufenthalt). Sonst ließe sich jeder Kontakt
     * verknüpfen, auch gespiegelte Nutzer*innen- oder Freelancer-Kontakte.
     */
    public static function existsOfTypeRule(CrmSystemContactTypeEnum $type): Exists
    {
        return Rule::exists('crm_contacts', 'id')->where(
            static fn ($query) => $query->whereIn(
                'crm_contact_type_id',
                CrmContactType::query()->select('id')->where('slug', $type->value)
            )
        );
    }

    protected $appends = [
        'profile_photo_url',
    ];

    /**
     * Dateipfade der Upload-Eigenschaften, vor dem endgültigen Löschen gemerkt – danach sind die
     * Eigenschaftswerte per DB-Cascade weg.
     *
     * @var list<string>
     */
    private array $propertyFilePathsToDelete = [];

    /**
     * Projekte, in denen der Kontakt als Künstler*in verknüpft war (vor dem endgültigen Löschen gesammelt).
     *
     * @var list<int>
     */
    private array $artistProjectIdsToRefresh = [];

    protected static function booted(): void
    {
        // Hersteller-Lookup-Cache der Inventar-Artikel (je Prozess, unter Octane/Swoole
        // request-übergreifend) nach Umbenennung/Löschung leeren
        static::saved(static fn () => InventoryArticle::flushPropertyLookupCaches());
        static::deleted(static fn () => InventoryArticle::flushPropertyLookupCaches());

        // Verknüpfte Projektkünstler*innen stehen mit Namen am Projekt (projects.linked_artists):
        // nach Umbenennen, Löschen (Papierkorb) und Wiederherstellen neu berechnen
        $refreshArtists = static function (CrmContact $contact): void {
            $contactId = (int) $contact->id;
            DB::afterCommit(static fn () => app(ProjectArtistService::class)->refreshForContact($contactId));
        };
        static::updated(static fn (CrmContact $contact) => $contact->wasChanged('display_name')
            ? $refreshArtists($contact)
            : null);
        static::deleted($refreshArtists);
        static::restored($refreshArtists);

        // Beim (Soft-)Löschen eines Kontakts offene externe Zugänge widerrufen –
        // die DB-Cascade auf external_accesses feuert bei Soft-Delete NICHT, sonst
        // könnte sich ein extern eingeladener, "gelöschter" Kontakt weiter einloggen.
        static::deleting(function (CrmContact $contact): void {
            $contact->externalAccesses()
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        });

        // Endgültiges Löschen entfernt auch die Dateien der Upload-Eigenschaften (DSGVO). Beim
        // Soft-Delete bleiben sie liegen, sonst wäre der Kontakt nicht vollständig wiederherstellbar.
        // Gelöscht wird erst nach dem Commit, damit ein Rollback keine Werte ohne Datei hinterlässt.
        //
        // Die FK-Cascade entfernt die Künstler*innen-Verknüpfungen schon beim DELETE – refreshForContact()
        // fände danach keine Projekte mehr. Deshalb die Projekte vorher sammeln und danach neu berechnen,
        // sonst bliebe der Name gelöschter Personen in projects.linked_artists stehen (DSGVO).
        static::forceDeleting(static function (CrmContact $contact): void {
            $contact->propertyFilePathsToDelete = app(CrmPropertyFileService::class)
                ->collectPathsOfContact($contact);
            $contact->artistProjectIdsToRefresh = app(ProjectArtistService::class)
                ->projectIdsOfContact((int) $contact->id);
        });
        static::forceDeleted(static function (CrmContact $contact): void {
            $artistProjectIds = $contact->artistProjectIdsToRefresh;
            $contact->artistProjectIdsToRefresh = [];
            if ($artistProjectIds !== []) {
                DB::afterCommit(static fn () => app(ProjectArtistService::class)->refresh($artistProjectIds));
            }

            $profileImage = $contact->getRawOriginal('profile_image');
            if ($profileImage !== null) {
                DB::afterCommit(
                    static fn () => app(CrmPropertyFileService::class)->deleteProfileImage($profileImage, $contact->id)
                );
            }

            $paths = $contact->propertyFilePathsToDelete;
            $contact->propertyFilePathsToDelete = [];

            if ($paths === []) {
                return;
            }

            DB::afterCommit(static fn () => app(CrmPropertyFileService::class)->deleteMany($paths));
        });
    }

    public function entity(): MorphTo
    {
        return $this->morphTo('entity');
    }

    public function getSourceEntity(): ?CrmEntity
    {
        $entity = $this->entity;

        return $entity instanceof CrmEntity ? $entity : null;
    }

    /**
     * @return BelongsTo<CrmContactType, $this>
     */
    public function contactType(): BelongsTo
    {
        return $this->belongsTo(CrmContactType::class, 'crm_contact_type_id');
    }

    /**
     * Weitere Kontakttypen neben dem Haupttyp (contactType).
     *
     * @return BelongsToMany<CrmContactType, $this>
     */
    public function additionalTypes(): BelongsToMany
    {
        return $this->belongsToMany(
            CrmContactType::class,
            'crm_contact_additional_types',
            'crm_contact_id',
            'crm_contact_type_id'
        )->withTimestamps()->orderBy('crm_contact_types.sort_order')->orderBy('crm_contact_types.name');
    }

    /**
     * Haupttyp und weitere Typen des Kontakts, Haupttyp zuerst.
     *
     * @return Collection<int, CrmContactType>
     */
    public function allTypes(): Collection
    {
        return collect([$this->contactType])
            ->concat($this->additionalTypes)
            ->filter()
            ->unique('id')
            ->values();
    }

    /**
     * Kontakte, die einen der Typen als Haupttyp oder als weiteren Typ tragen.
     *
     * @param Builder<CrmContact> $query
     * @param int|array<int, int> $typeIds
     */
    public function scopeOfType(Builder $query, int|array $typeIds): void
    {
        $typeIds = (array) $typeIds;

        $query->where(function (Builder $query) use ($typeIds): void {
            $query->whereIn('crm_contacts.crm_contact_type_id', $typeIds)
                ->orWhereHas(
                    'additionalTypes',
                    fn (Builder $types) => $types->whereIn('crm_contact_types.id', $typeIds)
                );
        });
    }

    /**
     * Organisationen: Kontakte, deren Haupttyp oder ein weiterer Typ als Organisation markiert ist.
     *
     * @param Builder<CrmContact> $query
     */
    public function scopeOrganizations(Builder $query): void
    {
        $query->ofType(CrmContactType::query()->where('is_organization', true)->pluck('id')->all());
    }

    public function isOrganization(): bool
    {
        return $this->allTypes()->contains(fn (CrmContactType $type) => (bool) $type->is_organization);
    }

    /**
     * Verknüpfungen, in denen dieser Kontakt einer Organisation angehört.
     *
     * @return HasMany<CrmContactLink, $this>
     */
    public function organizationLinks(): HasMany
    {
        return $this->hasMany(CrmContactLink::class, 'crm_contact_id');
    }

    /**
     * Verknüpfungen, in denen dieser Kontakt die Organisation ist.
     *
     * @return HasMany<CrmContactLink, $this>
     */
    public function memberLinks(): HasMany
    {
        return $this->hasMany(CrmContactLink::class, 'organization_crm_contact_id');
    }

    /**
     * @return HasMany<CrmPropertyValue, $this>
     */
    public function propertyValues(): HasMany
    {
        return $this->hasMany(CrmPropertyValue::class, 'crm_contact_id');
    }

    /**
     * @return HasOne<\Artwork\Modules\ExternalAccess\Models\ExternalAccess, $this>
     */
    public function externalAccess(): HasOne
    {
        return $this->hasOne(\Artwork\Modules\ExternalAccess\Models\ExternalAccess::class, 'crm_contact_id');
    }

    /**
     * Externer Zugang, der diesen Kontakt über eine CRM-Kontaktliste im Projekt angelegt hat.
     * @return BelongsTo<\Artwork\Modules\ExternalAccess\Models\ExternalAccess, $this>
     */
    public function createdByExternalAccess(): BelongsTo
    {
        return $this->belongsTo(
            \Artwork\Modules\ExternalAccess\Models\ExternalAccess::class,
            'created_by_external_access_id',
            'id',
            'createdByExternalAccess'
        );
    }

    /**
     * @return HasMany<\Artwork\Modules\ExternalAccess\Models\ExternalAccess, $this>
     */
    public function externalAccesses(): HasMany
    {
        return $this->hasMany(\Artwork\Modules\ExternalAccess\Models\ExternalAccess::class, 'crm_contact_id');
    }

    /**
     * @return BelongsToMany<AccommodationRoomType, $this>
     */
    public function roomTypes(): BelongsToMany
    {
        return $this->belongsToMany(
            AccommodationRoomType::class,
            'accommodation_accommodation_room_type',
            'crm_contact_id',
            'accommodation_room_type_id'
        )->withPivot('cost_per_night');
    }

    /**
     * @return HasMany<ArtistResidency, $this>
     */
    public function artistResidencies(): HasMany
    {
        return $this->hasMany(ArtistResidency::class, 'artist_crm_contact_id');
    }

    /**
     * @return BelongsToMany<\Artwork\Modules\Project\Models\Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(
            \Artwork\Modules\Project\Models\Project::class,
            'crm_contact_project'
        )->withTimestamps();
    }

    /**
     * @return BelongsToMany<\Artwork\Modules\Project\Models\Project, $this>
     */
    public function teamProjects(): BelongsToMany
    {
        return $this->belongsToMany(
            \Artwork\Modules\Project\Models\Project::class,
            'crm_contact_project_team'
        )->using(\Artwork\Modules\Project\Models\ProjectCrmContactTeamPivot::class)
            ->withPivot('roles')
            ->withTimestamps();
    }

    /**
     * @return HasMany<ArtistResidency, $this>
     */
    public function accommodationResidencies(): HasMany
    {
        return $this->hasMany(ArtistResidency::class, 'accommodation_crm_contact_id');
    }

    public function getPropertyValue(string $propertyName): ?string
    {
        return $this->propertyValues()
            ->whereHas('property', fn ($q) => $q->where('name', $propertyName))
            ->first()
            ?->value;
    }

    public function isMirrored(): bool
    {
        return CrmSystemContactTypeEnum::isMirrored($this->contactType?->slug);
    }

    /** The uploaded profile image on the public disk, if the contact has one. */
    public function uploadedProfileImagePath(): ?string
    {
        // Aus Freelancern/Dienstleistern gespiegelte Altbestände können ui-avatars-/
        // generate-avatar-image-URLs enthalten (CSP-Block bzw. 404) → wie "kein Bild" behandeln
        $profileImage = $this->profile_image;
        if (
            !$profileImage
            || str_contains($profileImage, 'ui-avatars.com')
            || str_contains($profileImage, 'generate-avatar-image')
        ) {
            return null;
        }

        return $profileImage;
    }

    public function getProfilePhotoUrlAttribute(): string
    {
        $profileImage = $this->uploadedProfileImagePath();
        if ($profileImage !== null) {
            return asset('storage/' . $profileImage);
        }

        $letter = mb_substr($this->display_name ?? 'C', 0, 1);

        return route('generate-avatar-image', ['letters' => $letter]);
    }
}
