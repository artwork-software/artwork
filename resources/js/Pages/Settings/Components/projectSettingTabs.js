/**
 * Reiter der Projekt-Einstellungen: Zuordnung Route → Reitername, Kopf-Titel und Kopf-Beschreibung.
 * Alle Texte sind Übersetzungsschlüssel.
 *
 * `match` sind Muster für `route().current()`.
 * `permissions`: Eines dieser Rechte genügt, um den Reiter zu sehen (Admins sehen alle). Die Liste
 * spiegelt die Middleware bzw. Policy der jeweiligen Seitenroute in routes/web.php.
 */
export const PROJECT_SETTING_TABS = [
    {
        key: 'master-data',
        name: 'Master data',
        routeName: 'project.settings',
        match: ['project.settings'],
        permissions: ['change project settings'],
        title: 'Project master data',
        description: 'Maintain the lists that can be assigned to projects and contracts: genres, categories, sectors, statuses, contract types, company types and currencies.',
    },
    {
        key: 'creation',
        name: 'Project creation',
        routeName: 'project.settings.creation',
        match: ['project.settings.creation'],
        permissions: ['change project settings'],
        title: 'Project creation',
        description: 'Control which fields the project creation dialog asks for and which of them are mandatory.',
    },
    {
        key: 'artist-residencies',
        name: 'Artist residencies',
        routeName: 'project.settings.artist_residencies',
        match: ['project.settings.artist_residencies'],
        permissions: ['change project settings'],
        title: 'Artist residencies',
        description: 'Set the default values that are pre-filled when an artist residency is created.',
    },
    {
        key: 'roles',
        name: 'Project roles',
        routeName: 'project-roles.index',
        match: ['project-roles.index'],
        permissions: ['change project settings'],
        title: 'Project roles',
        description: 'Define the roles that people and contacts can take on in a project team, and their order.',
    },
    {
        key: 'tabs',
        name: 'Tab Settings',
        routeName: 'tab.index',
        match: ['tab.index'],
        permissions: ['change project settings'],
        title: 'Tab Settings',
        description: 'Build the tabs of the project page and place the components shown in them.',
    },
    {
        key: 'components',
        name: 'Component Settings',
        routeName: 'component.index',
        match: ['component.index'],
        permissions: ['change project settings'],
        title: 'Component Settings',
        description: 'Create the building blocks that can be placed in tabs, print layouts and the project overview.',
    },
    {
        key: 'print-layout',
        name: 'Print Layout Settings',
        routeName: 'project-print-layout.index',
        match: ['project-print-layout.index'],
        permissions: ['change project settings'],
        title: 'Print Layout Settings',
        description: 'Arrange the components for the printed project sheet.',
    },
    {
        key: 'overview-builder',
        name: 'Project overview builder',
        routeName: 'project-management-builder.index',
        match: ['project-management-builder.index'],
        permissions: ['change project settings'],
        title: 'Project overview builder',
        description: 'Compose the columns of the project overview and set their order.',
    },
    {
        key: 'bi-fields',
        name: 'BI Field Settings',
        routeName: 'bi.settings.index',
        match: ['bi.settings.index'],
        permissions: ['change tool settings', 'change project settings'],
        title: 'BI Field Settings',
        description: 'Set up audience categories and BI fields for the Business Intelligence module.',
    },
]

/** Rückfall, wenn keine Route eines Reiters aktiv ist */
export const PROJECT_SETTING_FALLBACK = {
    title: 'Project Settings',
    description: 'Define global settings for projects.',
}

/**
 * Baut die Reiter für `BaseTabs`.
 *
 * @param {(pattern: string) => boolean} isCurrent prüft ein Routenmuster gegen die aktuelle Route
 * @param {(permissions: string[]) => boolean} isAllowed prüft, ob eines der Rechte vorliegt
 * @param {(routeName: string) => string} resolveHref liefert die Adresse einer Route
 */
export function buildProjectSettingTabs(isCurrent, isAllowed, resolveHref) {
    return PROJECT_SETTING_TABS.map((tab) => ({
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
 * Reiter, sonst der allgemeine Text der Projekt-Einstellungen.
 *
 * Seiten, die nur die allgemeinen Texte der Projekt-Einstellungen mitgeben (`genericTexts`:
 * Schlüssel und Übersetzung), bekommen die Texte ihres Reiters.
 *
 * @param {Array<{current: boolean, title: string, description: string}>} tabs
 * @param {{title?: string|null, description?: string|null}} given
 * @param {string[]} genericTexts
 */
export function resolveProjectSettingHeading(tabs, given = {}, genericTexts = []) {
    const active = tabs.find((tab) => tab.current) ?? PROJECT_SETTING_FALLBACK
    const specific = (text) => (text && !genericTexts.includes(text) ? text : '')
    return {
        title: specific(given.title) || active.title,
        description: specific(given.description) || active.description,
    }
}
