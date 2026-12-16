<?php

namespace Artwork\Modules\Onboarding\Services;

use Artwork\Modules\Area\Models\Area;
use Artwork\Modules\Craft\Models\Craft;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\ModuleSettings\Services\ModuleSettingsService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Einstieg auf dem Dashboard:
 *
 * - Admins sehen die Einrichtung des Hauses als Checkliste mit Live-Status (Räume, Termintypen,
 *   Gewerke, Personen …), jeweils mit Sprung auf die Seite und ins Handbuch.
 * - Neue Personen sehen in den ersten Wochen ihre ersten Schritte, passend zu Modulen und Rechten.
 *
 * Alle Texte sind bereits übersetzt; `manual` ist der Seitenpfad im Handbuch (manualLinks.js).
 */
class DashboardOnboardingService
{
    /** So lange nach dem Anlegen des Kontos erscheinen die ersten Schritte. */
    public const FIRST_STEPS_DAYS = 60;

    /** Platzhalter aus der Erstinstallation: zählt nicht als eigener Name des Hauses. */
    private const PLACEHOLDER_ORGANISATION_NAMES = ['Unsere Organisation', 'Our Organization'];

    public function __construct(
        private readonly GeneralSettings $generalSettings,
        private readonly ModuleSettingsService $moduleSettingsService,
    ) {
    }

    /**
     * @return array<int, array{
     *     key: string, title: string, detail: string, done: bool, optional: bool,
     *     href: string|null, actionLabel: string, manual: string
     * }>|null null, wenn die Person das Haus nicht einrichtet
     */
    public function setupChecklist(User $user): ?array
    {
        if (!$user->hasRole(RoleEnum::ARTWORK_ADMIN->value)) {
            return null;
        }

        $areas = Area::query()->count();
        $rooms = Room::query()->count();
        $eventTypes = EventType::query()->count();
        $people = User::query()->count();
        $organisation = trim($this->generalSettings->business_name);
        if (in_array($organisation, self::PLACEHOLDER_ORGANISATION_NAMES, true)) {
            $organisation = '';
        }
        $contact = trim($this->generalSettings->permission_contact_hint);

        $items = [
            [
                'key' => 'organisation',
                'title' => __('Name your house'),
                'detail' => $organisation !== ''
                    ? __('Shown in emails and on the login page as ":name".', ['name' => $organisation])
                    : __('The name of your organisation appears in emails and on the login page.'),
                'done' => $organisation !== '',
                'optional' => false,
                'href' => $this->url('tool.communication-and-legal'),
                'actionLabel' => __('Communication & Legal'),
                'manual' => 'system/tool-settings',
            ],
            [
                'key' => 'rooms',
                'title' => __('Create areas and rooms'),
                'detail' => $rooms > 0
                    ? __(':areas areas and :rooms rooms exist.', ['areas' => $areas, 'rooms' => $rooms])
                    : __('Events are planned in rooms. Without a room the calendar stays empty.'),
                'done' => $rooms > 0,
                'optional' => false,
                'href' => $this->url('areas.management'),
                'actionLabel' => __('Room management'),
                'manual' => 'calendar/rooms-and-access',
            ],
            [
                'key' => 'event_types',
                'title' => __('Check the event types'),
                'detail' => $eventTypes > 1
                    ? __(':count event types exist.', ['count' => $eventTypes])
                    : __('Event types such as rehearsal or performance give every event its colour and rules.'),
                'done' => $eventTypes > 1,
                'optional' => false,
                'href' => $this->url('event_types.management'),
                'actionLabel' => __('Event types'),
                'manual' => 'calendar/event-settings',
            ],
        ];

        if ($this->moduleSettingsService->isModuleVisible('shift_plan')) {
            $crafts = Craft::query()->count();
            $items[] = [
                'key' => 'crafts',
                'title' => __('Create crafts and functions'),
                'detail' => $crafts > 0
                    ? __(':count crafts exist.', ['count' => $crafts])
                    : __('Shifts are planned per craft. Without a craft nobody can be scheduled.'),
                'done' => $crafts > 0,
                'optional' => false,
                'href' => $this->url('shift.settings'),
                'actionLabel' => __('Shift settings'),
                'manual' => 'start/setup-shift-planning',
            ];
        }

        $items[] = [
            'key' => 'people',
            'title' => __('Invite your colleagues'),
            'detail' => $people > 1
                ? __(':count people have an account.', ['count' => $people])
                : __('So far only you have an account. Invitations assign permissions right away.'),
            'done' => $people > 1,
            'optional' => false,
            'href' => $this->url('users'),
            'actionLabel' => __('Users'),
            'manual' => 'users/roles-and-permissions',
        ];

        if ($this->moduleSettingsService->isModuleVisible('projects')) {
            $projects = Project::query()->count();
            $items[] = [
                'key' => 'project',
                'title' => __('Create the first project'),
                'detail' => $projects > 0
                    ? __(':count projects exist.', ['count' => $projects])
                    : __('A project bundles events, team, budget and documents of a production.'),
                'done' => $projects > 0,
                'optional' => false,
                'href' => $this->url('projects'),
                'actionLabel' => __('Projects'),
                'manual' => 'projects',
            ];
        }

        $items[] = [
            'key' => 'permission_contact',
            'title' => __('Say who grants permissions'),
            'detail' => $contact !== ''
                ? __('Refusals name this contact: :contact', ['contact' => $contact])
                : __('Whenever artwork refuses an action, it can name your contact for permissions.'),
            'done' => $contact !== '',
            'optional' => true,
            'href' => $this->url('tool.communication-and-legal'),
            'actionLabel' => __('Communication & Legal'),
            'manual' => 'users/roles-and-permissions',
        ];

        return $items;
    }

