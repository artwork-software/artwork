<?php

namespace Tests\Feature\Authorization;

use App\Settings\EventSettings;
use Artwork\Core\Http\Middleware\HandleInertiaRequests;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Permission\Catalog\PermissionCatalog;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Gemeinsamer Lese-Zugang, z. B. ein Touch-Bildschirm an der Seitenbühne mit "Leserechte für alle Projekte" und
 * "Tagesbemerkungen sehen": keine Nutzer*innen-Übersicht, keine fremden Profile, kein Menüpunkt
 * "Terminüberprüfungen".
 */
final class ReadOnlyScreenAccountTest extends FeatureTestCase
{
    /** @var array<int, string> */
    private const SCREEN_PERMISSIONS = [
        PermissionEnum::PROJECT_VIEW->value,
        PermissionEnum::DAY_REMARKS_VIEW->value,
    ];

    /**
     * @return array<string, mixed>
     */
    private function sharedProps(): array
    {
        return app(HandleInertiaRequests::class)->share(Request::create('/dashboard', 'GET'));
    }

    private function canSeeEventVerifications(): bool
    {
        return value($this->sharedProps()['canSeeEventVerifications']);
    }

    /**
     * Die Menü-Tests laufen in einem Haus, das Raumanfragen nutzt (ein Raum ist nicht für alle fest buchbar);
     * ohne solche Räume und ohne Terminprüfung sieht niemand den Menüpunkt.
     */
    private function setDirectBooking(bool $enabled): void
    {
        $settings = app(EventSettings::class);
        $settings->always_direct_booking = $enabled;
        $settings->save();

        Room::factory()->create(['everyone_can_book' => false]);
    }

    #[Test]
    public function screen_account_cannot_open_the_staff_list(): void
    {
        $this->actingAsUserWith(self::SCREEN_PERMISSIONS);

        $this->get(route('users'))->assertForbidden();
    }

    #[Test]
    public function staff_list_opens_with_view_permission_or_a_personnel_permission(): void
    {
        foreach ([
            PermissionEnum::USERS_VIEW,
            PermissionEnum::MA_MANAGER,
            PermissionEnum::EXTERNAL_MANAGER,
            PermissionEnum::TEAM_UPDATE,
            PermissionEnum::CAN_VIEW_PRIVATE_USER_INFO,
        ] as $permission) {
            $this->actingAsUserWith([$permission->value]);

            $this->get(route('users'))->assertOk();
        }
    }

    #[Test]
    public function screen_account_opens_only_its_own_profile(): void
    {
        $screen = $this->actingAsUserWith(self::SCREEN_PERMISSIONS);
        $colleague = User::factory()->create();

        $this->get(route('user.edit.info', $screen))->assertOk();
        $this->get(route('user.edit.info', $colleague))->assertForbidden();
    }

    #[Test]
    public function foreign_profiles_open_with_staff_list_permission(): void
    {
        $this->actingAsUserWith([PermissionEnum::USERS_VIEW->value]);
        $colleague = User::factory()->create();

        $this->get(route('user.edit.info', $colleague))->assertOk();
    }

    #[Test]
    public function screen_account_does_not_see_event_verifications_menu(): void
    {
        $this->setDirectBooking(false);
        $this->actingAsUserWith(self::SCREEN_PERMISSIONS);

        $this->assertFalse($this->canSeeEventVerifications());
    }

    #[Test]
    public function event_verifications_menu_shows_for_people_who_may_request(): void
    {
        $this->setDirectBooking(false);

        $this->actingAsUserWith([PermissionEnum::EVENT_REQUEST->value]);
        $this->assertTrue($this->canSeeEventVerifications());

        $this->actingAsUserWith([PermissionEnum::CAN_EDIT_PLANNING_CALENDAR->value]);
        $this->assertTrue($this->canSeeEventVerifications());
    }

    #[Test]
    public function event_verifications_menu_shows_for_room_specific_requesters(): void
    {
        $this->setDirectBooking(false);
        $requester = $this->actingAsUserWith(self::SCREEN_PERMISSIONS);
        Room::factory()->create(['everyone_can_book' => false])
            ->users()->attach($requester->id, ['is_admin' => false, 'can_request' => true]);

        $this->assertTrue($this->canSeeEventVerifications());
    }

    #[Test]
    public function event_verifications_menu_stays_for_people_with_own_requests(): void
    {
        $this->setDirectBooking(false);
        $requester = $this->actingAsUserWith(self::SCREEN_PERMISSIONS);
        Event::factory()->create([
            'user_id' => $requester->id,
            'occupancy_option' => true,
            'room_id' => Room::factory()->create()->id,
        ]);

        $this->assertTrue($this->canSeeEventVerifications());
    }

    #[Test]
    public function event_verifications_menu_is_hidden_when_events_are_always_booked_directly(): void
    {
        $this->setDirectBooking(true);
        $this->actingAsUserWith([PermissionEnum::EVENT_REQUEST->value]);

        $this->assertFalse($this->canSeeEventVerifications());
    }

    #[Test]
    public function changed_room_rights_reset_the_cached_menu_flag(): void
    {
        $this->setDirectBooking(false);
        $requester = $this->actingAsUserWith(self::SCREEN_PERMISSIONS);
        $this->assertFalse($this->canSeeEventVerifications());
        $this->assertTrue(Cache::has("user:{$requester->id}:event_verifications_menu"));

        User::forgetCachedShareDataForIds([$requester->id]);

        $this->assertFalse(Cache::has("user:{$requester->id}:event_verifications_menu"));
    }

    #[Test]
    public function migration_keeps_the_staff_list_for_existing_people(): void
    {
        $existing = User::factory()->create();
        $this->assertFalse($existing->fresh()->can(PermissionEnum::USERS_VIEW->value));

        $migration = require database_path(
            'migrations/2026_12_04_133053_grant_users_view_permission_to_existing_users.php'
        );
        $migration->up();
        $migration->up();

        $this->assertTrue($existing->fresh()->can(PermissionEnum::USERS_VIEW->value));
    }

    #[Test]
    public function personnel_permissions_imply_the_staff_list_in_the_catalog(): void
    {
        $catalog = app(PermissionCatalog::class);

        foreach ([
            PermissionEnum::MA_MANAGER,
            PermissionEnum::EXTERNAL_MANAGER,
            PermissionEnum::TEAM_UPDATE,
            PermissionEnum::CAN_VIEW_PRIVATE_USER_INFO,
        ] as $permission) {
            $this->assertContains(
                PermissionEnum::USERS_VIEW->value,
                $catalog->expandWithImplied([$permission->value]),
                $permission->value . ' muss die Nutzer*innen-Übersicht enthalten'
            );
        }
    }
}
