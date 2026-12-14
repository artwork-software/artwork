/**
 * Reiter der Schicht-Einstellungen: Zuordnung Route → Reitername, Kopf-Titel und Kopf-Beschreibung,
 * dazu die Unterreiter der Seite „Schicht-Einstellungen“ und des Reiters „Vorlagen“.
 * Alle Texte sind Übersetzungsschlüssel.
 *
 * `match` sind Muster für `route().current()`: Unterseiten eines Reiters (z. B. die Zuordnung der
 * Regeln nach Vertrag) markieren denselben Reiter.
 * `area` ist der Bereich der Middleware `shift-settings-area:<bereich>,view|edit`, geschrieben wie im
 * Rechtenamen (`shift.settings.<area>.view`).
 * `permissions`: zusätzliche Rechte der Seitenroute in routes/web.php (alle nötig).
 */
export const SHIFT_SETTING_TABS = [
    {
        key: 'general',
        name: 'Shift Settings',
        routeName: 'shift.settings',
        match: ['shift.settings'],
        area: 'general',
        title: 'Shift Settings',
        description: 'Crafts, functions, qualifications and the general behaviour of the shift plan.',
    },
    {
        key: 'day-services',
        name: 'Day Services',
        routeName: 'day-service.index',
        match: ['day-service.index'],
        area: 'day_services',
        title: 'Day Services',
        description: 'Manage day services that can be assigned in the shift plan.',
    },
    {
        key: 'work-time-patterns',
        name: 'Work Time Pattern',
        routeName: 'shift.work-time-pattern',
        match: ['shift.work-time-pattern', 'shift.work-time-pattern.*'],
        area: 'work_time_patterns',
        // Arbeitszeitmuster sind nur mit eingeschalteter Arbeitszeitberechnung relevant
        requiresWorkTimeAccounting: true,
        title: 'Work Time Pattern',
        description: 'Define weekly target hours that can be assigned to users.',
    },
    {
        key: 'shift-groups',
        name: 'shift groups',
        routeName: 'shift-groups.index',
        match: ['shift-groups.*'],
        area: 'shift_groups',
        title: 'shift groups',
        description: 'Manage shift groups used to categorize shifts.',
    },
    {
        key: 'user-contracts',
        name: 'User Contracts',
        routeName: 'user-contract-settings.index',
        match: ['user-contract-settings.*'],
        area: 'user_contracts',
        title: 'User Contracts',
        description: 'Manage contract templates with employment-law parameters.',
    },
    {
        key: 'templates',
        name: 'Templates',
        routeName: 'single-shift-presets.index',
        // Schichtvorlagen, Vorlagengruppen und Zeitvorlagen teilen sich einen Reiter
        match: ['single-shift-presets.*', 'shift-preset-groups.*'],
        area: 'shift_templates',
        title: 'Templates',
        description: 'Shift templates, template groups and time presets for quick planning.',
    },
    {
        key: 'rules',
        name: 'Shift warnings - rules',
        routeName: 'shift-rules.index',
        // „Nach Vertrag“ ist eine Unteransicht der Regeln
        match: ['shift-rules.index', 'shift-rules.contracts.*'],
        area: 'rules',
        permissions: ['can plan shifts'],
        title: 'Shift warnings - rules',
        description: 'Shift warnings are used to monitor and enforce compliance with labor regulations and internal policies.',
    },
    {
        key: 'violations',
        name: 'Open violations',
        routeName: 'shift-rules.pending',
        match: ['shift-rules.pending', 'shift-rules.violations.*'],
        area: 'rules',
        permissions: ['can plan shifts'],
        title: 'Open violations',
        description: 'Overview of all open shift rule violations.',
    },
]

/** Rückfall, wenn keine Route eines Reiters aktiv ist */
export const SHIFT_SETTING_FALLBACK = {
    title: 'Shift Settings',
    description: 'Define global settings for shift scheduling.',
}

/**
 * Bereichsrechte der Schicht-Einstellungen, Spiegel der Middleware EnsureShiftSettingsAreaPermission:
 * Im einfachen Modus genügt das allgemeine Recht (ohne das niemand die Seiten erreicht), im
 * granularen Modus zählt das Recht des Bereichs. Bearbeiten schließt Ansehen ein.
 *
 * @param {{granular: boolean, isAdmin: boolean, can: (permission: string) => boolean}} context
 * @returns {{canView: (area: string) => boolean, canEdit: (area: string) => boolean}}
 */
export function shiftSettingsAreaAccess({granular, isAdmin, can}) {
    const canEdit = (area) => !granular || isAdmin || Boolean(can(`shift.settings.${area}.edit`))
    const canView = (area) => canEdit(area) || Boolean(can(`shift.settings.${area}.view`))

    return {canView, canEdit}
}

/**
 * Baut die Reiter für `BaseTabs`.
 *
 * @param {object} context
 * @param {(pattern: string) => boolean} context.isCurrent prüft ein Routenmuster gegen die aktuelle Route
 * @param {(area: string) => boolean} context.canViewArea Bereichsrecht „Ansehen“
 * @param {(permission: string) => boolean} context.hasPermission Einzelrecht (Admins: immer wahr)
 * @param {(routeName: string) => string} context.resolveHref liefert die Adresse einer Route
 * @param {boolean} context.workTimeAccountingEnabled Schalter „Arbeitszeitberechnung“
 */
