<?php

namespace Artwork\Modules\Crm\Services;

use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Benannte Verknüpfungen zwischen Kontakten und Organisationen (CrmContactLink).
 */
class CrmContactLinkService
{
    /**
     * @throws ValidationException
     */
    public function link(CrmContact $contact, CrmContact $organization, ?string $label): CrmContactLink
    {
        $label = $this->normalizeLabel($label);

        if ($contact->is($organization)) {
            throw ValidationException::withMessages([
                'organization_id' => __('A contact cannot be linked to itself.'),
            ]);
        }

        if (!$organization->isOrganization()) {
            throw ValidationException::withMessages([
                'organization_id' => __('Contacts can only be linked to organizations.'),
            ]);
        }

        $this->assertNotLinkedYet($contact->id, $organization->id, $label);

        return CrmContactLink::create([
            'crm_contact_id' => $contact->id,
            'organization_crm_contact_id' => $organization->id,
            'label' => $label,
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function rename(CrmContactLink $link, ?string $label): CrmContactLink
    {
        $label = $this->normalizeLabel($label);
        $this->assertNotLinkedYet($link->crm_contact_id, $link->organization_crm_contact_id, $label, $link->id);

        $link->update(['label' => $label]);

        return $link;
    }

    public function unlink(CrmContactLink $link): void
    {
        $link->delete();
    }

    /**
     * Verknüpfungen eines Kontakts für die Detailseite: Organisationen, denen er angehört, und, falls er
     * selbst eine Organisation ist, die ihm zugeordneten Kontakte. Kontakte im Papierkorb fehlen.
     *
     * @return array{
     *     is_organization: bool,
     *     organizations: array<int, array<string, mixed>>,
     *     members: array<int, array<string, mixed>>,
     *     label_suggestions: array<int, string>
     * }
     */
    public function overviewFor(CrmContact $contact): array
    {
        $organizations = $contact->organizationLinks()
            ->whereHas('organization')
            ->with('organization.contactType')
            ->get()
            ->sortBy(fn (CrmContactLink $link) => mb_strtolower((string) $link->organization->display_name))
            ->map(fn (CrmContactLink $link) => $this->serialize($link, $link->organization))
            ->values()
            ->all();

        $members = $contact->memberLinks()
            ->whereHas('contact')
            ->with('contact.contactType')
            ->get()
            ->sortBy(fn (CrmContactLink $link) => mb_strtolower((string) $link->contact->display_name))
            ->map(fn (CrmContactLink $link) => $this->serialize($link, $link->contact))
            ->values()
            ->all();

        return [
            'is_organization' => $contact->isOrganization(),
            'organizations' => $organizations,
            'members' => $members,
            'label_suggestions' => $this->labelSuggestions(),
        ];
    }

    /**
     * Bereits vergebene Bezeichnungen als Vorschläge, häufigste zuerst.
     *
     * @return array<int, string>
     */
    public function labelSuggestions(int $limit = 50): array
    {
        return CrmContactLink::query()
            ->whereNotNull('label')
            ->select('label', DB::raw('COUNT(*) as uses'))
            ->groupBy('label')
            ->orderByDesc('uses')
            ->orderBy('label')
            ->limit($limit)
            ->pluck('label')
            ->all();
    }

    /**
     * Beim Zusammenführen: Verknüpfungen des Duplikats (als Mitglied und als Organisation) auf den
     * Hauptkontakt umhängen. Doppelte und auf sich selbst zeigende Verknüpfungen fallen weg.
     */
    public function reassign(CrmContact $primary, CrmContact $duplicate): void
    {
        foreach (['crm_contact_id', 'organization_crm_contact_id'] as $column) {
            foreach (CrmContactLink::query()->where($column, $duplicate->id)->get() as $link) {
                $contactId = $column === 'crm_contact_id' ? $primary->id : $link->crm_contact_id;
                $organizationId = $column === 'organization_crm_contact_id'
                    ? $primary->id
                    : $link->organization_crm_contact_id;

                if ($contactId === $organizationId || $this->exists($contactId, $organizationId, $link->label)) {
                    $link->delete();
                    continue;
                }

                $link->update([
                    'crm_contact_id' => $contactId,
                    'organization_crm_contact_id' => $organizationId,
                ]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(CrmContactLink $link, CrmContact $other): array
    {
        return [
            'id' => $link->id,
            'label' => $link->label,
            'contact' => [
                'id' => $other->id,
                'display_name' => $other->display_name,
                'profile_photo_url' => $other->profile_photo_url,
                'is_active' => (bool) $other->is_active,
                'contact_type' => $other->contactType ? [
                    'id' => $other->contactType->id,
                    'name' => $other->contactType->name,
                    'color' => $other->contactType->color,
                ] : null,
            ],
        ];
    }

    private function normalizeLabel(?string $label): ?string
    {
        $label = trim((string) $label);

        return $label === '' ? null : $label;
    }

    private function exists(int $contactId, int $organizationId, ?string $label, ?int $exceptLinkId = null): bool
    {
        return CrmContactLink::query()
            ->where('crm_contact_id', $contactId)
            ->where('organization_crm_contact_id', $organizationId)
            ->when($label === null, fn ($query) => $query->whereNull('label'))
            ->when($label !== null, fn ($query) => $query->where('label', $label))
            ->when($exceptLinkId !== null, fn ($query) => $query->whereKeyNot($exceptLinkId))
            ->exists();
    }

    /**
     * @throws ValidationException
     */
    private function assertNotLinkedYet(int $contactId, int $organizationId, ?string $label, ?int $exceptLinkId = null): void
    {
        if ($this->exists($contactId, $organizationId, $label, $exceptLinkId)) {
            throw ValidationException::withMessages([
                'label' => __('This link already exists.'),
            ]);
        }
    }
}