    /**
     * @return array<int, array{
     *     key: string, title: string, detail: string, href: string|null, actionLabel: string, manual: string
     * }>|null null für Admins (sie sehen die Einrichtung) und für Konten, die älter als FIRST_STEPS_DAYS sind
     */
    public function firstSteps(User $user): ?array
    {
        if ($user->hasRole(RoleEnum::ARTWORK_ADMIN->value)) {
            return null;
        }
        if ($user->created_at === null || $user->created_at->lt(now()->subDays(self::FIRST_STEPS_DAYS))) {
            return null;
        }

        $steps = [[
            'key' => 'profile',
            'title' => __('Check your profile'),
            'detail' => __('Set your language, your photo and how artwork notifies you.'),
            'href' => Route::has('user.edit.info') ? route('user.edit.info', $user) : null,
            'actionLabel' => __('My profile'),
            'manual' => 'start/getting-started',
        ]];

        if ($this->moduleSettingsService->isModuleVisible('room_assignment')) {
            $steps[] = [
                'key' => 'calendar',
                'title' => __('Find your way around the calendar'),
                'detail' => __('All events of the house per room. Views and filters are saved for you personally.'),
                'href' => $this->url('events'),
                'actionLabel' => __('Calendar'),
                'manual' => 'calendar',
            ];
        }

        if ($this->moduleSettingsService->isModuleVisible('shift_plan')) {
            // Den eigenen Einsatzplan öffnet nur, wer das Recht dazu hat (UserPolicy::viewOperationPlan)
            $canOpenOwnPlan = Route::has('user.edit.shiftplan') && $user->can('viewOperationPlan', $user);
            $steps[] = $user->can(PermissionEnum::VIEW_SHIFT_PLAN->value)
                ? [
                    'key' => 'shift_plan',
                    'title' => __('Open the shift plan'),
                    'detail' => __('Who works when and where. Your own shifts also appear here on the dashboard.'),
                    'href' => $this->url('shifts.plan'),
                    'actionLabel' => __('Shift plan'),
                    'manual' => 'shift-plan',
                ]
                : [
                    'key' => 'own_shifts',
                    'title' => __('See your own shifts'),
                    'detail' => $canOpenOwnPlan
                        ? __('Your shifts appear here on the dashboard and in your personal operational plan.')
                        : __(
                            'Your shifts of the day appear here on the dashboard, including time, room and colleagues.'
                        ),
                    'href' => $canOpenOwnPlan ? route('user.edit.shiftplan', $user) : null,
                    'actionLabel' => __('My operational plan'),
                    'manual' => 'start/roles/staff',
                ];
        }

        if ($this->moduleSettingsService->isModuleVisible('projects')) {
            $steps[] = [
                'key' => 'projects',
                'title' => __('Look at your projects'),
                'detail' => __(
                    'You can open the projects whose team you belong to. Everything about a production is there.'
                ),
                'href' => $this->url('projects'),
                'actionLabel' => __('Projects'),
                'manual' => 'projects',
            ];
        }

        if ($this->moduleSettingsService->isModuleVisible('tasks')) {
            $steps[] = [
                'key' => 'tasks',
                'title' => __('Keep an eye on your tasks'),
                'detail' => __('To-dos assigned to you, with deadline and project.'),
                'href' => $this->url('tasks.own'),
                'actionLabel' => __('Tasks'),
                'manual' => 'todos',
            ];
        }

        return $steps;
    }

    private function url(string $routeName): ?string
    {
        return Route::has($routeName) ? route($routeName) : null;
    }
}
