/**
 * Drucklayout: Komponenten ohne Inhalt erscheinen nicht im PDF. Vorher druckte jede Komponente ihren Platzhalter
 * („-“, „Keine Einträge“, leere Überschrift), und Zeilen ohne Inhalt hinterließen große weiße Lücken.
 *
 * Die Regeln spiegeln, was ProjectPrintLayoutController::show() je Komponententyp liefert und was der jeweilige
 * PrintLayoutBuilder*-Renderer anzeigt. Komponenten mit festem Inhalt (Überschrift, Trennlinie, Projekttitel,
 * Checkbox mit Ja/Nein, Kennzahlen) gelten nie als leer. Unbekannte Typen ebenfalls nicht: lieber einmal zu viel
 * drucken als Inhalt verschlucken.
 * Reines JS-Modul (tests/Frontend/printLayoutEmptiness.test.js).
 */
import { selectedValues } from './ComponentSelection.js'
import { storedPositions } from './positionTable.js'

const isBlank = (value) => value === null || value === undefined || String(value).trim() === ''
const isEmptyList = (value) => !Array.isArray(value) ? (value === null || value === undefined || (typeof value === 'object' && Object.keys(value).length === 0)) : value.length === 0

/**
 * Projektwert einer Werte-Komponente, genau wie der Renderer ihn liest: ProjectComponentValue ({data: …}). Ohne
 * gespeicherten Wert liefert der Controller die Komponentendaten, die die Text-Renderer nicht anzeigen.
 */
const storedData = (project, component) => project?.[component?.type]?.[component?.id]?.data ?? null
// Auswahl-Renderer lesen zusätzlich die Vorauswahl der Komponente (entry.selected)
const storedSelection = (project, component) => {
    const entry = project?.[component?.type]?.[component?.id]
    return entry?.data?.selected ?? entry?.selected
}

const RULES = {
    TextField: (project, component) => isBlank(storedData(project, component)?.text),
    TextArea: (project, component) => isBlank(storedData(project, component)?.text),
    Link: (project, component) => isBlank(storedData(project, component)?.text),
    LinkList: (project, component) => !(storedData(project, component)?.links ?? []).some(link => !isBlank(link?.url)),
    PositionTable: (project, component) => storedPositions(storedData(project, component)).length === 0,
    DropDown: (project, component) => selectedValues(storedSelection(project, component)).length === 0,
    CheckboxList: (project, component) => selectedValues(storedSelection(project, component)).length === 0,
    CrmContactListComponent: (project, component) => isEmptyList(project?.crm_contact_lists?.[component?.id]),

    ProjectStateComponent: (project) => !project?.state,
    ProjectGroupComponent: (project) => project?.is_group
        ? isEmptyList(project?.projectsOfGroup)
        : isEmptyList(project?.group),
    ProjectTeamComponent: (project) => isEmptyList(project?.team) && isEmptyList(project?.teamCrmContacts),
    ProjectAttributesComponent: (project) => !project?.attributes
        || Object.values(project.attributes).every(values => isEmptyList(values)),
    RelevantDatesForShiftPlanningComponent: (project) => isEmptyList(project?.shift_relevant_event_types),
    ShiftContactPersonsComponent: (project) => isEmptyList(project?.shift_contact),
    GeneralShiftInformationComponent: (project) => isBlank(project?.shift_description),
    ShiftTab: (project) => isEmptyList(project?.shifts),
    ProjectBudgetDeadlineComponent: (project) => isBlank(project?.budget_deadline),
    BulkBody: (project) => isEmptyList(project?.events),
    ArtistResidenciesComponent: (project) => isEmptyList(project?.artist_residencies),
    BusinessIntelligenceComponent: (project) => !project?.bi_data,
    ProjectPeriodComponent: (project) => !project?.project_period?.first_event_date,
    ProjectAllDocumentsComponent: (project) => isEmptyList(project?.project_files_all),
    CommentAllTab: (project) => isEmptyList(project?.comments_all),
    ChecklistAllComponent: (project) => isEmptyList(project?.public_all_checklists) && isEmptyList(project?.private_all_checklists),
    ArtistNameDisplayComponent: (project) => isBlank(project?.artists),
    ProjectCostCenterDisplayComponent: (project) => !project?.cost_center,
    ProjectMaterialIssueComponent: (project) => isEmptyList(project?.material_issues?.internal),
    ProjectContractsDocumentsComponent: (project) => isEmptyList(project?.contracts_documents),
}

/**
 * @param {{type: string, id: number}|null|undefined} component  Komponente (Component-Model)
 * @param {object} project  Druckdaten aus ProjectPrintLayoutController::show()
 * @returns {boolean}
 */
export function isPrintComponentEmpty(component, project) {
    if (!component?.type) return true
    const rule = RULES[component.type]
    return rule ? rule(project ?? {}, component) : false
}

/**
 * Platzierte Komponente (PrintLayoutComponents mit `component`) druckbar? Gelöschte oder ausgeblendete Komponenten
 * kommen ohne `component` an und werden nicht gedruckt.
 */
export function isPlacedComponentVisible(placed, project) {
    return !!placed?.component && !isPrintComponentEmpty(placed.component, project)
}

/**
 * Zeilen des Hauptteils, die im PDF erscheinen: nur Zeilen mit mindestens einer sichtbaren Komponente, in
 * aufsteigender Reihenfolge. Leere Zeilen (auch die Ablagezeile des Editors) fallen weg.
 *
 * @param {Array<{row: number, component?: object}>} bodyComponents
 * @param {object} project
 * @returns {number[]}
 */
export function visibleBodyRows(bodyComponents, project) {
    const rows = new Set()
    for (const placed of bodyComponents ?? []) {
        if (isPlacedComponentVisible(placed, project)) rows.add(Number(placed.row))
    }
    return [...rows].sort((a, b) => a - b)
}
