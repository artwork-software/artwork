<?php

use Artwork\Modules\Permission\Catalog\PermissionDefinition;
use Artwork\Modules\Permission\Catalog\PermissionModuleDefinition;
use Artwork\Modules\Permission\Catalog\Persona;
use Artwork\Modules\Permission\Catalog\Requirement;
use Artwork\Modules\Permission\Enums\PermissionEnum;

$module = Requirement::module('room_assignment', 'Module "Calendar" enabled');
$planningModule = Requirement::module('planning_calendar', 'Module "Planning calendar" enabled');
$dayRemarksSetting = Requirement::setting('day_remarks_enabled', 'Calendar setting "Day remarks" enabled');
// "Termine immer direkt buchbar" (Einstellungen → Termine → Standardwerte): keine Raumanfragen, keine Verifizierung
$directBooking = Requirement::setting('event_direct_booking_only', 'Event setting "Events always bookable directly" enabled');

return new PermissionModuleDefinition(
    key: 'calendar',
    title: 'Calendar & events',
    icon: 'IconCalendarClock',
    navOrder: 20,
    moduleSetting: 'room_assignment',
    hint: 'Creating events requires one of the permissions to request, create or plan events, or a role as room '
        . 'admin or requester in the room. In rooms that can be booked by anyone, everyone who may create events '
        . 'books directly instead of sending a request.',
    settingHints: [
        'event_direct_booking_only' => 'The setting "Events always bookable directly" is active: there are no room '
            . 'requests and no event verification. Everyone who may create events books directly. Room-specific '
            . 'request settings and the permissions marked below have no effect until the setting is switched off. '
            . 'Creating planned events still requires "Plan directly in the planning calendar".',
    ],
    tiers: [
        new PermissionDefinition(
            name: PermissionEnum::EVENT_REQUEST,
            title: 'Request room occupancy',
            effect: 'Can request events in all rooms',
            unlocks: [
                'Button "+" in the calendar',
                'Event dialog in request mode',
            ],
            allows: [
                'Submit requests in all rooms',
                'Edit own events',
            ],
            requires: [$module],
            personas: [Persona::BASIS],
            note: 'Requests are not bound to a project. Own events stay editable because the person created them, '
                . 'not because of this permission.',
            supersededBy: $directBooking,
            supersededEffect: 'Creates events directly in all rooms (no request) – including bulk creation and series.',
        ),
        new PermissionDefinition(
            name: PermissionEnum::CREATE_EVENTS_WITHOUT_REQUEST,
            title: 'Plan events directly',
            effect: 'Can book events directly and answer requests',
            unlocks: [
                'Tab "Incoming requests" under "Event Verifications"',
                'Direct booking in the event dialog',
                'Bulk creation and event series',
                '"Decline event" and "Delete" in the menu of other people\'s events',
                '"Save timeline as preset"',
            ],
            allows: [
                'Book events in all rooms without request',
                'Edit, decline and delete other people\'s events',
                'Accept or decline room requests',
            ],
            requires: [$module],
            // Bewusst KEINE Implikation auf "Im Planungskalender fest planen": Kalender und Planungskalender
            // werden getrennt berechtigt (Entscheidung Jannik 09.09.2026).
            implies: [PermissionEnum::EVENT_REQUEST],
            personas: [Persona::DISPOSITION, Persona::PRODUCTION_LEAD],
            note: 'Room admins have the same rights within their own rooms without this permission. '
                . 'Direct booking of planned events requires "Plan directly in the planning calendar" separately.',
            supersededBy: $directBooking,
            supersededEffect: 'Direct booking and answering requests no longer depend on this permission. It still allows '
                . 'editing, declining and deleting other people\'s events, events without a room and "Save timeline as preset".',
        ),
    ],
    extras: [
        new PermissionDefinition(
            name: PermissionEnum::CAN_SEE_PLANNING_CALENDAR,
            title: 'View planning calendar',
            effect: 'Can see the planning calendar and planned events',
            unlocks: [
                'Menu "Planning Calendar"',
                'Switch "Show planned events" in the calendar settings',
            ],
            allows: [
                'See planned events in the planning calendar and in the calendar',
                'Read only',
            ],
            requires: [$planningModule],
            personas: [Persona::PRODUCTION_LEAD],
            note: 'Planned events are never room requests: creating them requires "Plan directly in the planning calendar". '
                . 'When the module "Planning calendar" is disabled, the planning calendar is closed for artwork admins as well.',
        ),
        new PermissionDefinition(
            name: PermissionEnum::CAN_EDIT_PLANNING_CALENDAR,
            title: 'Edit planned events',
            effect: 'Can edit, move, duplicate and delete planned events',
            unlocks: [
                'Action bar in the planning calendar',
                '"Convert to planned event" in the event menu',
                'Bulk creation of planned events',
            ],
            allows: [
                'Edit, move, duplicate and delete planned events',
                'Convert all events of a project to planning',
                'Request and withdraw the verification of all planned events',
            ],
            requires: [$planningModule, Requirement::permission(PermissionEnum::CAN_SEE_PLANNING_CALENDAR)],
            implies: [PermissionEnum::CAN_SEE_PLANNING_CALENDAR],
            personas: [Persona::DISPOSITION],
            note: 'Verifying planned events does not depend on this permission but on the verifier assignment of the event type.',
        ),
        new PermissionDefinition(
            name: PermissionEnum::CAN_PLAN_FIXED_IN_PLANNING_CALENDAR,
            title: 'Plan directly in the planning calendar',
            effect: 'Can create planned events in all rooms',
            unlocks: ['Button "Save" in the planned event dialog'],
            allows: [
                'Only when creating – editing existing planned events needs "Edit planned events"',
                'Request and withdraw the verification of own planned events',
            ],
            requires: [$planningModule, Requirement::permission(PermissionEnum::CAN_SEE_PLANNING_CALENDAR)],
            personas: [Persona::DISPOSITION],
            note: 'Planned events are never room requests. Independent of "Plan events directly": calendar and '
                . 'planning calendar are permitted separately. Room admins create planned events in their own rooms without this permission. '
                . 'Also applies when "Events always bookable directly" is enabled.',
        ),
        new PermissionDefinition(
            name: PermissionEnum::CAN_EDIT_EVENT_BASICS,
            title: 'Change name, type and time of events',
            effect: 'Can change the name, the event type and the time of day of all events',
            unlocks: ['Event dialog of other people\'s events with the fields name, event type and time'],
            allows: [
                'Change event name, event type and start and end time',
                'Not the date, room, project, status, description, properties or series',
                'No moving, duplicating, declining or deleting',
            ],
            requires: [$module],
            personas: [Persona::DISPOSITION],
            note: 'Smaller permission below "Plan events directly" for small adjustments to events that are already '
                . 'planned. Name, event type and time of day apply directly, without a room request, also for events '
                . 'you may edit anyway. Another day or another room is still requested. Planned events additionally '
                . 'need "View planning calendar".',
        ),
        new PermissionDefinition(
            name: PermissionEnum::DAY_REMARKS_VIEW,
            title: 'View day remarks',
            effect: 'Can see the day remarks',
            unlocks: [
                'Column "Day remarks" in calendar, planning calendar and duty roster',
                'Option "Day remarks" in the PDF export',
            ],
            allows: ['Read only'],
            requires: [$dayRemarksSetting],
            personas: [Persona::BASIS],
            defaultChecked: true,
        ),
        new PermissionDefinition(
            name: PermissionEnum::DAY_REMARKS_EDIT,
            title: 'Edit day remarks',
            effect: 'Can create, edit and delete day remarks',
            unlocks: ['Edit mode in the column "Day remarks"'],
            allows: ['Create, change and delete day remarks (one remark per day)'],
            requires: [$dayRemarksSetting],
            implies: [PermissionEnum::DAY_REMARKS_VIEW],
            personas: [Persona::DISPOSITION],
        ),
    ],
);
