<?php

namespace Tests\Feature\Modules\Onboarding;

use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\ModuleSettings\Services\ModuleSettingsService;
use Artwork\Modules\Onboarding\Services\DashboardOnboardingService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Einstieg auf dem Dashboard: Einrichtung des Hauses für Admins, erste Schritte für neue Personen.
 */
final class DashboardOnboardingTest extends FeatureTestCase
{
    #[Test]
    public function admins_get_the_setup_checklist_with_live_status(): void
    {
        $admin = $this->admin();
        $service = app(DashboardOnboardingService::class);
        $settings = app(GeneralSettings::class);
        $settings->business_name = 'Unsere Organisation';
        $settings->save();

        $before = collect($service->setupChecklist($admin))->keyBy('key');
        $this->assertSame(
            ['organisation', 'rooms', 'event_types', 'crafts', 'people', 'project', 'permission_contact'],
            $before->keys()->all()
        );
        $this->assertTrue($before['permission_contact']['optional']);
        $this->assertFalse($before['permission_contact']['done']);
        $this->assertNotNull($before['rooms']['href']);
        // Platzhalter der Erstinstallation zählt nicht als Name des Hauses
        $this->assertFalse($before['organisation']['done']);

        $roomsBefore = Room::query()->count();
        Room::factory()->create();
        $settings->permission_contact_hint = 'KBB, Tel. 123';
        $settings->business_name = 'Theater am Fluss';
        $settings->save();

        $after = collect($service->setupChecklist($admin))->keyBy('key');
        $this->assertTrue($after['rooms']['done']);
        $this->assertStringContainsString((string) ($roomsBefore + 1), $after['rooms']['detail']);
        $this->assertTrue($after['organisation']['done']);
        $this->assertTrue($after['permission_contact']['done']);
        $this->assertStringContainsString('KBB, Tel. 123', $after['permission_contact']['detail']);
    }

    #[Test]
    public function the_checklist_leaves_out_modules_that_are_switched_off(): void
    {
        app(ModuleSettingsService::class)->update('shift_plan', false);
        app(ModuleSettingsService::class)->update('projects', false);

        $keys = array_column(app(DashboardOnboardingService::class)->setupChecklist($this->admin()), 'key');

        $this->assertNotContains('crafts', $keys);
        $this->assertNotContains('project', $keys);
    }

    #[Test]
    public function only_admins_see_the_setup_and_only_new_people_see_first_steps(): void
    {
        $service = app(DashboardOnboardingService::class);
        $newPerson = User::factory()->create();
        $longTimeUser = User::factory()->create([
            'created_at' => now()->subDays(DashboardOnboardingService::FIRST_STEPS_DAYS + 1),
        ]);

        $this->assertNull($service->setupChecklist($newPerson));
        $this->assertNull($service->firstSteps($this->admin()));
        $this->assertNull($service->firstSteps($longTimeUser));
        $this->assertSame(
            ['profile', 'calendar', 'own_shifts', 'projects', 'tasks'],
            array_column($service->firstSteps($newPerson), 'key')
        );
    }

    #[Test]
    public function first_steps_follow_permissions_and_modules(): void
    {
        $service = app(DashboardOnboardingService::class);
        $planner = User::factory()->create();
        $planner->givePermissionTo(PermissionEnum::VIEW_SHIFT_PLAN->value);
        app(ModuleSettingsService::class)->update('tasks', false);

        $keys = array_column($service->firstSteps($planner), 'key');

        $this->assertContains('shift_plan', $keys);
        $this->assertNotContains('own_shifts', $keys);
        $this->assertNotContains('tasks', $keys);
    }

    #[Test]
    public function the_dashboard_ships_the_onboarding_data(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('onboarding.setupChecklist', null)
                ->has('onboarding.firstSteps.0.manual'));
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleEnum::ARTWORK_ADMIN->value);

        return $admin;
    }
}
