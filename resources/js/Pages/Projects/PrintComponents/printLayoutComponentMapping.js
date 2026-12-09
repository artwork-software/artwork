import BuilderProjectTitleComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderProjectTitleComponent.vue";
import BuilderProjectTeamComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderProjectTeamComponent.vue";
import BuilderTextArea from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderTextArea.vue";
import BuilderProjectStateComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderProjectStateComponent.vue";
import BuilderShiftContactPersonsComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderShiftContactPersonsComponent.vue";
import BuilderRelevantDatesForShiftPlanningComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderRelevantDatesForShiftPlanningComponent.vue";
import BuilderGeneralShiftInformationComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderGeneralShiftInformationComponent.vue";
import BuilderProjectBudgetDeadlineComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderProjectBudgetDeadlineComponent.vue";
import BuilderProjectAttributesComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderProjectAttributesComponent.vue";
import BuilderBudgetInformations from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderBudgetInformation.vue";
import BuilderTextField from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderTextField.vue";
import BuilderCheckbox from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderCheckbox.vue";
import BuilderDropDown from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderDropDown.vue";
import BuilderTitle from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderTitle.vue";
import EventTable from "@/Pages/Projects/PrintComponents/EventTable.vue";
import BuilderArtistResidenciesComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderArtistResidenciesComponent.vue";
import BuilderBusinessIntelligenceComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderBusinessIntelligenceComponent.vue";
import BuilderProjectAllDocumentsComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderProjectAllDocumentsComponent.vue";
import BuilderCommentAllTabComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderCommentAllTabComponent.vue";
import ChecklistTable from "@/Pages/Projects/PrintComponents/ChecklistTable.vue";
import BuilderSeparatorComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderSeparatorComponent.vue";
import BuilderProjectGroupComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderProjectGroupComponent.vue";
import BuilderArtistNameDisplayComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderArtistNameDisplayComponent.vue";
import BuilderProjectBasicDataDisplayComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderProjectBasicDataDisplayComponent.vue";
import BuilderProjectCostCenterDisplayComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderProjectCostCenterDisplayComponent.vue";
import BuilderProjectMaterialIssueComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderProjectMaterialIssueComponent.vue";
import BuilderProjectContractsDocumentsComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderProjectContractsDocumentsComponent.vue";
import BuilderLinkComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderLinkComponent.vue";
import BuilderLinkListComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderLinkListComponent.vue";
import BuilderProjectPeriodComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderProjectPeriodComponent.vue";
import BuilderBiKeyFiguresDisplay from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderBiKeyFiguresDisplay.vue";
import BuilderShiftComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderShiftComponent.vue";
import BuilderPositionTable from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderPositionTable.vue";
import BuilderCrmContactListComponent from "@/Pages/Projects/BuilderComponents/PrintLayoutBuilderCrmContactListComponent.vue";

/**
 * Renderer je Komponententyp für das Druckfenster. Schlüssel: 'Builder' + component.type.
 * Muss zu ProjectTabComponentEnum::PRINTABLE passen.
 */
export const printLayoutComponentMapping = {
    BuilderProjectTitleComponent,
    BuilderProjectTeamComponent,
    BuilderTextArea,
    BuilderProjectStateComponent,
    BuilderShiftContactPersonsComponent,
    BuilderRelevantDatesForShiftPlanningComponent,
    BuilderGeneralShiftInformationComponent,
    BuilderProjectBudgetDeadlineComponent,
    BuilderProjectAttributesComponent,
    BuilderBudgetInformations,
    BuilderTextField,
    BuilderCheckbox,
    BuilderDropDown,
    BuilderCheckboxList: BuilderDropDown,
    BuilderTitle,
    BuilderProjectGroupComponent,
    BuilderSeparatorComponent,
    BuilderBulkBody: EventTable,
    BuilderArtistResidenciesComponent,
    BuilderProjectAllDocumentsComponent,
    BuilderCommentAllTab: BuilderCommentAllTabComponent,
    BuilderChecklistAllComponent: ChecklistTable,
    BuilderArtistNameDisplayComponent,
    BuilderProjectBasicDataDisplayComponent,
    BuilderProjectCostCenterDisplayComponent,
    BuilderProjectMaterialIssueComponent,
    BuilderProjectContractsDocumentsComponent,
    BuilderLink: BuilderLinkComponent,
    BuilderLinkList: BuilderLinkListComponent,
    BuilderPositionTable,
    BuilderBusinessIntelligenceComponent,
    BuilderProjectPeriodComponent,
    BuilderBiKeyFiguresDisplay,
    BuilderShiftTab: BuilderShiftComponent,
    BuilderCrmContactListComponent,
};

/** Typen ohne Rahmen/Karte: Überschriften und Trenner gliedern, sie sind keine Inhaltsblöcke. */
export const BARE_COMPONENT_TYPES = ['Title', 'SeparatorComponent'];

export function rendererFor(type) {
    return printLayoutComponentMapping['Builder' + type] ?? null;
}
