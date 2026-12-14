<?php

namespace Tests\Feature\Modules\Event;

use App\Settings\EventSettings;
use Artwork\Core\Http\Middleware\HandleInertiaRequests;
use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Models\EventVerification;
use Artwork\Modules\Event\Services\IncomingRequestService;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Menüpunkt "Terminüberprüfungen": erscheint nur, wenn das Haus Raumanfragen (ein Raum ist nicht für alle fest
 * buchbar) oder Terminprüfungen (eine Terminart hat einen Überprüfungsmodus) nutzt und die Person daran beteiligt
 * ist, oder wenn schon Vorgänge vorliegen.
 */
final class EventVerificationsMenuVisibilityTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $settings = app(EventSettings::class);
        $settings->always_direct_booking = false;
        $settings->save();
    }

    /**
     * Stellt das Haus so ein, dass genau die genannten Quellen genutzt werden.
     */
    private function houseUses(bool $roomRequests, bool $verifications): void
    {
        Room::query()->update(['everyone_can_book' => true]);
        EventType::query()->update(['verification_mode' => 'none']);
        if ($roomRequests) {
            Room::factory()->create(['everyone_can_book' => false]);
        }
        if ($verifications) {
            EventType::factory()->create(['verification_mode' => 'any']);
        }
        IncomingRequestService::forgetSourcesInUse();
    }

    private function menuIsVisibleFor(User $user): bool
    {
        User::forgetCachedShareDataForIds([$user->id]);

        return value(
            app(HandleInertiaRequests::class)->share(Request::create('/dashboard', 'GET'))['canSeeEventVerifications']
        );
    }

    #[Test]
    public function nobody_sees_the_menu_when_all_rooms_are_free_and_no_event_type_is_verified(): void
    {
        $this->houseUses(roomRequests: false, verifications: false);

        $requester = $this->actingAsUserWith([
            PermissionEnum::EVENT_REQUEST->value,
            PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value,
            PermissionEnum::CAN_EDIT_PLANNING_CALENDAR->value,
        ]);
        $this->assertFalse($this->menuIsVisibleFor($requester));

        $admin = $this->actingAsAdmin();
        $this->assertFalse($this->menuIsVisibleFor($admin));
    }

    #[Test]
    public function requesters_see_the_menu_as_soon_as_one_room_needs_a_request(): void
    {
        $this->houseUses(roomRequests: true, verifications: false);

        $requester = $this->actingAsUserWith([PermissionEnum::EVENT_REQUEST->value]);
        $this->assertTrue($this->menuIsVisibleFor($requester));

        $admin = $this->actingAsAdmin();
        $this->assertTrue($this->menuIsVisibleFor($admin));
    }

    #[Test]
    public function requesters_without_planning_rights_do_not_see_the_menu_when_only_verifications_are_in_use(): void
    {
        $this->houseUses(roomRequests: false, verifications: true);

        $requester = $this->actingAsUserWith([
            PermissionEnum::EVENT_REQUEST->value,
            PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value,
        ]);

        $this->assertFalse($this->menuIsVisibleFor($requester));
    }

    #[Test]
    public function planners_verifiers_and_admins_see_the_menu_when_verifications_are_in_use(): void
    {
        $this->houseUses(roomRequests: false, verifications: true);

        $planner = $this->actingAsUserWith([PermissionEnum::CAN_EDIT_PLANNING_CALENDAR->value]);
        $this->assertTrue($this->menuIsVisibleFor($planner));

        $verifier = $this->actingAsUserWith([]);
        $this->assertFalse($this->menuIsVisibleFor($verifier));
        EventType::factory()->create(['verification_mode' => 'all'])->verifiers()->sync([$verifier->id]);
        $this->assertTrue($this->menuIsVisibleFor($verifier));

        $specificVerifier = $this->actingAsUserWith([]);
        EventType::factory()->create([
            'verification_mode' => 'specific',
            'specific_verifier_id' => $specificVerifier->id,
        ]);
        $this->assertTrue($this->menuIsVisibleFor($specificVerifier));

        $admin = $this->actingAsAdmin();
        $this->assertTrue($this->menuIsVisibleFor($admin));
    }

    #[Test]
    public function a_verifier_of_an_event_type_without_verification_does_not_see_the_menu(): void
    {
        $this->houseUses(roomRequests: false, verifications: true);
        $formerVerifier = $this->actingAsUserWith([]);
        EventType::factory()->create(['verification_mode' => 'none'])->verifiers()->sync([$formerVerifier->id]);

        $this->assertFalse($this->menuIsVisibleFor($formerVerifier));
    }

    #[Test]
    public function room_admins_and_room_requesters_count_only_for_rooms_that_need_a_request(): void
    {
        $this->houseUses(roomRequests: true, verifications: false);
        $freeRoom = Room::factory()->create(['everyone_can_book' => true]);
        $restrictedRoom = Room::factory()->create(['everyone_can_book' => false]);

        $roomAdmin = $this->actingAsUserWith([]);
        $freeRoom->users()->attach($roomAdmin->id, ['is_admin' => true, 'can_request' => false]);
        $this->assertFalse($this->menuIsVisibleFor($roomAdmin));
        $restrictedRoom->users()->attach($roomAdmin->id, ['is_admin' => true, 'can_request' => false]);
        $this->assertTrue($this->menuIsVisibleFor($roomAdmin));

        $roomRequester = $this->actingAsUserWith([]);
        $freeRoom->users()->attach($roomRequester->id, ['is_admin' => false, 'can_request' => true]);
        $this->assertFalse($this->menuIsVisibleFor($roomRequester));
        $restrictedRoom->users()->attach($roomRequester->id, ['is_admin' => false, 'can_request' => true]);
        $this->assertTrue($this->menuIsVisibleFor($roomRequester));
    }

    #[Test]
    public function open_items_keep_the_menu_after_the_house_stops_using_requests(): void
    {
        $requester = $this->actingAsUserWith([]);
        $ownRequest = Event::factory()->create([
            'user_id' => $requester->id,
            'occupancy_option' => true,
            'room_id' => Room::factory()->create()->id,
        ]);
        $this->houseUses(roomRequests: false, verifications: false);

        $this->assertTrue($this->menuIsVisibleFor($requester));

        // Eingehende Raumanfrage für alle, die Anfragen beantworten
        $admin = $this->actingAsAdmin();
        $this->assertTrue($this->menuIsVisibleFor($admin));

        $ownRequest->update(['occupancy_option' => false]);
        $this->assertFalse($this->menuIsVisibleFor($admin));
        $this->actingAs($requester);
        $this->assertFalse($this->menuIsVisibleFor($requester));
    }

    #[Test]
    public function a_pending_verification_keeps_the_menu_for_verifier_and_requester(): void
    {
        $requester = User::factory()->create();
        $verifier = User::factory()->create();
        $bystander = User::factory()->create();
        $event = Event::factory()->create(['user_id' => $requester->id, 'is_planning' => true]);
        $verification = EventVerification::create([
            'uuid' => (string) Str::uuid(),
            'event_id' => $event->id,
            'verifier_id' => $verifier->id,
            'verifier_type' => User::class,
            'status' => 'pending',
            'request_user_id' => $requester->id,
        ]);
        $this->houseUses(roomRequests: false, verifications: false);

        foreach ([[$requester, true], [$verifier, true], [$bystander, false]] as [$person, $expected]) {
            $this->actingAs($person);
            $this->assertSame($expected, $this->menuIsVisibleFor($person));
        }

        $verification->update(['status' => 'approved']);
        $this->actingAs($verifier);
        $this->assertFalse($this->menuIsVisibleFor($verifier));
    }

    #[Test]
    public function saving_a_room_or_an_event_type_refreshes_the_cached_sources(): void
    {
        $this->houseUses(roomRequests: false, verifications: false);
        $service = app(IncomingRequestService::class);
        $this->assertSame(['room_requests' => false, 'verifications' => false], $service->sourcesInUse());

        $room = Room::factory()->create(['everyone_can_book' => true]);
        $room->update(['everyone_can_book' => false]);
        $this->assertTrue($service->sourcesInUse()['room_requests']);

        $eventType = EventType::factory()->create(['verification_mode' => 'none']);
        $eventType->update(['verification_mode' => 'any']);
        $this->assertTrue($service->sourcesInUse()['verifications']);

        $room->delete();
        $eventType->delete();
        $this->assertSame(['room_requests' => false, 'verifications' => false], $service->sourcesInUse());
    }

    #[Test]
    public function the_menu_stays_hidden_when_events_are_always_booked_directly(): void
    {
        $this->houseUses(roomRequests: true, verifications: true);
        $settings = app(EventSettings::class);
        $settings->always_direct_booking = true;
        $settings->save();

        $admin = $this->actingAsAdmin();

        $this->assertFalse($this->menuIsVisibleFor($admin));
    }
}
