<?php

namespace Artwork\Modules\User\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\User\Http\Requests\StoreUserContractRequest;
use Artwork\Modules\User\Http\Requests\UpdateUserContractRequest;
use Artwork\Modules\User\Models\UserContract;
use Artwork\Modules\User\Services\UserContractService;
use Inertia\Inertia;

class UserContractController extends Controller
{

    public function __construct(
        protected readonly UserContractService $userContractService
    ) {
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return Inertia::render('Settings/UserContractSettings/Index', [
            // users_count und shift_rules_count für Zeile und Löschdialog
            'contracts' => $this->userContractService->getAllWithUsage(),
        ]);
    }


    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreUserContractRequest $request)
    {
        $this->userContractService->create($request->contractData());

        return redirect()->route('user-contract-settings.index')
            ->with('success', __('User contract created successfully.'));
    }


    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateUserContractRequest $request, UserContract $userContract)
    {
        $this->userContractService->update($userContract, $request->contractData());

        return redirect()->route('user-contract-settings.index')
            ->with('success', __('User contract updated successfully.'));
    }

    /**
     * Vorlage löschen: Verträge der Personen bleiben mit ihren Werten bestehen, verlieren aber die
     * Vorlage und damit die Regelprüfung (siehe UserContractService::delete()).
     */
    public function destroy(UserContract $userContract)
    {
        $this->userContractService->delete($userContract);

        return redirect()->route('user-contract-settings.index')
            ->with('success', __('User contract deleted successfully.'));
    }
}
