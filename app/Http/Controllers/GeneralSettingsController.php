<?php

namespace App\Http\Controllers;

use Artwork\Modules\GeneralSettings\Http\Requests\UpdateBudgetAccountManagementGlobalRequest;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\GeneralSettings\Services\GeneralSettingsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class GeneralSettingsController extends Controller
{
    public function __construct(private readonly GeneralSettingsService $generalSettingsService)
    {
    }

    /**
     * @throws AuthorizationException
     */
    public function updateBudgetAccountManagementGlobal(
        UpdateBudgetAccountManagementGlobalRequest $request
    ): RedirectResponse {
        $this->authorize('updateBudgetAccountManagementGlobal', GeneralSettings::class);

        $this->generalSettingsService->updateBudgetAccountManagementGlobalFromRequest($request);

        return Redirect::back()->with('success', __('flash-messages.budget-general-setting.success.update'));
    }

    /**
     * Instanzweit: ob Sachkonto und Kostenstelle im Budget als Nummer, Name oder beides erscheinen.
     *
     * @throws AuthorizationException
     */
    public function updateBudgetAccountDisplay(Request $request): RedirectResponse
    {
        $this->authorize('updateBudgetAccountManagementGlobal', GeneralSettings::class);

        $validated = $request->validate([
            'mode' => ['required', 'string', Rule::in(GeneralSettings::BUDGET_ACCOUNT_DISPLAY_MODES)],
        ]);

        $this->generalSettingsService->updateBudgetAccountDisplay($validated['mode']);

        return Redirect::back()->with('success', __('flash-messages.budget-general-setting.success.update'));
    }

    public function inventoryGeneral(): \Inertia\Response
    {
        $generalSettings = app(GeneralSettings::class);

        return Inertia::render('InventorySetting/General', [
            'inventoryDetailedArticlesAlwaysQuantityOne' =>
                $generalSettings->inventory_detailed_articles_always_quantity_one,
            'inventoryShowInventoryNumberAsName' =>
                $generalSettings->inventory_show_inventory_number_as_name,
            'inventoryNumberPrefix' =>
                $generalSettings->inventory_number_prefix,
            'inventoryArticleImageMaxSizeMb' =>
                $generalSettings->inventory_article_image_max_size_mb,
        ]);
    }

    public function updateInventoryDetailedArticlesAlwaysQuantityOne(Request $request): RedirectResponse
    {
        $this->generalSettingsService->updateInventoryDetailedArticlesAlwaysQuantityOne($request);

        return Redirect::back();
    }

    public function updateInventoryDisplaySettings(Request $request): RedirectResponse
    {
        $this->generalSettingsService->updateInventoryDisplaySettings($request);

        return Redirect::back();
    }

    public function updateInventoryArticleImageMaxSize(Request $request): RedirectResponse
    {
        $this->generalSettingsService->updateInventoryArticleImageMaxSize($request);

        return Redirect::back();
    }
}
