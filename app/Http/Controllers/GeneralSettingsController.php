<?php

namespace App\Http\Controllers;

use Artwork\Modules\GeneralSettings\Http\Requests\UpdateBudgetAccountManagementGlobalRequest;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\GeneralSettings\Services\GeneralSettingsService;
use Artwork\Modules\Inventory\Enums\InventoryIdentifierTypeEnum;
use Artwork\Modules\Inventory\Services\InventoryImageOptimizationService;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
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
        $lendingSettings = app(InventoryLendingSettings::class);

        return Inertia::render('InventorySetting/General', [
            'inventoryDetailedArticlesAlwaysQuantityOne' =>
                $generalSettings->inventory_detailed_articles_always_quantity_one,
            'inventoryShowInventoryNumberAsName' =>
                $generalSettings->inventory_show_inventory_number_as_name,
            'inventoryNumberPrefix' =>
                $generalSettings->inventory_number_prefix,
            'inventoryArticleImageMaxSizeMb' =>
                $generalSettings->inventory_article_image_max_size_mb,
            'inventoryArticleImageKeepOriginal' =>
                $generalSettings->inventory_article_image_keep_original,
            'imageOptimization' => app(InventoryImageOptimizationService::class)->status(),
            'shopSettings' => [
                'shop_enabled' => $lendingSettings->shop_enabled,
                'shop_as_start_page' => $lendingSettings->shop_as_start_page,
                'start_url' => url('/'),
                'shop_title' => $lendingSettings->shop_title,
                'shop_intro_text' => $lendingSettings->shop_intro_text,
                'shop_primary_color' => $lendingSettings->shop_primary_color,
                'shop_secondary_color' => $lendingSettings->shop_secondary_color,
                'shop_font' => $lendingSettings->shop_font,
                'shop_request_retention_days' => $lendingSettings->shop_request_retention_days,
                'shop_request_note' => $lendingSettings->shop_request_note,
                'available_fonts' => array_keys(InventoryLendingSettings::SHOP_FONTS),
                // für die Vorschau neben den Farbfeldern
                'font_families' => InventoryLendingSettings::SHOP_FONTS,
                'default_title' => $generalSettings->business_name
                    ?: ($generalSettings->page_title ?: config('app.name')),
                'shop_url' => route('shop.index'),
                // 0 freigegebene Kategorien = leerer Shop: die Einstellungsseite weist darauf hin
                'released_category_count' => \Artwork\Modules\Inventory\Models\InventoryCategory::query()
                    ->where('show_in_shop', true)
                    ->count(),
            ],
            'rentalSettings' => [
                'rental_desk_enabled' => $lendingSettings->rental_desk_enabled,
                'rental_customer_reminders' => $lendingSettings->rental_customer_reminders,
                'rental_auto_cancel_days' => $lendingSettings->rental_auto_cancel_days,
                'rental_crm_email_property_id' => $lendingSettings->rental_crm_email_property_id,
                'rental_crm_phone_property_id' => $lendingSettings->rental_crm_phone_property_id,
                'rental_crm_address_property_id' => $lendingSettings->rental_crm_address_property_id,
                // CRM-Felder zur Auswahl; leer, wenn das CRM-Modul aus ist
                'crm_properties' => app(\Artwork\Modules\ModuleSettings\Models\ModuleSettings::class)->crm
                    ? \Artwork\Modules\Crm\Models\CrmProperty::query()->orderBy('name')->get(['id', 'name'])
                    : [],
            ],
            'pricingSettings' => [
                'pricing_enabled' => $lendingSettings->pricing_enabled,
                'price_mode' => $lendingSettings->priceMode()->value,
                'discount_templates' => $lendingSettings->discountTemplates(),
                'statement_note' => $lendingSettings->statement_note,
            ],
            'identifierSettings' => [
                'identifier_types_enabled' => array_map(
                    fn (InventoryIdentifierTypeEnum $type): string => $type->value,
                    $lendingSettings->enabledIdentifierTypes()
                ),
                'identifier_default_content_mode' => $lendingSettings->defaultContentMode()->value,
                'identifier_auto_generate' => $lendingSettings->identifier_auto_generate,
                'label_layout' => $lendingSettings->labelLayout(),
                'available_types' => array_map(
                    fn (InventoryIdentifierTypeEnum $type): string => $type->value,
                    InventoryIdentifierTypeEnum::implemented()
                ),
            ],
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

    public function updateInventoryArticleImageKeepOriginal(Request $request): RedirectResponse
    {
        $this->generalSettingsService->updateInventoryArticleImageKeepOriginal($request);

        return Redirect::back();
    }
}
