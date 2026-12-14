<?php

namespace App\Http\Controllers;

use Artwork\Core\Validation\MasterDataName;
use Artwork\Modules\Contract\Models\Contract;
use Artwork\Modules\Contract\Models\ContractStatus;
use Artwork\Modules\DocumentRequest\Models\DocumentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;

class ContractStatusController extends Controller
{
    /**
     * Auswahlliste für die Statusfelder in Vertrags- und Anfrage-Dialogen.
     */
    public function index(): JsonResponse
    {
        return response()->json(
            ContractStatus::query()->orderBy('name')->get(['id', 'name', 'color'])
        );
    }

    public function store(Request $request): RedirectResponse
    {
        MasterDataName::validate($request);
        $request->validate(['name' => [Rule::unique('contract_statuses', 'name')]]);

        ContractStatus::create([
            'name' => $request->name,
            'color' => $request->color,
        ]);

        return Redirect::back();
    }

    /**
     * Umbenennen zieht in Verträgen und Dokumentenanfragen mit, die den Status tragen.
     */
    public function update(Request $request, ContractStatus $contractStatus): RedirectResponse
    {
        MasterDataName::validate($request, updating: true);
        $request->validate([
            'name' => [Rule::unique('contract_statuses', 'name')->ignore($contractStatus->id)],
        ]);

        $previousName = $contractStatus->name;

        DB::transaction(static function () use ($request, $contractStatus, $previousName): void {
            $contractStatus->update($request->only(['name', 'color']));

            if ($contractStatus->name !== $previousName) {
                Contract::query()->where('contract_state', $previousName)
                    ->update(['contract_state' => $contractStatus->name]);
                DocumentRequest::query()->where('contract_state', $previousName)
                    ->update(['contract_state' => $contractStatus->name]);
            }
        });

        return Redirect::back();
    }

    /**
     * Entfernt den Status nur aus der Auswahl; an Verträgen bleibt der Text stehen.
     */
    public function destroy(ContractStatus $contractStatus): RedirectResponse
    {
        $contractStatus->delete();

        return Redirect::back();
    }
}