export function buildShiftSettingTabs({isCurrent, canViewArea, hasPermission, resolveHref, workTimeAccountingEnabled}) {
    return SHIFT_SETTING_TABS.map((tab) => ({
        key: tab.key,
        name: tab.name,
        href: resolveHref(tab.routeName),
        current: tab.match.some((pattern) => Boolean(isCurrent(pattern))),
        permission: canViewArea(tab.area)
            && (tab.permissions ?? []).every((permission) => Boolean(hasPermission(permission)))
            && (!tab.requiresWorkTimeAccounting || workTimeAccountingEnabled !== false),
        title: tab.title,
        description: tab.description,
    }))
}

/**
 * Titel und Beschreibung des Kopfs: Ausdrücklich übergebene Werte gewinnen, sonst gilt der aktive
 * Reiter, sonst der allgemeine Text der Schicht-Einstellungen.
 *
 * @param {Array<{current: boolean, title: string, description: string}>} tabs
 * @param {{title?: string|null, description?: string|null}} given
 */
export function resolveShiftSettingHeading(tabs, given = {}) {
    const active = tabs.find((tab) => tab.current) ?? SHIFT_SETTING_FALLBACK
    return {
        title: given.title || active.title,
        description: given.description || active.description,
    }
}

/**
 * Unterreiter der Seite „Schicht-Einstellungen“ mit ihren Karten. Die Reihenfolge der Karten ist die
 * Reihenfolge auf der Seite.
 */
export const SHIFT_SETTINGS_SECTIONS = [
    {
        key: 'general',
        label: 'General',
        cards: ['permission-model', 'work-time-accounting', 'night-times', 'sorting'],
    },
    {
        key: 'crafts',
        label: 'Crafts',
        cards: ['crafts'],
    },
    {
        key: 'qualifications',
        label: 'Functions & qualifications',
        cards: ['craft-functions', 'global-qualifications'],
    },
    {
        key: 'planning',
        label: 'Shift plan behaviour',
        cards: ['overbooking', 'project-assignments', 'calendar-subscription', 'own-roster-visibility'],
    },
    {
        key: 'release',
        label: 'Release & confirmation',
        cards: ['release-workflow', 'shift-confirmation', 'short-notice'],
    },
]

export const SHIFT_SETTINGS_DEFAULT_SECTION = 'general'

/** Schlüssel aller Unterreiter in Anzeigereihenfolge */
export function shiftSettingsSectionKeys() {
    return SHIFT_SETTINGS_SECTIONS.map((section) => section.key)
}

/**
 * Unterreiter, in dem eine Karte liegt; unbekannte Karten landen im Standard-Unterreiter.
 *
 * @param {string} cardKey
 * @returns {string}
 */
export function sectionOfCard(cardKey) {
    return SHIFT_SETTINGS_SECTIONS.find((section) => section.cards.includes(cardKey))?.key
        ?? SHIFT_SETTINGS_DEFAULT_SECTION
}

/**
 * Gewählter Unterreiter aus der Adresse (?tab=…); Unbekanntes fällt auf „Allgemein“ zurück.
 *
 * @param {string|null|undefined} search location.search
 * @returns {string}
 */
export function shiftSettingsSectionFromSearch(search) {
    const wanted = new URLSearchParams(search ?? '').get('tab')

    return shiftSettingsSectionKeys().includes(wanted) ? wanted : SHIFT_SETTINGS_DEFAULT_SECTION
}

/**
 * Ansichten des Reiters „Vorlagen“. Schichtvorlagen und Zeitvorlagen liegen auf der Route der
 * Schichtvorlagen (Zeitvorlagen mit ?tab=time-presets), Vorlagengruppen auf ihrer eigenen Route.
 * Beide Adressen bleiben damit erreichbar.
 */
export const SHIFT_TEMPLATE_VIEWS = [
    {key: 'templates', label: 'shift templates', routeName: 'single-shift-presets.index', tab: null},
    {key: 'groups', label: 'Shift preset groups', routeName: 'shift-preset-groups.index', tab: null},
    {key: 'time-presets', label: 'Time presets', routeName: 'single-shift-presets.index', tab: 'time-presets'},
]

/**
 * Aktive Ansicht des Reiters „Vorlagen“ aus Routenname und Adresse.
 *
 * @param {string} routeName Name der aktuellen Route
 * @param {string|null|undefined} search location.search
 * @returns {'templates'|'groups'|'time-presets'}
 */
export function activeTemplateView(routeName, search) {
    if (String(routeName ?? '').startsWith('shift-preset-groups.')) {
        return 'groups'
    }

    return new URLSearchParams(search ?? '').get('tab') === 'time-presets' ? 'time-presets' : 'templates'
}

/**
 * Ziel einer Ansicht des Reiters „Vorlagen“: Routenname und Query-Parameter.
 *
 * @param {string} viewKey
 * @returns {{routeName: string, query: Record<string, string>}}
 */
export function templateViewTarget(viewKey) {
    const view = SHIFT_TEMPLATE_VIEWS.find((candidate) => candidate.key === viewKey) ?? SHIFT_TEMPLATE_VIEWS[0]

    return {routeName: view.routeName, query: view.tab ? {tab: view.tab} : {}}
}
