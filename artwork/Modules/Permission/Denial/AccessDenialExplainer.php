<?php

namespace Artwork\Modules\Permission\Denial;

use Artwork\Core\Localization\SupportedLocales;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\ModuleSettings\Exceptions\ModuleDisabledException;
use Artwork\Modules\Permission\Catalog\PermissionCatalog;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\App;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Macht aus einer 403-Ablehnung eine Erklärung für die Person: fehlendes Recht (aus dem
 * Rechte-Katalog), abgeschaltetes Modul oder die Meldung, die der Code selbst mitgegeben hat,
 * dazu der Ansprechweg des Hauses. Genutzt vom Exception-Handler für Fehlerseite, Toast und JSON.
 */
class AccessDenialExplainer
{
    /** Meldungen ohne Aussage (Framework-Standard), die nicht als Grund angezeigt werden. */
    private const EMPTY_MESSAGES = [
        '',
        'This action is unauthorized.',
        'Forbidden',
        'Unauthorized',
        'User does not have the right permissions.',
        'User does not have the right roles.',
        'User does not have any of the necessary access rights.',
        'User is not logged in.',
    ];

    /** Modul-Schalter => Anzeigename (Übersetzungsschlüssel, wie im Hauptmenü). */
    private const MODULE_LABELS = [
        'projects' => 'Projects',
        'room_assignment' => 'Calendar',
        'shift_plan' => 'Shift plan',
        'inventory' => 'Inventory',
        'tasks' => 'To-dos',
        'sources_of_funding' => 'Sources of funding',
        'users' => 'Users',
        'contracts' => 'Documents & contracts',
        'crm' => 'CRM',
        'planning_calendar' => 'Planning Calendar',
        'business_intelligence' => 'Business Intelligence',
    ];

    /** Policy-Fähigkeit => Tätigkeit (Übersetzungsschlüssel). */
    private const ACTION_LABELS = [
        'view' => 'Viewing',
        'viewAny' => 'Viewing',
        'create' => 'Creating',
        'update' => 'Editing',
        'delete' => 'Deleting',
        'forceDelete' => 'Deleting',
        'restore' => 'Restoring',
    ];

    /** Model-Kurzname => Bezeichnung (Übersetzungsschlüssel). */
    private const SUBJECT_LABELS = [
        'Project' => 'Project',
        'Event' => 'Event',
        'Room' => 'Room',
        'Area' => 'Area',
        'Shift' => 'Shift',
        'User' => 'User',
        'Freelancer' => 'Freelancer',
        'ServiceProvider' => 'Service provider',
        'Department' => 'Team',
        'MoneySource' => 'Source of funding',
        'Contract' => 'Contract',
        'Task' => 'Task',
        'Checklist' => 'Checklist',
        'InventoryArticle' => 'Article',
        'Craft' => 'Craft',
        'GeneralSettings' => 'Tool settings',
        'ModuleSettings' => 'Module visibility',
    ];

    private const MAX_PERMISSIONS = 3;

    public function __construct(
        private readonly PermissionCatalog $catalog,
        private readonly DeniedAbilityRecorder $recorder,
        private readonly GeneralSettings $generalSettings,
    ) {
    }

