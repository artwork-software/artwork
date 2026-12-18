<?php

namespace Artwork\Modules\ArtistResidency\Services;

use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Illuminate\Support\Collection;

/**
 * Welche Kontaktarten (Adressbücher) sich einem Aufenthalt zuweisen lassen. Künstler*in ist immer dabei;
 * weitere Kontaktarten schaltet die Einstellung „Künstler*innenaufenthalte“ frei. Kontakte anderer
 * Kontaktarten werden am Aufenthalt nur angezeigt: ihre Daten werden in ihrem Adressbuch gepflegt.
 */
readonly class ArtistResidencyContactTypeService
{
    /**
     * Unterkünfte sind das Ziel des Aufenthalts, Ticketkäufer*innen keine Gäste des Hauses.
     */
    private const NOT_SELECTABLE_SLUGS = [
        CrmSystemContactTypeEnum::ARTIST->value,
        CrmSystemContactTypeEnum::ACCOMMODATION->value,
        CrmSystemContactTypeEnum::TICKETING->value,
    ];

    public function __construct(private GeneralSettings $generalSettings)
    {
    }

    /**
     * Kontaktarten, die sich in den Einstellungen zusätzlich freischalten lassen.
     *
     * @return Collection<int, CrmContactType>
     */
    public function selectableTypes(): Collection
    {
        return CrmContactType::query()
            ->where(static function ($query): void {
                $query->whereNull('slug')->orWhereNotIn('slug', self::NOT_SELECTABLE_SLUGS);
            })
            ->orderBy('name')
            ->get();
    }

    /**
     * Ids der zusätzlich freigeschalteten Kontaktarten (nur vorhandene und freischaltbare).
     *
     * @return list<int>
     */
    public function additionalTypeIds(): array
    {
        $configured = array_map('intval', $this->generalSettings->artist_residency_contact_type_ids);
        if ($configured === []) {
            return [];
        }

        return $this->selectableTypes()
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->intersect($configured)
            ->values()
            ->all();
    }

    public function artistType(): ?CrmContactType
    {
        return CrmContactType::query()->where('slug', CrmSystemContactTypeEnum::ARTIST->value)->first();
    }

    /**
     * Ids aller Kontaktarten, aus denen ein Aufenthalt eine Person bekommen kann.
     *
     * @return list<int>
     */
    public function allowedTypeIds(): array
    {
        $artistType = $this->artistType();

        return array_values(array_unique(array_merge(
            $artistType ? [(int) $artistType->id] : [],
            $this->additionalTypeIds()
        )));
    }

    /**
     * Kontakt einer anderen Kontaktart als Künstler*in: am Aufenthalt nur verknüpft und angezeigt.
     */
    public function isDisplayOnly(?CrmContact $contact): bool
    {
        return $contact !== null
            && $contact->contactType?->slug !== CrmSystemContactTypeEnum::ARTIST->value;
    }
}
