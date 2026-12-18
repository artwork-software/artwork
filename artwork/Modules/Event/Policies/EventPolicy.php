<?php

namespace Artwork\Modules\Event\Policies;

use Artwork\Modules\Event\Models\Event;
use Artwork\Modules\Event\Services\EventSettingsService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class EventPolicy
{
    use HandlesAuthorization;

    public function __construct(private readonly EventSettingsService $eventSettingsService)
    {
    }

    public function create(User $user, ?Room $room = null): bool
    {
        if (
            $user->can(PermissionEnum::EVENT_REQUEST->value) ||
            $user->can(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value) ||
            // "Planungskalender einsehen" erlaubt nur das Sehen (Entscheidung 14.10.2026) – geplante Termine anlegen
            // regelt "Im Planungskalender fest planen"
            $user->can(PermissionEnum::CAN_EDIT_PLANNING_CALENDAR->value) ||
            $user->can(PermissionEnum::CAN_PLAN_FIXED_IN_PLANNING_CALENDAR->value)
        ) {
            return true;
        }

        // Fallback: room-specific permissions (room admin or requestable-by).
        // Callers should pass the room explicitly; the request()-lookup remains
        // for legacy web call sites that authorize without arguments.
        if ($room === null && ($roomId = request()->get('roomId'))) {
            $room = Room::find($roomId);
        }

        if ($room !== null) {
            return $room->isAdministeredBy($user) || $room->isRequestableBy($user);
        }

        return false;
    }

    /**
     * Wer den Kalender sehen darf, darf jeden Termin lesen; ein Projekt-Sichtrecht wird nicht verlangt,
     * auch bei privatem Projekt. Nur Planungstermine (is_planning) liegen hinter dem Planungskalender-Recht.
     */
    public function view(User $user, Event $event): bool
    {
        if (!$event->is_planning) {
            return true;
        }

        return $this->viewPlanning($user);
    }

    /**
     * Planungstermine (Planungskalender, Termin-Listen, Exporte) nur mit Planungskalender-Recht.
     */
    public function viewPlanning(User $user): bool
    {
        return $user->canAny([
            PermissionEnum::CAN_SEE_PLANNING_CALENDAR->value,
            PermissionEnum::CAN_EDIT_PLANNING_CALENDAR->value,
        ]);
    }

    /**
     * Ob der User in diesem Raum direkt buchen (asOption=false) bzw. eine
     * Belegung anfragen (asOption=true) darf — von EventController::storeEvent
     * und der App-API gemeinsam genutzt; Admins via Gate::before.
     */
    public function book(User $user, Room $room, bool $asOption = false, bool $inPlanning = false): bool
    {
        // Raumadmin direkt oder über ein Team
        $isRoomAdmin = $room->isAdministeredBy($user);
        $hasGlobalCreate = $user->can(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value);

        // Geplante Termine kennen keine Raumanfrage (Entscheidung 13.10.2026): sie werden immer direkt
        // angelegt, und zwar NUR über "Im Planungskalender fest planen" (getrennt von "Termine fest planen").
        // Gilt auch bei "Termine immer direkt buchbar" (Entscheidung 14.10.2026): vorher legte dort jede Person mit
        // "Planungskalender einsehen" geplante Termine an.
        if ($inPlanning) {
            return !$asOption
                && (
                    $user->can(PermissionEnum::CAN_PLAN_FIXED_IN_PLANNING_CALENDAR->value)
                    || $isRoomAdmin
                    || $room->everyone_can_book
                );
        }

        // "Termine immer direkt buchbar": keine Raumanfragen – wer anlegen darf (create), bucht direkt.
        if ($this->eventSettingsService->alwaysDirectBooking()) {
            return true;
        }

        if (!$asOption) {
            return $hasGlobalCreate || $isRoomAdmin || $room->everyone_can_book;
        }

        return $hasGlobalCreate
            || $user->can(PermissionEnum::EVENT_REQUEST->value)
            || $isRoomAdmin
            || $room->isRequestableBy($user)
            || $room->everyone_can_book;
    }

    /**
     * Ob der User einen Termin ohne Raum anlegen darf; Kalender und Planungskalender sind getrennt
     * berechtigt. Admins via Gate::before.
     */
    public function bookWithoutRoom(User $user, bool $inPlanning = false): bool
    {
        return $inPlanning
            ? $user->can(PermissionEnum::CAN_PLAN_FIXED_IN_PLANNING_CALENDAR->value)
            : $user->can(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value);
    }

    public function update(User $user, Event $event): bool
    {
        // "Projektleitung sein" (management projects) gab hier bisher systemweites Bearbeiten aller Termine —
        // Widerspruch zur Beschreibung. Jetzt: Schreibrecht im Projekt des Termins (Konzept Nutzerrechte 6.2 A).
        // "Geplante Termine bearbeiten" gilt wie bei delete/declineEvent nur für geplante Termine (Katalog) –
        // vorher erlaubte es das Bearbeiten ALLER Termine.
        return $this->canWriteProjectOf($user, $event) ||
            ($event->is_planning && $user->can(PermissionEnum::CAN_EDIT_PLANNING_CALENDAR->value)) ||
            $user->can(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value) ||
            ($event->room?->isAdministeredBy($user) ?? false) ||
            $event->creator?->id === $user->id;
    }

    /**
     * Kleine Anpassungen ohne volles Bearbeiten-Recht: nur Terminname, Termintyp und Uhrzeit (nicht das Datum).
     * Der Controller verwirft in diesem Fall alle übrigen Felder (EventUpdateRequest::restrictToBasics).
     */
    public function updateBasics(User $user, Event $event): bool
    {
        if ($this->update($user, $event)) {
            return true;
        }

        return $user->can(PermissionEnum::CAN_EDIT_EVENT_BASICS->value) && $this->view($user, $event);
    }

    public function answerRoomRequest(User $user, Event $event): bool
    {
        // Geplante Termine sind nie Raumanfragen – sie werden über die Verifizierung bestätigt.
        if (!$event->occupancy_option || $event->room_id === null || $event->is_planning) {
            return false;
        }

        return $user->can(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value) ||
            ($event->room?->isAdministeredBy($user) ?? false) ||
            ($event->room?->user_id === $user->id && !$event->room->hasAnyAdmin());
    }

    // "Termin absagen": entfernt den Termin aus dem Raum. Gilt anders als
    // answerRoomRequest auch für bereits bestätigte Belegungen, nicht nur
    // für offene Raumanfragen (occupancy_option).
    public function declineEvent(User $user, Event $event): bool
    {
        if ($event->room_id === null) {
            return false;
        }

        return $user->can(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value) ||
            ($event->is_planning && $user->can(PermissionEnum::CAN_EDIT_PLANNING_CALENDAR->value)) ||
            $event->creator?->id === $user->id ||
            ($event->room?->isAdministeredBy($user) ?? false) ||
            ($event->room?->user_id === $user->id && !$event->room->hasAnyAdmin());
    }

    /**
     * Schreibrecht am Termin ODER Dienstplanung: die Zeitleiste wird im Schichten-Tab auch von
     * Planer:innen ohne Projekt-Schreibrecht gepflegt.
     */
    public function editTimeline(User $user, Event $event): bool
    {
        return $user->can(PermissionEnum::SHIFT_PLANNER->value) || $this->update($user, $event);
    }

    public function delete(User $user, Event $event): bool
    {
        return $this->canWriteProjectOf($user, $event) ||
            $user->can(PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST->value) ||
            ($event->is_planning && $user->can(PermissionEnum::CAN_EDIT_PLANNING_CALENDAR->value)) ||
            ($event->room?->isAdministeredBy($user) ?? false) ||
            $event->creator?->id === $user->id;
    }

    private function canWriteProjectOf(User $user, Event $event): bool
    {
        $project = $event->project;

        return $project !== null && $user->can('update', $project);
    }
}
