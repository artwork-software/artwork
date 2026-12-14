/**
 * Schalter des Reiters „Projekterstellung“. Alle Texte sind Übersetzungsschlüssel; `field` ist
 * der Name in den ProjectCreateSettings.
 */

/** Welche Felder der Dialog „Projekt anlegen“ anbietet */
export const CREATION_FIELD_SWITCHES = [
    {
        field: 'attributes',
        label: 'Project Attributes',
        description: 'Should it be possible to add project attributes when creating a project?',
    },
    {
        field: 'state',
        label: 'Project status',
        description: 'Should it be possible to add a project status when creating a project?',
    },
    {
        field: 'managers',
        label: 'Project management',
        description: 'Should it be possible to add the project management when creating a project?',
    },
    {
        field: 'cost_center',
        label: 'Cost bearer',
        description: 'Do you want to add the cost unit of the project when creating it?',
    },
    {
        field: 'budget_deadline',
        label: 'Budget deadline',
        description: 'Would you like to enter the project budget deadline when you create a project?',
        hint: 'This date is currently only relevant for the budget export by deadline in the project overview, to determine the point in time for which the budget is relevant.',
    },
    {
        field: 'show_artists',
        label: 'Artists',
        description: 'Would you like to add artists on project creation?',
    },
]

/** Regeln, die über den Dialog hinaus gelten */
export const CREATION_RULE_SWITCHES = [
    {
        field: 'state_required',
        label: 'Project status as a required field',
        description: 'If enabled, a project status must be selected when creating a project and an assigned status can be edited but not removed.',
    },
    {
        field: 'crm_contacts_in_team',
        label: 'CRM contacts in project team',
        description: 'Should it also be possible to link CRM contacts in the project team? This lets you show which external contacts are relevant for a project and assign them project roles.',
    },
]

export const CREATION_FIELDS = [...CREATION_FIELD_SWITCHES, ...CREATION_RULE_SWITCHES].map((entry) => entry.field)

/** Alle Schalter als Wahrheitswerte; die Speicher-Route erwartet immer den vollständigen Satz */
export function normalizeCreationSettings(settings) {
    return Object.fromEntries(CREATION_FIELDS.map((field) => [field, Boolean(settings?.[field])]))
}

/** Stand nach dem Umlegen eines Schalters, ohne den bisherigen Stand zu verändern */
export function withSwitch(settings, field, value) {
    return {...normalizeCreationSettings(settings), [field]: Boolean(value)}
}
