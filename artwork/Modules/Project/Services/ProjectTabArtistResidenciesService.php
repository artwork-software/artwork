<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Modules\Accommodation\Models\Accommodation;
use Artwork\Modules\ArtistResidency\Models\Artist;
use Artwork\Modules\ArtistResidency\Services\ArtistResidencyContactTypeService;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Services\CrmPropertyGroupService;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Project\Models\Project;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * CRM-Eigenschaften der Künstler*innen (Auswahlliste, verknüpfte Kontakte, Felder im Dialog) liefert
 * die Tab-Payload nur aus Gruppen, die die Person sehen darf: dieselbe Regel wie im CRM, vertrauliche
 * Gruppen also nur für CRM-Verwaltung und Freigegebene.
 */
class ProjectTabArtistResidenciesService
{
    public function __construct(
        private readonly CrmPropertyGroupService $crmPropertyGroupService,
        private readonly ArtistResidencyContactTypeService $contactTypeService,
    ) {
    }

    public function buildArtistResidenciesPayload(Project $project): array
    {
        $visiblePropertyIds = $this->crmPropertyGroupService->visiblePropertyIdsFor(Auth::user());
        $onlyVisibleValues = static fn ($query) => $query->whereIn('crm_property_id', $visiblePropertyIds);
        $artistType = CrmContactType::where('slug', CrmSystemContactTypeEnum::ARTIST->value)->first();
        $accommodationType = CrmContactType::where('slug', CrmSystemContactTypeEnum::ACCOMMODATION->value)->first();
        $generalSettings = app(GeneralSettings::class);
        // In den Einstellungen freigeschaltete weitere Kontaktarten: auswählbar, am Aufenthalt nur angezeigt
        $additionalTypes = CrmContactType::query()
            ->whereIn('id', $this->contactTypeService->additionalTypeIds())
            ->orderBy('name')
            ->get();
        $propertyPayload = static fn ($p): array => [
            'id' => $p->id,
            'name' => $p->name,
            'type' => $p->type->value,
            'select_values' => $p->select_values,
            'multiselect_display' => $p->multiselect_display,
            'group_name' => $p->group->name,
            'is_required' => (bool) $p->pivot->is_required,
            'sort_order' => $p->pivot->sort_order,
        ];

        return [
            'artists' => Artist::all(),
            'accommodations' => Accommodation::with('roomTypes')->get(),
            // Link im Aufenthaltsdialog zur Unterkunftsseite (Vorgaben Tagegeld und Abzug pro Frühstück)
            'can_view_accommodations' => Gate::allows('viewAny', Accommodation::class),
            'crm_artists' => $artistType
                ? CrmContact::where('crm_contact_type_id', $artistType->id)
                    ->with(['propertyValues' => $onlyVisibleValues])
                    ->get()
                : collect(),
            'artist_contact_type_properties' => $artistType
                ? $artistType->properties()
                    ->whereIn('crm_properties.id', $visiblePropertyIds)
                    ->with('group')
                    ->orderByPivot('sort_order')
                    ->get()
                    ->map($propertyPayload)
                : collect(),
            // Personen aus weiteren Adressbüchern, je Kontaktart mit deren (sichtbaren) Eigenschaften
            'additional_contact_types' => $additionalTypes
                ->map(fn (CrmContactType $type): array => [
                    'id' => $type->id,
                    'name' => $type->name,
                    'properties' => $type->properties()
                        ->whereIn('crm_properties.id', $visiblePropertyIds)
                        ->with('group')
                        ->orderByPivot('sort_order')
                        ->get()
                        ->map($propertyPayload)
                        ->values(),
                    'contacts' => CrmContact::where('crm_contact_type_id', $type->id)
                        ->with(['propertyValues' => $onlyVisibleValues])
                        ->orderBy('display_name')
                        ->get()
                        ->map(static fn (CrmContact $contact): array => [
                            'id' => $contact->id,
                            'display_name' => $contact->display_name,
                            'property_values' => $contact->propertyValues,
                        ])
                        ->values(),
                ])
                ->values(),
            'crm_accommodations' => $accommodationType
                ? CrmContact::where('crm_contact_type_id', $accommodationType->id)
                    ->with('roomTypes')
                    ->get()
                : collect(),
            'artist_residencies' => $project->artistResidencies()
                ->with([
                    'accommodation',
                    'accommodation.roomTypes',
                    'artist',
                    'artistContact',
                    'artistContact.contactType:id,name,slug',
                    'artistContact.propertyValues' => $onlyVisibleValues,
                    'accommodationContact',
                    'accommodationContact.roomTypes',
                    'roomType',
                ])
                ->get(),
            'contract_partners' => $project->artistResidencyContractPartners()
                ->get()
                ->map(static fn (CrmContact $contact): array => [
                    'id' => $contact->id,
                    'display_name' => $contact->display_name,
                ])
                ->values(),
            // Filter der CRM-Suche beim Hinzufügen von Vertragspartner*innen
            'crm_contact_types' => CrmContactType::query()->orderBy('name')->get(['id', 'name']),
            'default_breakfast_deduction' => $generalSettings->breakfast_deduction_per_day,
            'default_do_not_save_artist' => $generalSettings->artist_residency_do_not_save_default,
            'default_daily_allowance' => $generalSettings->artist_residency_daily_allowance_default,
            'name_columns' => $generalSettings->artist_residency_name_columns,
        ];
    }
}
