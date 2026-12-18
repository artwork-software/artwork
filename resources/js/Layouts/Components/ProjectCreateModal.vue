<template>
    <ArtworkBaseModal @close="requestClose" :title="project ? t('Edit basic data') : createProjectGroup ? t('New project group') : t('New project')" :description="t('Please fill in the following fields to create a new project.')" modal-size="max-w-3xl">
            <div class="">

                <div class="px-6 my-5 flex items-center justify-between"  v-if="!project">
                    <SwitchDualLabel
                        v-model="createProjectGroup"
                        :left-label="t('Project')"
                        :right-label="t('Project group')"
                        size="md"
                        :tooltip-text="createProjectGroup ? $t('Create a standard project.') : $t('Create a project group to manage multiple related projects together.')"
                        icon="IconGeometry"
                        :disabled="false"
                    />

                    <ToolTipComponent
                        :tooltip-text="$t('Multiple projects can be assigned to a project group. If the content in the KTO and KST columns in subprojects and the project group in the project budget is the same, the data for the subprojects is then displayed in a separate column in the project group.')"
                        direction="bottom"
                        use-translation
                        icon="IconInfoCircle"
                    />
                </div>
                <!-- Typwechsel nur in „Basisdaten bearbeiten“ und nur mit Bestätigung (Kundenwunsch) -->
                <div v-if="project" class="mx-6 mt-5 mb-1 flex items-center justify-between gap-x-4 rounded-lg border border-border-subtle bg-surface-sunken px-4 py-3">
                    <div class="min-w-0">
                        <div class="text-sm/5 font-semibold text-text">
                            {{ project.is_group ? t('This is a project group') : t('This is a project') }}
                        </div>
                        <p class="text-xs text-text-subtle">
                            {{ project.is_group
                                ? t('Converting it into a project removes the connection to its subprojects.')
                                : t('Convert it into a project group to assign subprojects to it.') }}
                        </p>
                    </div>
                    <BaseUIButton
                        class="shrink-0"
                        :label="project.is_group ? 'Convert to project' : 'Convert to project group'"
                        use-translation
                        variant="secondary"
                        size="sm"
                        icon="IconTransform"
                        @click="showProjectTypeChangeConfirm = true"
                    />
                </div>
                <ProjectTypeChangeConfirmModal
                    v-if="project && showProjectTypeChangeConfirm"
                    :project="project"
                    :projects-of-group="projectGroupProjects"
                    :processing="projectTypeChangeProcessing"
                    @confirm="changeProjectType"
                    @close="showProjectTypeChangeConfirm = false"
                />
                <!-- Rückfrage beim Schließen mit ungespeicherten Eingaben (Kundenwunsch: Klick neben das Fenster verwarf alles) -->
                <ArtworkBaseModal
                    v-if="showDiscardConfirmation"
                    @close="showDiscardConfirmation = false"
                    modal-size="sm:max-w-md"
                    z-index="110"
                    :title="project ? 'Unsaved changes' : 'Project not saved yet'"
                >
                    <p class="text-sm text-text">
                        {{ project
                            ? t('You have unsaved changes. Close without saving?')
                            : t('The project has not been saved yet. Do you really want to leave and discard your entries?') }}
                    </p>
                    <div class="flex justify-end gap-3 mt-5">
                        <BaseUIButton label="No, continue editing" use-translation variant="secondary" icon="IconPencil" @click="showDiscardConfirmation = false"/>
                        <BaseUIButton label="Discard" use-translation variant="danger" icon="IconTrash" @click="confirmDiscard"/>
                    </div>
                </ArtworkBaseModal>
                <div v-if="!createProjectGroup">
                    <div>
                        <div>
                            <div class="px-6 py-2">
                                <div class="relative w-full mb-4">
                                    <BaseInput
                                        id="projectName"
                                        v-model="createProjectForm.name"
                                        label="Project name*"
                                        />
                                    <ProjectSimilarNamesHint
                                        v-if="!project"
                                        ref="projectSimilarNamesHint"
                                        :name="createProjectForm.name"
                                    />
                                </div>
                                <div class="pt-1" v-if="createSettings.show_artists">
                                    <BaseInput
                                        id="create-settings.show-artists"
                                        v-model="createProjectForm.artists"
                                        label="Artists"
                                    />
                                    <div class="mt-2">
                                        <CrmArtistLinkManager
                                            :project-id="project?.id"
                                            @update:contact-ids="setCrmArtistContactIds"
                                        />
                                    </div>
                                </div>
                                <div v-if="showInvalidProjectNameHelpText" class="text-danger text-xs mt-1">
                                    {{ t('Project name is a required field.')}}
                                </div>
                            </div>
                            <div class="px-6 pt-4" v-if="createSettings.attributes && hasProperties">
                                <ProjectPropertiesChecklist
                                    :form="createProjectForm"
                                    :categories="categories"
                                    :genres="genres"
                                    :sectors="sectors"
                                />
                            </div>
                            <div class="px-6 pb-5 pt-4 w-full" v-if="createSettings.state">
                                <ProjectStateSelect
                                    v-model="selectedState"
                                    :states="states"
                                    :required="isStateRequired"
                                    :error="showInvalidProjectStateHelpText || !!createProjectForm.errors.state"
                                    @update:model-value="handleStateChange($event)"
                                />
                            </div>

                            <div class="px-11 py-6 -mx-5 bg-surface-canvas" v-if="createSettings.managers">
                                <div class="font-semibold text-sm pb-2">{{ t('Project management')}}</div>
                                <UserSearch @user-selected="addUserToProject" only-manager label="Search for users" />

                                <div v-if="assignedUsers?.length > 0" class="flex items-center gap-4 mt-3">
                                    <div v-for="(user, index) in assignedUsers" class="group block shrink-0 bg-white w-fit pr-3 rounded-full border border-border-subtle">
                                        <div class="flex items-center">
                                            <div>
                                                <img class="inline-block size-9 rounded-full object-cover" :src="user.profile_photo_url" alt="" />
                                            </div>
                                            <div class="mx-2">
                                                <p class="text-sm/5 font-semibold text-text group-hover:text-text">{{ managerDisplayName(user) }}</p>
                                            </div>
                                            <div class="flex items-center">
                                                <button type="button" @click="removeUserFromProject(index)">
                                                    <IconX class="h-4 w-4 text-text-subtle hover:text-danger" />
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="px-6 pb-2 pt-4" v-if="createSettings.cost_center">
                                <BaseInput
                                    id="costCenter"
                                    v-model="createProjectForm.cost_center"
                                    label="Name of the cost unit"
                                    :error="createProjectForm.errors.cost_center"
                                />
                            </div>



                            <div v-if="createSettings.budget_deadline" class="px-6 py-2">
                                <div class="flex items-center gap-1.5 mb-1">
                                    <span class="text-sm font-medium text-text-muted">{{ $t('Budget deadline') }}</span>
                                    <ToolTipComponent
                                        :tooltip-text="$t('This date is currently only relevant for the budget export by deadline in the project overview, to determine the point in time for which the budget is relevant.')"
                                        direction="right"
                                        icon="IconInfoCircle"
                                        icon-size="h-4 w-4"
                                    />
                                </div>
                                <BaseInput
                                    type="date"
                                    id="budgetDeadline"
                                    v-model="createProjectForm.budget_deadline" />
                            </div>

                            <div class="px-6 py-2" v-if="!project?.is_group || !project">

                                <div class="flex gap-3">
                                    <div class="flex h-6 shrink-0 items-center">
                                        <div class="group grid size-4 grid-cols-1">
                                            <input v-model="addToProjectGroup" id="addToProjectGroup" aria-describedby="addToProjectGroup-description" name="addToProjectGroup" type="checkbox" checked="" class="col-start-1 row-start-1 appearance-none rounded-sm border border-border bg-white checked:border-accent-600 checked:bg-accent-600 indeterminate:border-accent-600 indeterminate:bg-accent-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-600 disabled:border-border disabled:bg-surface-sunken disabled:checked:bg-surface-sunken forced-colors:appearance-auto" />
                                            <svg class="pointer-events-none col-start-1 row-start-1 size-3.5 self-center justify-self-center stroke-white group-has-disabled:stroke-text-subtle" viewBox="0 0 14 14" fill="none">
                                                <path class="opacity-0 group-has-checked:opacity-100" d="M3 8L6 11L11 3.5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                <path class="opacity-0 group-has-indeterminate:opacity-100" d="M3 7H11" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </div>
                                    </div>
                                    <div class="text-sm/6">
                                        <label for="addToProjectGroup" class="text-text">{{ $t('Belongs to project group') }}</label>
                                        <p id="addToProjectGroup-description" class="text-text-subtle text-xs">
                                            {{ $t('Add the project to a project group') }}
                                        </p>
                                    </div>
                                </div>

                                <div v-if="addToProjectGroup" class="pt-5">
                                    <ProjectSearch id="2" @project-selected="createProjectForm.selectedGroup = $event" only-project-groups label="Search project group" v-if="!createProjectForm.selectedGroup"/>

                                    <div v-else class="flex items-center gap-x-2 justify-between">
                                        <div>
                                            <h3 class="font-semibold text-base">{{ createProjectForm.selectedGroup.name }}</h3>
                                        </div>
                                        <div class="text-accent-600 text-xs underline cursor-pointer" @click="createProjectForm.selectedGroup = null">
                                            {{ $t('Deselect project group') }}
                                        </div>
                                    </div>

                                    <LastedProjects
                                        :limit="10"
                                        @select="createProjectForm.selectedGroup = $event"
                                        v-if="!createProjectForm.selectedGroup"
                                        only-groups
                                    />
                                </div>
                            </div>

                            <div class="px-6 py-2">
                                <div class="flex gap-3">
                                    <div class="flex h-6 shrink-0 items-center">
                                        <div class="group grid size-4 grid-cols-1">
                                            <input v-model="createProjectForm.marked_as_done" id="marked_as_done" aria-describedby="marked_as_done-description" name="marked_as_done" type="checkbox" checked="" class="col-start-1 row-start-1 appearance-none rounded-sm border border-border bg-white checked:border-accent-600 checked:bg-accent-600 indeterminate:border-accent-600 indeterminate:bg-accent-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-600 disabled:border-border disabled:bg-surface-sunken disabled:checked:bg-surface-sunken forced-colors:appearance-auto" />
                                            <svg class="pointer-events-none col-start-1 row-start-1 size-3.5 self-center justify-self-center stroke-white group-has-disabled:stroke-text-subtle" viewBox="0 0 14 14" fill="none">
                                                <path class="opacity-0 group-has-checked:opacity-100" d="M3 8L6 11L11 3.5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                <path class="opacity-0 group-has-indeterminate:opacity-100" d="M3 7H11" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </div>
                                    </div>
                                    <div class="text-sm/6">
                                        <label for="marked_as_done" class="text-text">{{ $t('Mark as Done') }}</label>
                                        <p id="marked_as_done-description" class="text-text-subtle text-xs">
                                            {{ $t('As soon as this option is activated, the project no longer appears in the project searches.') }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <div v-if="project" class="px-6 py-2">
                                <div class="text-sm/5 font-semibold text-text mb-1">{{ $t('Key Visual') }}</div>
                                <KeyVisual :project="project" />
                            </div>
                        </div>
                        <div class="w-full flex items-center justify-end gap-x-4 mt-5 px-6">
                            <BaseUIButton
                                label="Set up events"
                                is-add-button
                                use-translation
                                icon="IconCalendarMonth"
                                v-if="!project && canSetUpEvents"
                                :processing="createProjectForm.processing"
                                @click="addProject(true)"
                            />
                            <BaseUIButton
                                :label="project ? t('Save') : t('Create')"
                                is-add-button
                                use-translation
                                :processing="createProjectForm.processing"
                                @click="addProject(false)"
                            />
                        </div>
                    </div>
                </div>
                <div v-if="createProjectGroup || (project && project.is_group)">
                    <div class="px-6 pb-6">
                        <div class="flex justify-between">
                            <div class="flex items-center gap-x-2">
                                <IconSelector @update:modelValue="addIconToForm" :current-icon="createProjectForm.icon" />
                                <BasePageTitle
                                    title="Icon"
                                    :description="$t('Choose an icon for the project group.')"
                                />
                                <button
                                    v-if="createProjectForm.icon"
                                    type="button"
                                    class="ml-1 p-1 rounded-full hover:bg-border-subtle text-text-subtle hover:text-text-muted"
                                    @click="createProjectForm.icon = null"
                                    :title="$t('Remove icon')"
                                >
                                    <IconX class="size-4" />
                                </button>
                            </div>
                            <div class="flex items-center gap-x-2">
                                <div class="">
                                    <ColorPickerComponent @updateColor="addColorToProject" :color="createProjectForm.color || '#ccc'" />
                                </div>
                                <BasePageTitle
                                    title="Farbe"
                                    :description="$t('Choose a color for the project group.')"
                                    />

                            </div>
                        </div>
                        <div class="w-full col-span-4 mt-4">
                            <BaseInput
                                id="sourceName"
                                v-model="createProjectForm.name"
                                label="Title*"
                            />
                            <ProjectSimilarNamesHint
                                v-if="createProjectGroup"
                                ref="groupSimilarNamesHint"
                                :name="createProjectForm.name"
                            />
                            <div v-if="createProjectGroup && showInvalidProjectNameHelpText" class="text-danger text-xs mt-1">
                                {{ t('Project name is a required field.')}}
                            </div>
                        </div>
                        <!-- Statuspflicht gilt auch für Projektgruppen: ohne das Feld blieb „Anlegen“ stumm -->
                        <!-- Beim Bearbeiten einer Gruppe zeigt der Projektteil oben das Feld bereits -->
                        <div class="w-full mt-4" v-if="createProjectGroup && createSettings.state">
                            <ProjectStateSelect
                                v-model="selectedState"
                                :states="states"
                                :required="isStateRequired"
                                :error="showInvalidProjectStateHelpText || !!createProjectForm.errors.state"
                                @update:model-value="handleStateChange($event)"
                            />
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-6 gap-x-4">
                            <div class="flex flex-col items-center justify-center w-full h-full">

                            </div>
                        </div>
                        <div class="mb-2 mt-5" v-if="createSettings.attributes && hasProperties">
                            <ProjectPropertiesChecklist
                                :form="createProjectForm"
                                :categories="categories"
                                :genres="genres"
                                :sectors="sectors"
                            />
                        </div>
                        <div class="mb-2">
                            <div class="font-semibold text-sm mb-3">{{ t('Projects of the group') }}</div>
                            <div v-if="projectGroupProjects.length > 0" class="mb-4 flex items-center flex-wrap gap-2">
                                <div v-for="(groupProject, index) in projectGroupProjects" :key="groupProject.id" class="inline-flex items-center gap-x-1.5 px-3 py-1.5 rounded-full border border-border bg-surface-sunken text-sm">
                                    <span>{{ groupProject.name }}</span>
                                    <button type="button" @click="deleteProjectFromProjectGroup(index)">
                                        <IconX class="h-4 w-4 text-text-subtle hover:text-danger" />
                                    </button>
                                </div>
                            </div>
                            <div class="relative w-full">
                                <ProjectSearch :noProjectGroups="createProjectGroup" @project-selected="addProjectToProjectGroup" v-model="projectGroupQuery" />
                            </div>
                        </div>

                        <LastedProjects
                            :limit="10"
                            @select="handleOpenProject"
                            without-group
                        />

                        <div class="w-full flex items-center justify-end gap-x-4 mt-5">

                            <BaseUIButton label="Set up events" is-add-button use-translation icon="IconCalendarMonth" v-if="!project" :processing="createProjectForm.processing" @click="addProject(true)"/>
                            <BaseUIButton :label="project ? t('Save') : t('Create')" is-add-button use-translation :processing="createProjectForm.processing" @click="addProject(false)"/>
                        </div>

                    </div>
                </div>
            </div>
    </ArtworkBaseModal>
</template>

<script setup>
import Input from "@/Layouts/Components/InputComponent.vue";
import Button from "@/Jetstream/Button.vue";
import ProjectPropertiesChecklist from "@/Layouts/Components/ProjectPropertiesChecklist.vue";
import {router, useForm} from "@inertiajs/vue3";
import axios from "axios";
import UserSearch from "@/Components/SearchBars/UserSearch.vue";
import KeyVisual from "@/Components/Uploads/KeyVisual.vue";
import ProjectSearch from "@/Components/SearchBars/ProjectSearch.vue";
import BaseButton from "@/Layouts/Components/General/Buttons/BaseButton.vue";
import IconSelector from "@/Components/Icon/IconSelector.vue";
import ColorPickerComponent from "@/Components/Globale/ColorPickerComponent.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import { ref, reactive, computed, watch, defineProps, defineEmits } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { usePermission } from '@/Composeables/Permission.js';
import { useTranslation } from '@/Composeables/Translation.js';
import {IconX} from "@tabler/icons-vue";
import BasePageTitle from "@/Artwork/Titles/BasePageTitle.vue";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import SwitchDualLabel from "@/Artwork/Toggles/SwitchDualLabel.vue";
import LastedProjects from "@/Artwork/LastedProjects.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import ToolTipComponent from "@/Components/ToolTips/ToolTipComponent.vue";
import CrmArtistLinkManager from "@/Components/Crm/CrmArtistLinkManager.vue";
import ProjectTypeChangeConfirmModal from "@/Layouts/Components/ProjectTypeChangeConfirmModal.vue";
import ProjectStateSelect from "@/Layouts/Components/ProjectStateSelect.vue";
import ProjectSimilarNamesHint from "@/Layouts/Components/ProjectSimilarNamesHint.vue";
import { planningStateChangePrompt } from "@/Layouts/Components/projectPlanningStateChange.js";
import { projectCreateFormSnapshot } from "@/Layouts/Components/projectCreateFormSnapshot.js";

// Define props
const props = defineProps({
    show: Boolean,
    categories: Array,
    genres: Array,
    sectors: Array,
    projectGroups: Array,
    states: Array,
    createSettings: Object,
    project: Object,
    selectedGroup: {
        type: Object,
        default: null,
        required: false,
    },
    // null = Aufrufer kennt die Unterprojekte nicht (z. B. Projektübersicht) → werden nachgeladen
    projectsOfGroup: {
        type: Array,
        default: null,
        required: false,
    },
});

// Define emits
const emit = defineEmits(['closeCreateProjectModal', 'dropFeedback', 'openProjectStateChangeModal', 'openProjectPlanningStateChangeModal']);

// Setup composables
const page = usePage();
const { can, hasAdminRole } = usePermission(page.props);
// Das folgende Termin-Modal (BulkBody) bucht direkt – reines Anfragerecht reicht dort nicht (hasCreateEventsPermission)
const canSetUpEvents = can('create events without request')
    || can('can edit planning calendar')
    || hasAdminRole()
    || (!!page.props.event_direct_booking_only && can('request room occupancy'));
const t = useTranslation();

// Color helper functions
const backgroundColorWithOpacity = (color, percent = 15) => {
    if (!color) return `rgba(255, 255, 255, ${percent / 100})`;
    return `rgba(${parseInt(color.slice(-6, -4), 16)}, ${parseInt(color.slice(-4, -2), 16)}, ${parseInt(color.slice(-2), 16)}, ${percent / 100})`;
};

const calculateLuminance = (color) => {
    let rgb;
    if (color.startsWith('rgb')) {
        // Convert "rgb(r, g, b)" or "rgba(r, g, b, a)" to hex format
        rgb = color.match(/\d+/g).slice(0, 3).map(Number);
    } else {
        rgb = [
            parseInt(color.slice(1, 3), 16),
            parseInt(color.slice(3, 5), 16),
            parseInt(color.slice(5, 7), 16),
        ];
    }
    const [r, g, b] = rgb.map(v => v / 255);
    const a = [r, g, b].map(v => v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4));
    return 0.2126 * a[0] + 0.7152 * a[1] + 0.0722 * a[2];
};

