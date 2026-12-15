<?php

namespace App\Http\Controllers;

use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Project\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Vertragspartner*innen der Künstler*innenaufenthalte eines Projekts (CRM-Kontakte). Jede*r bekommt im
 * Reiter eine eigene Tabelle und im Per-Diem-Export eine eigene Seite.
 */
class ArtistResidencyContractPartnerController extends Controller
{
    public function store(Request $request, Project $project): JsonResponse
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'crm_contact_id' => ['required', 'integer', 'exists:crm_contacts,id'],
        ]);

        // Kontakte auswählen dürfen nur, wer sie auch suchen darf (wie Projektteam, Verträge, Dokumentanfragen)
        $contact = CrmContact::query()->findOrFail((int) $validated['crm_contact_id']);
        Gate::authorize('crm.contacts.lookup', $contact);

        $project->artistResidencyContractPartners()->syncWithoutDetaching([$contact->id]);

        return response()->json(['ok' => true]);
    }

    /**
     * Entfernt die Tabelle; ihre Aufenthalte bleiben erhalten und stehen danach ohne Vertragspartner*in.
     */
    public function destroy(Project $project, CrmContact $crmContact): JsonResponse
    {
        $this->authorize('update', $project);

        DB::transaction(static function () use ($project, $crmContact): void {
            $project->artistResidencies()
                ->where('contract_partner_crm_contact_id', $crmContact->id)
                ->update(['contract_partner_crm_contact_id' => null]);
            $project->artistResidencyContractPartners()->detach($crmContact->id);
        });

        return response()->json(['ok' => true]);
    }
}
