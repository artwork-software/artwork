/**
 * Reiter der Termin-Einstellungen: Zuordnung Route → Reitername, Kopf-Titel und Kopf-Beschreibung.
 * Alle Texte sind Übersetzungsschlüssel.
 *
 * `match` sind Muster für `route().current()`: Unterseiten eines Reiters (z. B. `holiday.*`)
 * markieren denselben Reiter.
 * `permissions`: Eines dieser Rechte genügt, um den Reiter zu sehen (Admins sehen alle). Die Liste
 * spiegelt die Middleware der jeweiligen Seitenroute in routes/web.php.
 */
export const EVENT_SETTING_TABS = [
    {
        key: 'event-types',
        name: 'Event Types',
        routeName: 'event_types.management',
        match: ['event_types.management'],
        permissions: ['change event settings'],
        title: 'Event Types',
        description: 'Define the event types with colour, abbreviation and behaviour that are available when creating events.',
    },
    {
        key: 'bi-tags',
        name: 'BI Tags',
        routeName: 'event_types.bi_tags',
        match: ['event_types.bi_tags'],
        permissions: ['change event settings'],
        title: 'BI Tags',
        description: 'Group event types into tags that are counted as key figures in the BI module.',
    },
    {
        key: 'standard-values',
        name: 'Standard values',
        routeName: 'event.standard.values',
        match: ['event.standard.values', 'event.standard.values.*'],
        permissions: ['change event settings'],
        title: 'Standard values',
        description: 'Set what is pre-filled when an event is created and how events behave in general.',
    },
    {
        key: 'holidays',
        name: 'Public holidays & school holidays',
        routeName: 'holiday.management',
        match: ['holiday.*', 'holidays.*'],
        permissions: ['change event settings', 'can plan shifts'],
        title: 'Public holidays & school holidays',
        description: 'Import or create public holidays and school holidays that are highlighted in the calendar and the shift plan.',
    },
    {
        key: 'event-status',
        name: 'Event Status',
        routeName: 'event_status.management',
        match: ['event_status.*'],
        permissions: ['change event settings'],
        title: 'Event Status',
        description: 'Define the statuses an event can have, their colours and their order.',
    },
    {
        key: 'event-properties',
        name: 'Event properties',
        routeName: 'event_settings.event_properties.index',
        match: ['event_settings.event_properties.*'],
        permissions: ['change event settings'],
        title: 'Event properties',
        description: 'Manage the properties with icon that can be attached to events and shown in the calendar.',
    },
    {
        key: 'timeline-presets',
        name: 'Timeline Presets',
        routeName: 'shifts.timeline-presets.index',
        match: ['shifts.timeline-presets.*', 'timeline-presets.*', 'timeline-preset.*'],
        permissions: ['change event settings', 'can plan shifts', 'shift.settings_view_edit'],
        title: 'Timeline Presets',
        description: 'Create reusable schedules that can be imported into the timeline of an event.',
    },
]

/** Rückfall, wenn keine Route eines Reiters aktiv ist */
export const EVENT_SETTING_FALLBACK = {
    title: 'Event Settings',
    description: 'Set global event settings.',
}

/**
 * Baut die Reiter für `BaseTabs`.
 *
 * @param {(pattern: string) => boolean} isCurrent prüft ein Routenmuster gegen die aktuelle Route
 * @param {(permissions: string[]) => boolean} isAllowed prüft, ob eines der Rechte vorliegt
 * @param {(routeName: string) => string} resolveHref liefert die Adresse einer Route
 */
export function buildEventSettingTabs(isCurrent, isAllowed, resolveHref) {
    return EVENT_SETTING_TABS.map((tab) => ({
        key: tab.key,
        name: tab.name,
        href: resolveHref(tab.routeName),
        current: tab.match.some((pattern) => isCurrent(pattern)),
        permission: isAllowed(tab.permissions),
        title: tab.title,
        description: tab.description,
    }))
}

/**
 * Titel und Beschreibung des Kopfs: Ausdrücklich übergebene Werte gewinnen, sonst gilt der aktive
 * Reiter, sonst der allgemeine Text der Termin-Einstellungen.
 *
 * @param {Array<{current: boolean, title: string, description: string}>} tabs
 * @param {{title?: string|null, description?: string|null}} given
 */
export function resolveEventSettingHeading(tabs, given = {}) {
    const active = tabs.find((tab) => tab.current) ?? EVENT_SETTING_FALLBACK
    return {
        title: given.title || active.title,
        description: given.description || active.description,
    }
}