const isDarkColor = (color) => {
    return calculateLuminance(color) < 0.5;
};

const TextColorWithDarken = (color, percent = 75) => {
    if (!color) return 'rgb(180, 180, 180)';
    return `rgb(${Math.max(0, parseInt(color.slice(-6, -4), 16) - percent)}, ${Math.max(0, parseInt(color.slice(-4, -2), 16) - percent)}, ${Math.max(0, parseInt(color.slice(-2), 16) - percent)})`;
};

// Reactive state
const isCreateProjectTab = ref(true);
const isCreateProjectGroupTab = ref(false);
const addToProjectGroup = ref(props.project ? !!props.project?.groups[0] : props.selectedGroup ? !!props.selectedGroup : false);
const createProjectForm = useForm({
    name: props.project ? props.project.name : '',
    artists: props.project ? props.project.artists : '',
    // null = Feld nicht anfassen (Backend synct nur bei Array); wird von
    // CrmArtistLinkManager nach dem Laden der Verknüpfungen gesetzt
    crm_artist_contact_ids: null,
    assignedSectorIds: props.project ? props.project?.sectors?.map(sector => sector.id) : [],
    assignedCategoryIds: props.project ? props.project?.categories?.map(category => category.id) : [],
    assignedGenreIds: props.project ? props.project?.genres?.map(genre => genre.id) : [],
    mainCategoryId: props.project ? (props.project?.categories?.find(c => c.pivot?.is_main)?.id ?? null) : null,
    mainGenreId: props.project ? (props.project?.genres?.find(g => g.pivot?.is_main)?.id ?? null) : null,
    mainSectorId: props.project ? (props.project?.sectors?.find(s => s.pivot?.is_main)?.id ?? null) : null,
    isGroup: props.project ? props.project.is_group : false,
    projects: [],
    selectedGroup: props.project ? props.project?.groups[0] : props.selectedGroup ? props.selectedGroup : null,
    budget_deadline: props.project ? props.project.budget_deadline : '',
    state: null,
    assignedUsers: [],
    cost_center: props.project ? props.project?.cost_center?.name : '',
    icon: props.project ? props.project.icon : null,
    color: props.project ? props.project.color : null,
    marked_as_done: props.project ? props.project.marked_as_done : false,
});
const projectGroupProjects = ref(props.project?.is_group && props.projectsOfGroup?.length > 0 ? [...props.projectsOfGroup] : []);
// Solange die Unterprojekte einer bestehenden Gruppe unbekannt sind, wird "projects" nicht gesendet:
// ein leeres Array hätte beim Speichern alle Projekte aus der Gruppe entfernt.
const groupProjectsKnown = ref(!props.project?.is_group || Array.isArray(props.projectsOfGroup));
if (!groupProjectsKnown.value) {
    axios.get(route('project.groupProjectNames', props.project.id))
        .then(({ data }) => {
            keepUnsavedBaseline(() => {
                const addedMeanwhile = projectGroupProjects.value.filter((p) => !data.some((d) => d.id === p.id));
                projectGroupProjects.value = [...data, ...addedMeanwhile];
                groupProjectsKnown.value = true;
            });
        })
        .catch(() => {});
}
const projectGroupSearchResults = ref([]);
const projectGroupQuery = ref('');
const selectedState = ref(props.project && props.project.state && props.states ? props.states.find(state => state.id === (typeof props.project.state === 'object' ? props.project.state.id : props.project.state)) : null);
const selectedStateObject = ref(props.project ? props.project?.state : null);
const initialState = props.project && props.project.state ? props.states?.find(state => state.id === (typeof props.project.state === 'object' ? props.project.state.id : props.project.state)) ?? null : null;
const assignedUsers = ref(props.project ? props.project.manager_users ? props.project.manager_users : [] : []);
const keyVisualForm = useForm({
    keyVisual: null,
});
const uploadKeyVisualFeedback = ref("");
const createProjectGroup = ref(false);
const showInvalidProjectNameHelpText = ref(false);
const showInvalidProjectStateHelpText = ref(false);
// Pflicht bei Neuanlage UND Basisdaten-Edit (der Edit-Pfad speichert den Status via updateProjectState)
const isStateRequired = computed(() => props.createSettings?.state && props.createSettings?.state_required);
watch(selectedState, (state) => {
    if (state) {
        showInvalidProjectStateHelpText.value = false;
    }
});
const hasProperties = computed(() => {
    return (props.genres?.length > 0 || props.categories?.length > 0 || props.sectors?.length > 0);
});

