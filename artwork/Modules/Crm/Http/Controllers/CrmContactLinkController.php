<?php

namespace Artwork\Modules\Crm\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactLink;
use Artwork\Modules\Crm\Services\CrmContactLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Benannte Verknüpfungen zwischen Kontakten und Organisationen. Antworten liefern jeweils die
 * aktuelle Übersicht des Kontakts, von dessen Seite aus gearbeitet wird.
 */
class CrmContactLinkController extends Controller
{
    public function __construct(
        private readonly CrmContactLinkService $linkService,
    ) {
    }

    public function index(CrmContact $crmContact): JsonResponse
    {
        return response()->json($this->linkService->overviewFor($crmContact));
    }

    /**
     * Verknüpft von der Seite eines Kontakts aus: entweder mit einer Organisation (`organization_id`)
     * oder, wenn der Kontakt selbst die Organisation ist, mit einem zugehörigen Kontakt (`contact_id`).
     */
    public function store(Request $request, CrmContact $crmContact): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => 'required_without:contact_id|nullable|integer|exists:crm_contacts,id',
            'contact_id' => 'required_without:organization_id|nullable|integer|exists:crm_contacts,id',
            'label' => 'nullable|string|max:255',
        ]);

        if (!empty($validated['organization_id'])) {
            $contact = $crmContact;
            $organization = CrmContact::query()->findOrFail($validated['organization_id']);
        } else {
            $contact = CrmContact::query()->findOrFail($validated['contact_id']);
            $organization = $crmContact;
        }

        $this->linkService->link($contact, $organization, $validated['label'] ?? null);

        return response()->json($this->linkService->overviewFor($crmContact), 201);
    }

    public function update(Request $request, CrmContact $crmContact, CrmContactLink $crmContactLink): JsonResponse
    {
        $this->abortUnlessPartOfLink($crmContact, $crmContactLink);

        $validated = $request->validate([
            'label' => 'present|nullable|string|max:255',
        ]);

        $this->linkService->rename($crmContactLink, $validated['label']);

        return response()->json($this->linkService->overviewFor($crmContact));
    }

    public function destroy(CrmContact $crmContact, CrmContactLink $crmContactLink): JsonResponse
    {
        $this->abortUnlessPartOfLink($crmContact, $crmContactLink);

        $this->linkService->unlink($crmContactLink);

        return response()->json($this->linkService->overviewFor($crmContact));
    }

    private function abortUnlessPartOfLink(CrmContact $contact, CrmContactLink $link): void
    {
        abort_unless(
            $link->crm_contact_id === $contact->id || $link->organization_crm_contact_id === $contact->id,
            404
        );
    }
}
