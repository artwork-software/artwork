<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Modules\Accommodation\Models\Accommodation;
use Artwork\Modules\ArtistResidency\Models\Artist;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Services\CrmPropertyGroupService;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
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
    ) {
    }

    public function buildArtistResidenciesPayload(Project $project): array
    {
        $visiblePropertyIds = $this->visiblePropertyIdsFor(Auth::user());
        $onlyVisibleValues = static fn ($query) => $query->whereIn('crm_property_id', $visiblePropertyIds);
        $artistType = CrmContactType::where('slug', CrmSystemContactTypeEnum::ARTIST->value)->first();
        $accommodationType = CrmContactType::where('slug', CrmSystemContactTypeEnum::ACCOMMODATION->value)->first();
        $generalSettings = app(GeneralSettings::class);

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
                    ->map(fn ($p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'type' => $p->type->value,
                        'select_values' => $p->select_values,
                        'multiselect_display' => $p->multiselect_display,
                        'group_name' => $p->group->name,
                        'is_required' => (bool) $p->pivot->is_required,
                        'sort_order' => $p->pivot->sort_order,
                    ])
                : collect(),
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
                    'artistContact.propertyValues' => $onlyVisibleValues,
                    'accommodationContact',
                    'accommodationContact.roomTypes',
                    'roomType',
                ])
                ->get(),
            'default_breakfast_deduction' => $generalSettings->breakfast_deduction_per_day,
            'default_do_not_save_artist' => $generalSettings->artist_residency_do_not_save_default,
            'default_daily_allowance' => $generalSettings->artist_residency_daily_allowance_default,
            'name_columns' => $generalSettings->artist_residency_name_columns,
        ];
    }

    /**
     * @return array<int, int>
     */
    private function visiblePropertyIdsFor(?User $user): array
    {
        if ($user === null) {
            return array_map('intval', $this->crmPropertyGroupService->getVisiblePropertyIds(0, [], false));
        }

        return array_map('intval', $this->crmPropertyGroupService->getVisiblePropertyIds(
            $user->id,
            $user->departments?->pluck('id')->map(fn ($id) => (int) $id)->all() ?? [],
            $user->can(PermissionEnum::CRM_MANAGER->value)
        ));
    }
}