// Ungespeicherte Eingaben: Schließen (Klick neben das Fenster, X) fragt erst nach
const currentSnapshot = () => projectCreateFormSnapshot({
    form: createProjectForm,
    assignedUsers: assignedUsers.value,
    selectedState: selectedState.value,
    projectGroupProjects: projectGroupProjects.value,
    addToProjectGroup: addToProjectGroup.value,
    createProjectGroup: createProjectGroup.value,
});
let savedSnapshot = currentSnapshot();
const hasUnsavedInput = () => currentSnapshot() !== savedSnapshot;
const showDiscardConfirmation = ref(false);

/** Nachgeladene Ausgangswerte sind keine Eingabe: der Vergleichsstand zieht mit, solange nichts getippt wurde */
const keepUnsavedBaseline = (applyLoadedValues) => {
    const hadUnsavedInput = hasUnsavedInput();
    applyLoadedValues();
    if (!hadUnsavedInput) {
        savedSnapshot = currentSnapshot();
    }
};

// Die erste Meldung der Verknüpfungen ist der geladene Stand, jede weitere eine Eingabe
let crmArtistContactsLoaded = false;
const setCrmArtistContactIds = (contactIds) => {
    if (crmArtistContactsLoaded) {
        createProjectForm.crm_artist_contact_ids = contactIds;
        return;
    }
    crmArtistContactsLoaded = true;
    keepUnsavedBaseline(() => createProjectForm.crm_artist_contact_ids = contactIds);
};