    public function isAccessDenial(Throwable $e): bool
    {
        return $e instanceof AuthorizationException
            || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 403);
    }

    public function explain(Throwable $e, ?User $user): AccessDenial
    {
        $this->useLocaleOf($user);
        $contact = $this->contactLine($user);

        if ($e instanceof ModuleDisabledException) {
            return new AccessDenial(
                AccessDenial::REASON_MODULE,
                __('The module ":module" is switched off for this house.', [
                    'module' => __(self::MODULE_LABELS[$e->moduleSetting] ?? $e->moduleSetting),
                ]),
                detail: __('Admins switch modules on under System > Tool settings > Module visibility.'),
                contact: $contact,
            );
        }

        if ($e instanceof UnauthorizedException) {
            $required = $this->describe($this->missing($e->getRequiredPermissions(), $user));
            if ($required !== []) {
                return $this->forPermissions($required, $contact);
            }
        }

        $stated = trim($e->getMessage());
        if (!in_array($stated, self::EMPTY_MESSAGES, true)) {
            return new AccessDenial(AccessDenial::REASON_STATED, __($stated), contact: $contact);
        }

        $last = $e instanceof AuthorizationException ? $this->recorder->last() : null;
        if ($last !== null && $this->catalog->definition($last['ability']) !== null) {
            return $this->forPermissions($this->describe([$last['ability']]), $contact);
        }

        $checked = $this->describe($this->missing($this->recorder->abilities(), $user));
        $detail = match (count($checked)) {
            0 => null,
            1 => __('The permission ":permission" was checked for this and you do not have it.', [
                'permission' => $checked[0]['title'],
            ]),
            default => __('Permissions checked for this that you do not have: :permissions.', [
                'permissions' => $this->quotedTitles($checked),
            ]),
        };

        if ($last !== null && $last['subject'] !== null) {
            return new AccessDenial(
                AccessDenial::REASON_OBJECT,
                $this->objectHeadline($last['ability'], $last['subject']),
                $checked,
                $detail,
                $contact,
            );
        }

        return new AccessDenial(
            AccessDenial::REASON_UNKNOWN,
            __('You are not allowed to perform this action.'),
            $checked,
            $detail,
            $contact,
        );
    }

    /**
     * @param array<int, array{name: string, title: string, effect: string}> $permissions
     */
    private function forPermissions(array $permissions, ?string $contact): AccessDenial
    {
        $headline = count($permissions) === 1
            ? __('You are missing the permission ":permission".', ['permission' => $permissions[0]['title']])
            : __('You are missing one of these permissions: :permissions.', [
                'permissions' => $this->quotedTitles($permissions),
            ]);

        return new AccessDenial(AccessDenial::REASON_PERMISSION, $headline, $permissions, contact: $contact);
    }

    /**
     * @param class-string $subject
     */
    private function objectHeadline(string $ability, string $subject): string
    {
        $subjectLabel = self::SUBJECT_LABELS[class_basename($subject)] ?? null;
        $actionLabel = self::ACTION_LABELS[$ability] ?? null;

        if ($subjectLabel === null) {
            return $actionLabel === null
                ? __('This action is not enabled for you.')
                : __(':action is not enabled for you here.', ['action' => __($actionLabel)]);
        }

        return $actionLabel === null
            ? __(':subject: this action is not enabled for you.', ['subject' => __($subjectLabel)])
            : __(':subject: :action is not enabled for you.', [
                'subject' => __($subjectLabel),
                'action' => __($actionLabel),
            ]);
    }

    /**
     * Rechte aus dem Katalog, die der Person tatsächlich fehlen (jüngste Prüfung zuerst).
     *
     * @param iterable<int, string> $abilities
     * @return string[]
     */
    private function missing(iterable $abilities, ?User $user): array
    {
        $names = [];
        foreach ($abilities as $ability) {
            if ($this->catalog->definition($ability) === null) {
                continue;
            }
            if ($user !== null && $user->checkPermissionTo($ability)) {
                continue;
            }
            $names[$ability] = $ability;
        }

        return array_slice(array_reverse(array_values($names)), 0, self::MAX_PERMISSIONS);
    }

    /**
     * @param string[] $names
     * @return array<int, array{name: string, title: string, effect: string}>
     */
    private function describe(array $names): array
    {
        $described = [];
        foreach ($names as $name) {
            $definition = $this->catalog->definition($name);
            if ($definition === null || $definition->hidden) {
                continue;
            }
            $described[] = [
                'name' => $name,
                'title' => __($definition->title),
                'effect' => __($definition->effect),
            ];
        }

        return $described;
    }

    /**
     * @param array<int, array{name: string, title: string, effect: string}> $permissions
     */
    private function quotedTitles(array $permissions): string
    {
        return implode(', ', array_map(
            static fn (array $permission): string => __('":name"', ['name' => $permission['title']]),
            $permissions
        ));
    }

    /** Ansprechweg: Text des Hauses aus den Tooleinstellungen, sonst der allgemeine Hinweis auf Admins. */
    private function contactLine(?User $user): ?string
    {
        if ($user !== null && $user->hasRole(RoleEnum::ARTWORK_ADMIN->value)) {
            return null;
        }

        $configured = trim($this->generalSettings->permission_contact_hint);

        return $configured !== ''
            ? __('Contact for permissions: :contact', ['contact' => $configured])
            : __('Please ask a person with admin rights.');
    }

    /**
     * Lehnt eine Middleware vor der Sprachwahl ab (Modul-Schalter), ist die Sprache der Person
     * noch nicht gesetzt.
     */
    private function useLocaleOf(?User $user): void
    {
        $locale = $user?->language;
        if (filled($locale) && in_array($locale, SupportedLocales::codes(), true) && App::getLocale() !== $locale) {
            App::setLocale($locale);
        }
    }
}
