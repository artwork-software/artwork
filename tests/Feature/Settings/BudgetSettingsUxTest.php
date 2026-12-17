<?php

namespace Tests\Feature\Settings;

use Artwork\Modules\Budget\Models\BudgetColumnSetting;
use Artwork\Modules\Budget\Models\BudgetManagementAccount;
use Artwork\Modules\Budget\Models\BudgetManagementCostUnit;
use Artwork\Modules\Budget\Models\Column;
use Artwork\Modules\Budget\Models\ColumnCell;
use Artwork\Modules\Budget\Models\Table;
use Artwork\Modules\Budget\Services\BudgetService;
use Artwork\Modules\Checklist\Models\ChecklistTemplate;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\MoneySource\Models\MoneySourceCategory;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

final class BudgetSettingsUxTest extends FeatureTestCase
{
    #[Test]
    public function budget_settings_permission_alone_is_enough_to_manage_accounts(): void
    {
        $this->actingAsUserWith([PermissionEnum::BUDGET_SETTINGS_UPDATE->value]);

        $this->get(route('budget-settings.account-management'))->assertOk();

        $this->post(route('budget-settings.account-management.store-account'), [
            'account_number' => '4711',
            'title' => 'Honorare',
            'is_account_for_revenue' => false,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $account = BudgetManagementAccount::query()->where('account_number', '4711')->firstOrFail();

        $this->patch(route('budget-settings.account-management.update-account', $account), [
            'account_number' => '4711',
            'title' => 'Honorare Gäste',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Honorare Gäste', $account->refresh()->title);

        $this->delete(route('budget-settings.account-management.destroy-account', $account))->assertRedirect();
        $this->assertSoftDeleted($account);
    }

    #[Test]
    public function budget_settings_permission_alone_is_enough_to_manage_cost_units(): void
    {
        $this->actingAsUserWith([PermissionEnum::BUDGET_SETTINGS_UPDATE->value]);

        $this->post(route('budget-settings.account-management.store-cost-unit'), [
            'cost_unit_number' => 'KST-1',
            'title' => 'Bühne',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $costUnit = BudgetManagementCostUnit::query()->where('cost_unit_number', 'KST-1')->firstOrFail();

        $this->patch(route('budget-settings.account-management.update-cost-unit', $costUnit), [
            'cost_unit_number' => 'KST-1',
            'title' => 'Große Bühne',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Große Bühne', $costUnit->refresh()->title);

        $this->delete(route('budget-settings.account-management.destroy-cost-unit', $costUnit))->assertRedirect();
        $this->assertSoftDeleted($costUnit);
    }

    #[Test]
    public function user_without_budget_settings_permission_cannot_store_an_account(): void
    {
        $this->actingAsUserWith([PermissionEnum::GLOBAL_PROJECT_BUDGET_ADMIN->value]);

        $this->post(route('budget-settings.account-management.store-account'), [
            'account_number' => '4711',
            'title' => 'Honorare',
        ])->assertForbidden();

        $this->assertDatabaseMissing('budget_management_accounts', ['account_number' => '4711']);
    }

    #[Test]
    public function account_number_must_be_unique_and_is_trimmed(): void
    {
        $this->actingAsAdmin();
        BudgetManagementAccount::factory()->create(['account_number' => '4711', 'title' => 'Gagen']);

        $response = $this->post(route('budget-settings.account-management.store-account'), [
            'account_number' => ' 4711 ',
            'title' => 'Doppelt',
        ])->assertSessionHasErrors('account_number');

        // Die Meldung nennt die Nummer und den Eintrag, der sie schon trägt
        $message = $response->getSession()->get('errors')->first('account_number');
        $this->assertStringContainsString('4711', $message);
        $this->assertStringContainsString('Gagen', $message);

        $this->assertSame(1, BudgetManagementAccount::query()->where('account_number', '4711')->count());
    }

    #[Test]
    public function account_number_of_a_trashed_account_can_be_used_again(): void
    {
        $this->actingAsAdmin();
        BudgetManagementAccount::factory()->create(['account_number' => '4711'])->delete();

        $this->post(route('budget-settings.account-management.store-account'), [
            'account_number' => '4711',
            'title' => 'Neu vergeben',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('budget_management_accounts', [
            'account_number' => '4711',
            'title' => 'Neu vergeben',
            'deleted_at' => null,
        ]);
    }

    #[Test]
    public function account_keeps_its_own_number_on_update_but_cannot_take_another_ones(): void
    {
        $this->actingAsAdmin();
        $first = BudgetManagementAccount::factory()->create(['account_number' => '1000']);
        $second = BudgetManagementAccount::factory()->create(['account_number' => '2000']);

        $this->patch(route('budget-settings.account-management.update-account', $first), [
            'account_number' => '1000',
            'title' => 'Bleibt',
        ])->assertSessionHasNoErrors();

        $this->patch(route('budget-settings.account-management.update-account', $second), [
            'account_number' => '1000',
            'title' => 'Kollision',
        ])->assertSessionHasErrors('account_number');

        $this->assertSame('2000', $second->refresh()->account_number);
    }

    #[Test]
    public function account_needs_number_and_title(): void
    {
        $this->actingAsAdmin();

        $this->post(route('budget-settings.account-management.store-account'), [
            'account_number' => '  ',
            'title' => '',
        ])->assertSessionHasErrors(['account_number', 'title']);
    }

    #[Test]
    public function cost_unit_number_must_be_unique(): void
    {
        $this->actingAsAdmin();
        BudgetManagementCostUnit::factory()->create(['cost_unit_number' => 'KST-1']);

        $this->post(route('budget-settings.account-management.store-cost-unit'), [
            'cost_unit_number' => 'KST-1',
            'title' => 'Doppelt',
        ])->assertSessionHasErrors('cost_unit_number');
    }

    #[Test]
    public function account_management_page_reports_how_often_numbers_are_used_in_project_budgets(): void
    {
        $this->actingAsAdmin();

        $table = Table::factory()->create(['is_template' => false]);
        $accountColumn = Column::factory()->create(['table_id' => $table->id, 'position' => 0]);
        $costUnitColumn = Column::factory()->create(['table_id' => $table->id, 'position' => 1]);
        ColumnCell::factory()->count(2)->create(['column_id' => $accountColumn->id, 'value' => '4711']);
        ColumnCell::factory()->create(['column_id' => $costUnitColumn->id, 'value' => 'KST-1']);

        $template = Table::factory()->create(['is_template' => true]);
        $templateColumn = Column::factory()->create(['table_id' => $template->id, 'position' => 0]);
        ColumnCell::factory()->create(['column_id' => $templateColumn->id, 'value' => '4711']);

        $this->get(route('budget-settings.account-management'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('BudgetSettingsAccountManagement/Index')
                ->where('accountUsage.4711', 2)
                ->where('costUnitUsage.KST-1', 1)
                ->missing('accountUsage.KST-1'));
    }

    #[Test]
    public function account_link_switch_is_saved_with_the_budget_settings_permission(): void
    {
        $this->actingAsUserWith([PermissionEnum::BUDGET_SETTINGS_UPDATE->value]);

        $this->patch(
            route('budget-settings.account-management.updateBudgetAccountManagementGlobal'),
            ['enabled' => true]
        )->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertTrue(app(GeneralSettings::class)->refresh()->budget_account_management_global);

        $this->patch(
            route('budget-settings.account-management.updateBudgetAccountManagementGlobal'),
            ['enabled' => false]
        )->assertSessionHasNoErrors();
        $this->assertFalse(app(GeneralSettings::class)->refresh()->budget_account_management_global);
    }

    #[Test]
    public function account_display_mode_is_a_personal_setting(): void
    {
        $user = $this->actingAsUserWith([]);
        $colleague = User::factory()->create();
        $this->assertSame('both', $user->refresh()->budget_account_display);

        $this->patchJson(
            route('user.update.budget_account_display', $user),
            ['budget_account_display' => 'name']
        )->assertSuccessful();
        $this->assertSame('name', $user->refresh()->budget_account_display);
        $this->assertSame('both', $colleague->refresh()->budget_account_display);

        $this->patchJson(
            route('user.update.budget_account_display', $user),
            ['budget_account_display' => 'bogus']
        )->assertJsonValidationErrors('budget_account_display');
        $this->assertSame('name', $user->refresh()->budget_account_display);
    }

    #[Test]
    public function account_display_mode_of_another_person_cannot_be_changed(): void
    {
        $this->actingAs(User::factory()->create());
        $colleague = User::factory()->create();

        $this->patchJson(
            route('user.update.budget_account_display', $colleague),
            ['budget_account_display' => 'name']
        )->assertForbidden();
        $this->assertSame('both', $colleague->refresh()->budget_account_display);
    }

    #[Test]
    public function account_display_value_follows_the_chosen_mode(): void
    {
        $this->assertSame('5400 – Bühnenbild', BudgetService::formatAccountDisplayValue('5400', 'Bühnenbild', 'both'));
        $this->assertSame('Bühnenbild', BudgetService::formatAccountDisplayValue('5400', 'Bühnenbild', 'name'));
        // null = das Frontend zeigt die Rohnummer
        $this->assertNull(BudgetService::formatAccountDisplayValue('5400', 'Bühnenbild', 'number'));
        $this->assertNull(BudgetService::formatAccountDisplayValue('5400', null, 'name'));
    }

    #[Test]
    public function account_display_value_uses_the_setting_of_the_signed_in_person(): void
    {
        // ohne Anmeldung (z. B. Konsole): Nummer und Name
        $this->assertSame('5400 – Bühnenbild', BudgetService::formatAccountDisplayValue('5400', 'Bühnenbild'));

        $this->actingAs(User::factory()->create(['budget_account_display' => 'name']));
        $this->assertSame('Bühnenbild', BudgetService::formatAccountDisplayValue('5400', 'Bühnenbild'));

        $this->actingAs(User::factory()->create(['budget_account_display' => 'number']));
        $this->assertNull(BudgetService::formatAccountDisplayValue('5400', 'Bühnenbild'));
    }

    #[Test]
    public function account_link_switch_without_a_value_is_rejected(): void
    {
        $this->actingAsAdmin();

        $this->patch(route('budget-settings.account-management.updateBudgetAccountManagementGlobal'), [])
            ->assertSessionHasErrors('enabled');
    }

    #[Test]
    public function all_budget_column_names_are_saved_in_one_step(): void
    {
        $this->actingAsUserWith([PermissionEnum::BUDGET_SETTINGS_UPDATE->value]);
        $first = BudgetColumnSetting::factory()->create(['column_name' => 'A']);
        $second = BudgetColumnSetting::factory()->create(['column_name' => 'B']);

        $this->patch(route('budget-settings.general.update-all'), [
            'columns' => [
                ['id' => $first->id, 'column_name' => ' Konto '],
                ['id' => $second->id, 'column_name' => 'Kostenstelle'],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame('Konto', $first->refresh()->column_name);
        $this->assertSame('Kostenstelle', $second->refresh()->column_name);
    }

    #[Test]
    public function empty_budget_column_name_is_rejected_and_nothing_is_saved(): void
    {
        $this->actingAsAdmin();
        $first = BudgetColumnSetting::factory()->create(['column_name' => 'A']);
        $second = BudgetColumnSetting::factory()->create(['column_name' => 'B']);

        $this->patch(route('budget-settings.general.update-all'), [
            'columns' => [
                ['id' => $first->id, 'column_name' => 'Neu'],
                ['id' => $second->id, 'column_name' => '   '],
            ],
        ])->assertSessionHasErrors('columns.1.column_name');

        $this->assertSame('A', $first->refresh()->column_name);
    }

    #[Test]
    public function budget_column_names_cannot_be_saved_without_permission(): void
    {
        $this->actingAsUserWith([PermissionEnum::GLOBAL_PROJECT_BUDGET_ADMIN->value]);
        $setting = BudgetColumnSetting::factory()->create(['column_name' => 'A']);

        $this->patch(route('budget-settings.general.update-all'), [
            'columns' => [['id' => $setting->id, 'column_name' => 'Neu']],
        ])->assertForbidden();

        $this->assertSame('A', $setting->refresh()->column_name);
    }

    #[Test]
    public function money_source_category_can_be_renamed(): void
    {
        $this->actingAsAdmin();
        $category = MoneySourceCategory::create(['name' => 'Förderung']);

        $this->patch(route('money_source_categories.update', $category), ['name' => ' Drittmittel '])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('Drittmittel', $category->refresh()->name);
    }

    #[Test]
    public function money_source_category_cannot_take_the_name_of_another_one(): void
    {
        $this->actingAsAdmin();
        MoneySourceCategory::create(['name' => 'Förderung']);
        $category = MoneySourceCategory::create(['name' => 'Spenden']);

        $this->patch(route('money_source_categories.update', $category), ['name' => 'Förderung'])
            ->assertSessionHasErrors('name');
        $this->patch(route('money_source_categories.update', $category), ['name' => 'Spenden'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Spenden', $category->refresh()->name);
    }

    #[Test]
    public function money_source_category_cannot_be_renamed_without_permission(): void
    {
        $this->actingAsUserWith([]);
        $category = MoneySourceCategory::create(['name' => 'Förderung']);

        $this->patch(route('money_source_categories.update', $category), ['name' => 'Anders'])
            ->assertForbidden();
    }

    #[Test]
    public function money_source_settings_list_categories_by_name_with_their_usage(): void
    {
        $this->actingAsAdmin();
        MoneySourceCategory::create(['name' => 'Spenden']);
        MoneySourceCategory::create(['name' => 'Förderung']);

        $this->get(route('money_sources.settings'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('moneySourceCategories.0.name', 'Förderung')
                ->where('moneySourceCategories.0.money_sources_count', 0)
                ->where('moneySourceCategories.1.name', 'Spenden'));
    }

    #[Test]
    public function deleting_a_checklist_template_reports_success(): void
    {
        $this->actingAsAdmin();
        $template = ChecklistTemplate::factory()->create();

        $this->delete(route('checklist_templates.destroy', $template))
            ->assertRedirect()
            ->assertSessionHas('success');
    }
}