const requestClose = () => {
    if (createProjectForm.processing) {
        return;
    }
    if (hasUnsavedInput()) {
        showDiscardConfirmation.value = true;
        return;
    }
    emit('closeCreateProjectModal');
};

const confirmDiscard = () => {
    showDiscardConfirmation.value = false;
    emit('closeCreateProjectModal');
};

// Computed properties
const tabs = computed(() => {
    return [
        {
            name: t('Projects'),
            current: isCreateProjectTab.value
        },
        {
            name: t('Project group'),
            current: isCreateProjectGroupTab.value
        },
    ];
});

// Methods
// Suche liefert first_name/last_name, Edit-Prefill (manager_users) full_name — name existiert an Usern nicht
const managerDisplayName = (user) => {
    if (user.full_name) {
        return user.full_name;
    }
    const name = `${user.first_name ?? ''} ${user.last_name ?? ''}`.trim();
    return name || user.provider_name || '';
};

const addUserToProject = (user) => {
    // check if user is already in the list
    if (!assignedUsers.value.find(assignedUser => assignedUser.id === user.id)) {
        assignedUsers.value.push(user);
    }
};

const removeUserFromProject = (index) => {
    assignedUsers.value.splice(index, 1);
};

const changeTab = (selectedTab) => {
    if (selectedTab.name === t('Projects')) {
        isCreateProjectTab.value = true;
        isCreateProjectGroupTab.value = false;
        createProjectForm.isGroup = false;
    } else {
        isCreateProjectGroupTab.value = true;
        isCreateProjectTab.value = false;
        createProjectForm.isGroup = true;
    }
};

