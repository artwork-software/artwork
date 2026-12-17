<?php

namespace Artwork\Modules\Crm\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Services\CrmDuplicateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CrmDuplicateController extends Controller
{
    public function __construct(
        private readonly CrmDuplicateService $duplicateService,
    ) {
    }

    public function index(): Response
    {
        return Inertia::render('CRM/Duplicates', [
            'duplicateGroups' => $this->duplicateService->findDuplicateGroups(),
            'mergeAllCount' => $this->duplicateService->mergeAllCount(),
        ]);
    }

    public function merge(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'primary_id' => 'required|integer|exists:crm_contacts,id',
            'duplicate_ids' => 'required|array|min:1',
            'duplicate_ids.*' => 'integer|exists:crm_contacts,id|different:primary_id',
        ]);

        $primary = CrmContact::with('contactType')->findOrFail($validated['primary_id']);
        $duplicates = CrmContact::with('contactType')->whereIn('id', $validated['duplicate_ids'])->get();

        if (CrmSystemContactTypeEnum::isMirrored($primary->contactType?->slug)) {
            abort(422, 'Gespiegelte Kontakte können nicht zusammengeführt werden.');
        }

        foreach ($duplicates as $duplicate) {
            // Unterschiedliche Typen: der Hauptkontakt bekommt den Typ des Duplikats als weiteren Typ.
            // Systemtypen (Künstler*in, Unterkunft …) können nur Haupttyp sein.
            if (
                $duplicate->crm_contact_type_id !== $primary->crm_contact_type_id
                && !$duplicate->contactType?->canBeAdditionalType()
            ) {
                abort(422, __(
                    'A contact of the type ":type" must be chosen as the main contact when merging.',
                    ['type' => $duplicate->contactType?->name]
                ));
            }

            // Entity-gebundene Kontakte (User, Künstler*innen …) dürfen nur Hauptkontakt sein
            if ($duplicate->entity_type !== null) {
                abort(422, 'Verknüpfte Kontakte können nur als Hauptkontakt gewählt werden.');
            }
        }

        $this->duplicateService->merge($primary, $duplicates);

        return redirect()->back()->with(
            'success',
            __(':count contacts merged into ":name".', [
                'count' => $duplicates->count(),
                'name' => $primary->display_name,
            ])
        );
    }

    public function mergeAll(): RedirectResponse
    {
        $result = $this->duplicateService->mergeAll();

        if ($result['merged'] === 0) {
            return redirect()->back()->with('success', __('No mergeable duplicates found.'));
        }

        return redirect()->back()->with(
            'success',
            __(':count duplicates merged into :groups main contacts.', [
                'count' => $result['merged'],
                'groups' => $result['groups'],
            ])
        );
    }
}
