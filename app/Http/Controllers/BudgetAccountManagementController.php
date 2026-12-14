<?php

namespace App\Http\Controllers;

use Artwork\Modules\Budget\Models\BudgetManagementAccount;
use Artwork\Modules\Budget\Services\BudgetManagementAccountService;
use Artwork\Modules\Budget\Models\BudgetManagementCostUnit;
use Artwork\Modules\Budget\Services\BudgetManagementCostUnitService;
use Artwork\Modules\Budget\Services\BudgetManagementUsageService;
use Illuminate\Auth\Access\AuthorizationException;
use Inertia\Inertia;
use Inertia\Response;

class BudgetAccountManagementController extends Controller
{
    public function __construct(
        private readonly BudgetManagementAccountService $budgetManagementAccountService,
        private readonly BudgetManagementCostUnitService $budgetManagementCostUnitService,
        private readonly BudgetManagementUsageService $budgetManagementUsageService
    ) {
    }

    /**
     * @throws AuthorizationException
     */
    public function index(): Response
    {
        $this->authorize('viewAny', BudgetManagementAccount::class);
        $this->authorize('viewAny', BudgetManagementCostUnit::class);

        return Inertia::render(
            'BudgetSettingsAccountManagement/Index',
            [
                'accounts' => $this->budgetManagementAccountService->getAllOrderedByIsAccountForRevenue(),
                'cost_units' => $this->budgetManagementCostUnitService->getAll(),
                // Nummer => Zahl der Budgetzeilen, für die Anzeige in der Zeile und im Löschdialog
                'accountUsage' => (object) $this->budgetManagementUsageService->rowCountsByNumber(
                    BudgetManagementUsageService::ACCOUNT_COLUMN_INDEX
                ),
                'costUnitUsage' => (object) $this->budgetManagementUsageService->rowCountsByNumber(
                    BudgetManagementUsageService::COST_UNIT_COLUMN_INDEX
                ),
            ]
        );
    }
}