const addIconToForm = (icon) => {
    createProjectForm.icon = icon;
};

const addColorToProject = (color) => {
    createProjectForm.color = color;
};

// Hinweis auf gleich- oder ähnlich benannte Projekte/Gruppen (nur bei Neuanlage, nur einer ist sichtbar)
const projectSimilarNamesHint = ref(null);
const groupSimilarNamesHint = ref(null);
const checkingSimilarNames = ref(false);

const confirmSimilarNames = async () => {
    const hint = createProjectGroup.value ? groupSimilarNamesHint.value : projectSimilarNamesHint.value;
    if (props.project || !hint) {
        return true;
    }
    checkingSimilarNames.value = true;
    try {
        return await hint.confirmBeforeCreate();
    } finally {
        checkingSimilarNames.value = false;
    }
};

const addProject = async (bool) => {
    // Doppelklick auf „Anlegen" erzeugte sonst zwei Projekte
    if (createProjectForm.processing || checkingSimilarNames.value) {
        return;
    }
    if (createProjectForm.name === '') {
        showInvalidProjectNameHelpText.value = true;
        return;
    }

    if (isStateRequired.value && !selectedState.value) {
        showInvalidProjectStateHelpText.value = true;
        return;
    }

    if (!(await confirmSimilarNames())) {
        return;
    }

    // Zuweisen statt anhängen: nach einem fehlgeschlagenen Versuch standen die Projekte sonst doppelt drin
    createProjectForm.projects = groupProjectsKnown.value
        ? projectGroupProjects.value.map((projectToAdd) => projectToAdd.id)
        : null;

    createProjectForm.assignedUsers = assignedUsers.value?.map(user => user.id);
    createProjectForm.state = selectedState.value ? selectedState.value.id : null;

    if (createProjectGroup.value) {
        createProjectForm.isGroup = true;
    }

    if (props.project) {
        createProjectForm.patch(
            route('projects.update', props.project.id), {
                onSuccess: () => {
                    const planningPrompt = planningStateChangePrompt(initialState, selectedState.value);
                    if (planningPrompt === 'fromPlanning') {
                        emit('openProjectStateChangeModal', props.project);
                    } else if (planningPrompt === 'toPlanning') {
                        emit('openProjectPlanningStateChangeModal', props.project);
                    }
                    emit('closeCreateProjectModal', bool);
                }
            }
        );
    } else {
        createProjectForm.post(
            route('projects.store'), {
                onSuccess: () => {
                    emit('closeCreateProjectModal', bool);
                    emit('dropFeedback');
                }
            }
        );
    }
};

function handleOpenProject(p) {
    addProjectToProjectGroup(p)
}

const addProjectToProjectGroup = (project) => {
    if (!projectGroupProjects.value.find(p => p.id === project.id)) {
        projectGroupProjects.value.push(project);
    }
};

const deleteProjectFromProjectGroup = (index) => {
    projectGroupProjects.value.splice(index, 1);
};

const showProjectTypeChangeConfirm = ref(false);
const projectTypeChangeProcessing = ref(false);

// Modal danach schließen: das Formular (isGroup, Unterprojekte) beruht noch auf dem alten Typ
const changeProjectType = () => {
    if (projectTypeChangeProcessing.value) {
        return;
    }
    router.patch(route('projects.update.type', props.project.id), {
        is_group: !props.project.is_group,
    }, {
        preserveScroll: true,
        onStart: () => projectTypeChangeProcessing.value = true,
        onFinish: () => projectTypeChangeProcessing.value = false,
        onSuccess: () => {
            showProjectTypeChangeConfirm.value = false;
            emit('closeCreateProjectModal', false);
        },
    });
};

const handleStateChange = (stateId) => {
    // Find the state object by ID and update selectedStateObject
    selectedStateObject.value = props.states.find(state => state.id === stateId) || null;
};
</script>
