<?php

namespace Tests\Feature\Authorization;

use Artwork\Core\Http\Middleware\HandleInertiaRequests;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\ModuleSettings\Services\ModuleSettingsService;
use Artwork\Modules\MoneySource\Models\MoneySource;
use Artwork\Modules\Permission\Denial\AccessDenial;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Eine Ablehnung (403) sagt der Person, warum: fehlendes Recht aus dem Katalog, abgeschaltetes
 * Modul oder die Meldung des Codes, dazu der Ansprechweg des Hauses.
 */
final class AccessDenialExplanationTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'auth'])->group(function (): void {
            Route::get('/_denial/permission', static fn () => Gate::authorize(PermissionEnum::SHIFT_PLANNER->value));
            Route::post('/_denial/permission', static fn () => Gate::authorize(PermissionEnum::SHIFT_PLANNER->value));
            Route::post('/_denial/stated', static fn () => abort(403, 'Working time accounts are switched off.'));
            Route::post('/_denial/bare', static fn () => abort(403));
            Route::post('/_denial/after-check', static function (): void {
                abort_unless(auth()->user()->can(PermissionEnum::WRITE_PROJECTS->value), 403);
            });
        });
        Route::middleware(['api'])->post('/api/_denial/bare', static fn () => abort(403));
    }

    #[Test]
    public function page_visit_names_the_missing_permission_and_the_default_contact(): void
    {
        $this->actingAs(User::factory()->create(['language' => 'de']));

        $response = $this->get('/_denial/permission', $this->inertiaHeaders());

        $response->assertForbidden();
        $response->assertJsonPath('component', 'Errors/ProjectError');
        $response->assertJsonPath('props.denial.reason', AccessDenial::REASON_PERMISSION);
        $response->assertJsonPath('props.denial.permissions.0.name', PermissionEnum::SHIFT_PLANNER->value);
        $response->assertJsonPath('props.denial.headline', 'Dir fehlt das Recht „Schichten planen“.');
        $response->assertJsonPath('props.denial.contact', 'Wende dich an eine Person mit Admin-Rechten.');
    }

    #[Test]
    public function direct_browser_visit_renders_the_app_error_page_instead_of_the_bare_403(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/_denial/permission')
            ->assertForbidden()
            ->assertInertia(fn ($page) => $page->component('Errors/ProjectError')->has('denial.permissions', 1));
    }

    #[Test]
    public function saving_from_a_dialog_answers_with_json_so_the_page_stays(): void
    {
        $this->actingAs(User::factory()->create(['language' => 'de']));

        $response = $this->post('/_denial/permission', [], $this->inertiaHeaders());

        $response->assertForbidden();
        $this->assertNull($response->headers->get('X-Inertia'));
        $response->assertJsonPath('denial.permissions.0.name', PermissionEnum::SHIFT_PLANNER->value);
        $response->assertJsonPath(
            'message',
            'Dir fehlt das Recht „Schichten planen“. Wende dich an eine Person mit Admin-Rechten.'
        );
    }

    #[Test]
    public function axios_requests_get_the_same_explanation(): void
    {
        $this->actingAs(User::factory()->create(['language' => 'en']));

        $this->postJson('/_denial/permission')
            ->assertForbidden()
            ->assertJsonPath('message', 'You are missing the permission "Plan shifts". Please ask a person with admin rights.');
    }

    #[Test]
    public function the_contact_of_the_house_replaces_the_general_hint(): void
    {
        $settings = app(GeneralSettings::class);
        $settings->permission_contact_hint = 'KBB, Tel. 123';
        $settings->save();
        $this->actingAs(User::factory()->create(['language' => 'de']));

        $this->postJson('/_denial/permission')
            ->assertJsonPath('denial.contact', 'Ansprechweg für Rechte: KBB, Tel. 123');
    }

    #[Test]
    public function a_message_stated_by_the_code_is_passed_on(): void
    {
        $this->actingAs(User::factory()->create(['language' => 'en']));

        $this->postJson('/_denial/stated')
            ->assertForbidden()
            ->assertJsonPath('denial.reason', AccessDenial::REASON_STATED)
            ->assertJsonPath('denial.headline', 'Working time accounts are switched off.');
    }

    #[Test]
    public function a_bare_abort_lists_the_checked_permissions_the_person_lacks(): void
    {
        $this->actingAs(User::factory()->create(['language' => 'de']));

        $this->postJson('/_denial/after-check')
            ->assertForbidden()
            ->assertJsonPath('denial.reason', AccessDenial::REASON_UNKNOWN)
            ->assertJsonPath('denial.permissions.0.name', PermissionEnum::WRITE_PROJECTS->value)
            ->assertJsonPath(
                'denial.detail',
                'Dafür wurde das Recht „Schreibrechte für alle Projekte“ geprüft, das du nicht hast.'
            );

        // Die nächste Anfrage beginnt ohne die Prüfungen der vorigen
        $this->postJson('/_denial/bare')
            ->assertForbidden()
            ->assertJsonPath('denial.permissions', [])
            ->assertJsonPath('denial.detail', null);
    }

    #[Test]
    public function a_policy_denial_names_the_kind_of_entry_and_the_action(): void
    {
        $source = MoneySource::factory()->create();
        $this->actingAs(User::factory()->create(['language' => 'de']));

        $response = $this->deleteJson(route('money_sources.destroy', $source));

        $response->assertForbidden();
        $response->assertJsonPath('denial.reason', AccessDenial::REASON_OBJECT);
        $response->assertJsonPath('denial.headline', 'Finanzierungsquelle: Löschen ist für dich nicht freigegeben.');
    }

    #[Test]
    public function a_switched_off_module_is_named_and_is_no_session_expiry(): void
    {
        app(ModuleSettingsService::class)->update('crm', false);
        $this->actingAs(User::factory()->create(['language' => 'de']));

        $response = $this->get('/crm', $this->inertiaHeaders());

        $response->assertStatus(403);
        $response->assertJsonPath('props.title', 'Module switched off');
        $response->assertJsonPath('props.denial.reason', AccessDenial::REASON_MODULE);
        $response->assertJsonPath('props.denial.headline', 'Das Modul „CRM“ ist für dieses Haus abgeschaltet.');
    }

    #[Test]
    public function admins_are_not_sent_to_an_admin(): void
    {
        $admin = User::factory()->create(['language' => 'de']);
        $admin->assignRole(RoleEnum::ARTWORK_ADMIN->value);
        $this->actingAs($admin);

        $this->postJson('/_denial/stated')->assertForbidden()->assertJsonPath('denial.contact', null);
    }

    #[Test]
    public function api_routes_keep_the_standard_answer(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/_denial/bare')->assertForbidden()->assertJsonMissingPath('denial');
    }

    /** @return array<string, string> */
    private function inertiaHeaders(): array
    {
        $version = app(HandleInertiaRequests::class)->version(request());

        return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version];
    }
}
