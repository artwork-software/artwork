/**
 * Reiter der Tool-Einstellungen: Zuordnung Route → Reitername, Kopf-Titel und Kopf-Beschreibung.
 * Alle Texte sind Übersetzungsschlüssel.
 *
 * `match` sind Muster für `route().current()` (mit `*` auch für Unterrouten des Reiters).
 * `permissions`: Eines dieser Rechte genügt, um den Reiter zu sehen (Admins sehen alle). Die Liste
 * spiegelt Middleware bzw. Policy der jeweiligen Seitenroute.
 * `requiresAi`: Der Reiter erscheint nur mit KI-Freischaltung (auch für Admins).
 */
export const TOOL_SETTING_TABS = [
    {
        key: 'branding',
        name: 'Branding',
        routeName: 'tool.branding',
        match: ['tool.branding', 'tool.branding.*'],
        permissions: ['change tool settings'],
        title: 'Branding',
        description: 'Upload the logos and the login illustration that give your artwork its own look.',
    },
    {
        key: 'external-user-management',
        name: 'Externe Nutzerverwaltung',
        routeName: 'tool.external-user-management',
        match: ['tool.external-user-management', 'tool.external-user-management.*'],
        permissions: ['change tool settings'],
        title: 'Externe Nutzerverwaltung',
        description: 'Connect directories and identity providers (LDAP, OIDC) and see which directory groups assign roles.',
    },
    {
        key: 'communication-and-legal',
        name: 'Communication & Legal',
        routeName: 'tool.communication-and-legal',
        match: ['tool.communication-and-legal', 'tool.communication-and-legal.*'],
        permissions: ['change tool settings'],
        title: 'Communication & Legal',
        description: 'Maintain the page title, your organization, the legal links, the sender addresses, the e-mail footer, the playing time window and the letterhead.',
    },
    {
        key: 'formats',
        name: 'Regional formats',
        routeName: 'tool.formats',
        match: ['tool.formats', 'tool.formats.*'],
        permissions: ['change tool settings'],
        title: 'Regional formats',
        description: 'Choose how numbers, amounts and dates are written in your artwork.',
    },
    {
        key: 'interfaces',
        name: 'Interfaces',
        routeName: 'tool.interfaces',
        match: ['tool.interfaces', 'tool.interfaces.*'],
        // Webhooks hängen an einem eigenen Recht und liegen auf derselben Seite
        permissions: ['change tool settings', 'manage webhooks'],
        title: 'Interfaces',
        description: 'Manage API keys, webhooks and the connection to Sage.',
    },
    {
        key: 'module-settings',
        name: 'Module visibility',
        routeName: 'tool.module-settings.index',
        match: ['tool.module-settings.*'],
        permissions: ['change tool settings'],
        title: 'Module visibility',
        description: 'Decide which modules appear in the main navigation for everyone.',
    },
    {
        key: 'file-settings',
        name: 'File settings',
        routeName: 'tool.file-settings.index',
        match: ['tool.file-settings.*'],
        permissions: ['change tool settings'],
        title: 'File settings',
        description: 'Define which file types may be uploaded in which area and how large a file may be.',
    },
    {
        key: 'mail',
        name: 'Mail',
        routeName: 'tool.mail',
        match: ['tool.mail', 'tool.mail.*'],
        permissions: ['change tool settings'],
        title: 'Mail',
        description: 'Set up the mail server that artwork uses to send e-mails.',
    },
    {
        key: 'ai-assistant',
        name: 'AI assistant',
        routeName: 'tool.ai-assistant',
        match: ['tool.ai-assistant', 'tool.ai-assistant.*'],
        permissions: ['change tool settings'],
        requiresAi: true,
        title: 'AI assistant',
        description: 'Switch the AI assistant on for your house and decide what it may be used for.',
    },
]

/** Rückfall, wenn keine Route eines Reiters aktiv ist */
export const TOOL_SETTING_FALLBACK = {
    title: 'Toolsettings',
    description: 'Define global settings for your artwork.',
}

/**
 * Baut die Reiter für `BaseTabs`.
 *
 * @param {(pattern: string) => boolean} isCurrent prüft ein Routenmuster gegen die aktuelle Route
 * @param {(permissions: string[]) => boolean} isAllowed prüft, ob eines der Rechte vorliegt
 * @param {(routeName: string) => string} resolveHref liefert die Adresse einer Route
 * @param {boolean} aiVisible KI-Freischaltung der Instanz für diese Person
 */
export function buildToolSettingTabs(isCurrent, isAllowed, resolveHref, aiVisible = false) {
    return TOOL_SETTING_TABS.map((tab) => ({
        key: tab.key,
        name: tab.name,
        href: resolveHref(tab.routeName),
        current: tab.match.some((pattern) => isCurrent(pattern)),
        permission: isAllowed(tab.permissions) && (!tab.requiresAi || aiVisible === true),
        title: tab.title,
        description: tab.description,
    }))
}

/**
 * Titel und Beschreibung des Kopfs: Ausdrücklich übergebene Werte gewinnen, sonst gilt der aktive
 * Reiter, sonst der allgemeine Text der Tool-Einstellungen.
 *
 * @param {Array<{current: boolean, title: string, description: string}>} tabs
 * @param {{title?: string|null, description?: string|null}} given
 */
export function resolveToolSettingHeading(tabs, given = {}) {
    const active = tabs.find((tab) => tab.current) ?? TOOL_SETTING_FALLBACK
    return {
        title: given.title || active.title,
        description: given.description || active.description,
    }
}
