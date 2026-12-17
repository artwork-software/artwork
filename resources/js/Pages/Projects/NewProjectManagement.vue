<template>
    <AppLayout :title="$t('Project overview')">
        <div class="w-full px-4 sm:px-6 md:px-6 lg:px-8 pt-6 relative">
            <!-- Headbar (neu): dunkles Band (CI »Bühnenlicht«) -->
            <ToolbarHeader
                band
                :icon="IconGeometry"
                :title="$t('Projects')"
                :description="projects.total + ' ' + $t('projects in total')"
                v-model="project_search"
                :search-enabled="true"
                :search-label="$t('Search for projects or their artists')"
                search-placeholder="Suche nach Projekten oder deren Künstler*innen"
                :search-tooltip="$t('Search')"
            >
                <template #actions>
                    <BaseFilter :only-icon="true" :left="false" white-background band dots-size="size-6" :use-full-button="true" :has-active-filters="hasActiveFilters">
                        <div class="w-full px-2 py-4">
                            <div class="flex items-center justify-between mb-2">
                                <div class="text-sm font-medium text-text-muted ">{{ $t('Filters') }}</div>
                                <button type="button" class="text-xs text-text-subtle hover:text-text-muted transition" @click="resetFilter">
                                    {{ $t('Deselect all') }}
                                </button>
                            </div>

                            <div class="space-y-3">
                                <!-- Filter nach Art -->
                                <div class="text-xs font-semibold text-text-subtle uppercase tracking-wide">{{ $t('Filter by type') }}</div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <label class="flex items-center gap-3 rounded-xl border border-border-subtle px-3 py-2">
                                        <input v-model="showProjectGroups" type="checkbox" class="size-4 accent-success" />
                                        <span class="text-sm text-text-muted ">{{ $t('Project groups') }}</span>
                                    </label>
                                    <label class="flex items-center gap-3 rounded-xl border border-border-subtle px-3 py-2">
                                        <input v-model="showProjects" type="checkbox" class="size-4 accent-success" />
                                        <span class="text-sm text-text-muted ">{{ $t('Projects') }}</span>
                                    </label>
                                </div>

                                <!-- Filter nach Zeit -->
                                <div class="text-xs font-semibold text-text-subtle uppercase tracking-wide pt-1">{{ $t('Filter by time') }}</div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <label class="flex items-center gap-3 rounded-xl border border-border-subtle px-3 py-2">
                                        <input v-model="showFutureProjects" type="checkbox" class="size-4 accent-success" />
                                        <span class="text-sm text-text-muted ">{{ $t('Show future projects') }}</span>
                                    </label>
                                    <label class="flex items-center gap-3 rounded-xl border border-border-subtle px-3 py-2">
                                        <input v-model="showExpiredProjects" type="checkbox" class="size-4 accent-success" />
                                        <span class="text-sm text-text-muted ">{{ $t('Show expired projects') }}</span>
                                    </label>
                                </div>

                                <!-- Sonstige Filter -->
                                <div class="text-xs font-semibold text-text-subtle uppercase tracking-wide pt-1">{{ $t('Other filters') }}</div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <label class="flex items-center gap-3 rounded-xl border border-border-subtle px-3 py-2">
                                        <input v-model="hideProjectsWithoutEvents" type="checkbox" class="size-4 accent-success" />
                                        <span class="text-sm text-text-muted ">{{ $t('Hide projects without events') }}</span>
                                    </label>
                                    <label class="flex items-center gap-3 rounded-xl border border-border-subtle px-3 py-2">
                                        <input v-model="showOnlyProjectsWithoutGroup" type="checkbox" class="size-4 accent-success" />
                                        <span class="text-sm text-text-muted ">{{ $t('Show only projects without group') }}</span>
                                    </label>
                                    <label class="flex items-center gap-3 rounded-xl border border-border-subtle px-3 py-2 sm:col-span-2">
                                        <input v-model="showOnlyMyProjects" type="checkbox" class="size-4 accent-success" />
                                        <span class="text-sm text-text-muted ">{{ $t('Only projects where you are in the project team') }}</span>
                                    </label>
                                    <label class="flex items-center gap-3 rounded-xl border border-border-subtle px-3 py-2 sm:col-span-2">
                                        <input v-model="showOnlyWithBiData" type="checkbox" class="size-4 accent-success" />
                                        <span class="text-sm text-text-muted ">{{ $t('Only productions with BI data') }}</span>
                                    </label>
                                </div>

                                <!-- States -->
                                <div class="border-t border-border-subtle pt-2">
                                    <button
                                        type="button"
                                        class="w-full flex items-center justify-between text-sm text-text-muted "
                                        @click="showProjectStateFilter = !showProjectStateFilter"
                                    >
                                        <span>{{ $t('Project status') }}</span>
                                        <IconChevronDown v-if="!showProjectStateFilter" class="h-5 w-5 text-text-subtle" />
                                        <IconChevronUp v-else class="h-5 w-5 text-text-subtle" />
                                    </button>
                                    <div v-if="showProjectStateFilter" class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <label v-for="state in computedStates" :key="state.id" class="flex items-center gap-3 rounded-xl border border-border-subtle px-3 py-2">
                                            <input v-model="state.clicked" type="checkbox" class="size-4 accent-success" />
                                            <span class="text-sm text-text-muted truncate">{{ state.name }}</span>
                                        </label>
                                    </div>
                                </div>

                                <!-- Kategorie, Genre, Bereich: jeder Filter für sich, kombinierbar -->
                                <div v-for="group in classificationFilterGroups" :key="group.key" class="border-t border-border-subtle pt-2">
                                    <button
                                        type="button"
                                        class="w-full flex items-center justify-between text-sm text-text-muted "
                                        @click="group.open = !group.open"
                                    >
                                        <span>
                                            {{ $t(group.label) }}
                                            <span v-if="group.selected.length" class="text-xs text-text-subtle">({{ group.selected.length }})</span>
                                        </span>
                                        <IconChevronDown v-if="!group.open" class="h-5 w-5 text-text-subtle" />
                                        <IconChevronUp v-else class="h-5 w-5 text-text-subtle" />
                                    </button>
                                    <div v-if="group.open" class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <label v-for="option in group.options" :key="option.id" class="flex items-center gap-3 rounded-xl border border-border-subtle px-3 py-2">
                                            <input v-model="group.selected" :value="option.id" type="checkbox" class="size-4 accent-success" />
                                            <span class="text-sm text-text-muted truncate">{{ option.name }}</span>
                                        </label>
                                    </div>
                                </div>

                                <div class="flex items-center justify-end">
                                    <button
                                        class="text-xs font-semibold text-accent-600 hover:text-accent-700 cursor-pointer transition"
                                        @click="applyFiltersAndSort()"
                                        type="button"
                                    >
                                        {{ $t('Apply') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </BaseFilter>

                    <!-- Sort --><div class="flex items-center">
                    <BaseMenu show-sort-icon white-icon dots-size="size-6" menu-width="w-72" :classes-button="bandIconButtonClasses">
                        <div class="flex items-center justify-between">
                            <div class="text-sm font-medium text-text-muted ">{{ $t('Sort by') }}</div>
                            <button type="button" class="text-xs text-text-subtle hover:text-text-muted transition" @click="resetSort()">
                                {{ $t('Reset') }}
                            </button>
                        </div>
                        <MenuItem v-for="projectSortEnumName in projectSortEnumNames" :key="projectSortEnumName" v-slot="{ active }">
                            <div
                                @click="sortBy = projectSortEnumName; applyFiltersAndSort()"
                                :class="[ active ? 'bg-accent-50 text-accent-600 ' : 'text-text-muted ',
                                        'cursor-pointer group flex items-center justify-between px-4 py-2 text-sm rounded-md'
                                      ]"
                            >
                                {{ getSortEnumTranslation(projectSortEnumName) }}
                                <IconCheck v-if="userProjectManagementSetting.sort_by === projectSortEnumName" class="w-5 h-5" />
                            </div>
                        </MenuItem>
                    </BaseMenu>
                </div>
                    <!-- Export -->
                    <button type="button" @click="openExportModal" v-if="canUseOverviewExports">
                        <ToolTipComponent :icon="IconFileExport" icon-size="size-6" white-icon :tooltip-text="$t('Export project list')" direction="bottom" :classes-button="bandIconButtonClasses" />
                    </button>

                    <!-- Bulk selection mode toggle -->
                    <button type="button" @click="toggleSelectionMode" v-if="role('artwork admin') || can('delete projects')">
                        <ToolTipComponent
                            :icon="IconChecklist"
                            icon-size="size-6"
                            white-icon
                            :tooltip-text="selectionMode ? $t('Exit selection mode') : $t('Select multiple projects')"
                            direction="bottom"
                            :classes-button="selectionMode ? bandIconButtonActiveClasses : bandIconButtonClasses"
                        />
                    </button>

                    <BaseUIButton label="New project" use-translation is-add-button on-band @click="openCreateProjectModal"  v-if="can('create and edit own project') || role('artwork admin')" />
                </template>
            </ToolbarHeader>

            <!-- Last visited -->
            <div class="my-5 flex items-center justify-between">
                <div class="flex items-center gap-2 pb-2" v-if="lastProject?.id && lastProjectCanEnter">
                    <div class="text-sm text-text-muted ">{{ $t('Last visited project') }}:</div>
                    <a
                        class="text-accent-600 text-sm font-semibold inline-flex items-center gap-1"
                        :href="route('projects.tab', { project: lastProject.id, projectTab: first_project_tab_id })"
                    >
                        <component :is="IconGeometry" class="size-4" />
                        <span class="truncate max-w-56">{{ lastProject.name }}</span>
                    </a>
                </div>
            </div>

            <!-- Header row -->
            <div class="overflow-x-auto">
                <div class="min-w-fit">
                    <div class="">
                        <div class="border-b border-border bg-surface-header px-3 py-1">
                            <div
                                class="grid items-center font-lexend font-semibold text-[11px] uppercase tracking-[0.08em] text-accent-600"
                                :style="`grid-template-columns: ${gridTemplateColumns}`"
                            >
                                <div
                                    v-for="component in components"
                                    :key="component.name"
                                    :class="['px-3 py-2', component.type === 'ActionsComponent' ? 'text-right' : 'text-left']"
                                >
                                    <span v-if="checkIfComponentIsVisible(component)" class="flex items-center gap-1.5 min-w-0">
                                        <span class="truncate">{{ $t(component.name) }}</span>
                                        <ToolTipComponent
                                            v-if="component.type === 'ProjectBudgetDeadlineComponent'"
                                            :tooltip-text="$t('This date is currently only relevant for the budget export by deadline in the project overview, to determine the point in time for which the budget is relevant.')"
                                            direction="bottom"
                                            icon="IconInfoCircle"
                                            icon-size="h-3.5 w-3.5"
                                        />
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- SKELETONS -->
                    <div v-if="isLoading" class="mt-3 space-y-2">
                        <div
                            v-for="n in skeletonCount"
                            :key="'sk-'+n"
                            class="rounded-xl border border-border-subtle bg-white/70 backdrop-blur overflow-hidden"
                        >
                            <div class="grid items-center" :style="`grid-template-columns: ${gridTemplateColumns}`">
                                <div v-for="i in skeletonCols" :key="i" class="px-3 py-3">
                                    <div class="h-4 w-[70%] rounded bg-border-subtle/70 animate-pulse"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Pinned -->
                    <div v-else-if="pinnedProjects?.length" class="divide-y divide-border-hairline">
                        <SingleProjectInManagement
                            v-for="project in pinnedProjects"
                            :key="project.id"
                            :project="project"
                            :components="components"
                            :categories="categories"
                            :genres="genres"
                            :sectors="sectors"
                            :states="states"
                            :project-groups="projectGroups"
                            :create-settings="createSettings"
                            :full-project="pinnedProjectsAll.find((p) => p.id === project.id)"
                            :grid-template-columns="gridTemplateColumns"
                            :selection-mode="selectionMode"
                            :selected="selectedProjectIds.includes(project.id)"
                            @toggle-selection="toggleProjectSelection"
                            v-memo="[project.id, project.updated_at, project.title, selectionMode, selectedProjectIds.includes(project.id)]"
                        />
                    </div>

                    <!-- List -->
                    <div v-if="!isLoading" class="divide-y divide-border-hairline">
                        <SingleProjectInManagement
                            v-for="project in projectComponents"
                            :key="project.id"
                            :project="project"
                            :components="components"
                            :categories="categories"
                            :genres="genres"
                            :sectors="sectors"
                            :states="states"
                            :project-groups="projectGroups"
                            :create-settings="createSettings"
                            :full-project="projects.data.find((p) => p.id === project.id)"
                            :grid-template-columns="gridTemplateColumns"
                            :selection-mode="selectionMode"
                            :selected="selectedProjectIds.includes(project.id)"
                            @toggle-selection="toggleProjectSelection"
                            v-memo="[project.id, project.updated_at, project.title, selectionMode, selectedProjectIds.includes(project.id)]"
                        />
                    </div>

                    <!-- Leere Liste: sagen, warum nichts da ist, und den nächsten Schritt anbieten -->
                    <EmptyState
                        v-if="showEmptyState"
                        class="m-4"
                        icon="IconGeometry"
                        data-testid="projects-empty-state"
                        :title="isNarrowed ? $t('No projects match your search or filters.') : $t('There are no projects yet.')"
                        :description="emptyStateDescription"
                        :action-label="emptyStateActionLabel"
                        @action="onEmptyStateAction"
                    />
                </div>
            </div>

            <!-- Paginator -->
            <div class="px-1 sm:px-0 pb-8 pt-6">
                <BasePaginator
                    :entities="projects"
                    property-name="projects"
                    :emit-update-entities-per-page="true"
                    @update-page="updatePage"
                    @update-entities-per-page="changeEntitiesPerPage"
                />
            </div>
        </div>

        <!-- Notifications & Modals -->
        <SideNotification v-if="dropFeedbackShown" type="project_create_success" @close="dropFeedbackShown = false" />

        <project-create-modal
            v-if="createProject"
            :show="createProject"
            :categories="categories"
            :genres="genres"
            :sectors="sectors"
            :project-groups="projectGroups"
            :states="states"
            :create-settings="createSettings"
            :project="null"
            @close-create-project-modal="closeCreateProjectModal"
            @drop-feedback="showDropFeedback"
        />

        <AddBulkEventsModal
            v-if="showAddBulkEventModal"
            @closed="showAddBulkEventModal = false"
            :project="myLastProject"
            :event_types="eventTypes"
            :rooms="rooms"
            :eventStatuses="eventStatuses"
        />

        <SuccessModal
            :show="showSuccessModal2"
            @closed="closeSuccessModal2"
            :title="$t('Project created')"
            :description="$t('The project was successfully created.')"
            :button="$t('Close')"
        />

        <project-history-component
            v-if="showProjectHistory"
            :project_id="selectedProjectId"
            @closed="closeProjectHistoryModal"
        />

        <export-modal
            v-if="showExportModal && canUseOverviewExports"
            @close="showExportModal = false"
            :enums="exportTabs"
            :configuration="getExportModalConfiguration()"
        />

        <!-- Selection-mode action bar (move selected projects to trash) — Band-Stil am unteren Rand -->
        <div v-if="selectionMode"
             class="fixed inset-x-0 bottom-4 z-30 pr-6 pl-20 print:hidden pointer-events-none">
            <div class="pointer-events-auto mx-auto flex max-w-screen-2xl items-center justify-between gap-4 rounded-lg bg-surface-inverse text-text-inverse shadow-overlay px-6 py-3">
                <label class="flex items-center gap-2 cursor-pointer text-sm text-text-inverse">
                    <input
                        type="checkbox"
                        :checked="allOnPageSelected"
                        @change="toggleSelectAllOnPage"
                        class="h-4 w-4 rounded border-white/40 bg-white/10 text-accent-500 focus:ring-accent-500 focus:ring-offset-surface-inverse cursor-pointer"
                    />
                    {{ $t('Select all on this page') }}
                    <span class="ml-2 text-text-inverse-muted">· {{ $t('{0} selected', [selectedProjectIds.length]) }}</span>
                </label>
                <div class="flex items-center gap-x-3">
                    <BaseUIButton variant="ghost" on-band hide-icon label="Cancel" use-translation @click="toggleSelectionMode" />
                    <BaseUIButton
                        variant="primary"
                        on-band
                        :icon="IconTrash"
                        label="Put in the trash"
                        use-translation
                        :disabled="selectedProjectIds.length === 0"
                        @click="openBulkDeleteModal"
                    />
                </div>
            </div>
        </div>

        <!-- Bulk delete confirmation -->
        <ArtworkBaseModal
            v-if="bulkDeleting"
            title="Delete selected projects"
            modal-size="sm:max-w-lg"
            @close="closeBulkDeleteModal"
        >
            <p class="text-sm text-text">
                {{ $t('Are you sure you want to move the {0} selected projects to the trash?', [selectedProjectIds.length]) }}
            </p>
            <template #footer>
                <BaseUIButton
                    label="No, not really"
                    is-cancel-button
                    hide-icon
                    :disabled="bulkDeleteProcessing"
                    @click="closeBulkDeleteModal"
                />
                <BaseUIButton
                    label="Delete"
                    variant="danger"
                    icon="IconTrash"
                    :processing="bulkDeleteProcessing"
                    :disabled="selectedProjectIds.length === 0"
                    @click="bulkDeleteProjects"
                />
            </template>
        </ArtworkBaseModal>
    </AppLayout>
</template>

<script setup>
import AppLayout from "@/Layouts/AppLayout.vue";
import { router, usePage } from "@inertiajs/vue3";
import axios from "axios";
import BaseFilter from "@/Layouts/Components/BaseFilter.vue";
import {
    IconCheck,
    IconChecklist,
    IconChevronDown,
    IconChevronUp, IconCirclePlus,
    IconFileExport,
    IconGeometry,
    IconSearch,
    IconTrash,
    IconX
} from "@tabler/icons-vue";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import ToolTipComponent from "@/Components/ToolTips/ToolTipComponent.vue";
import { usePermission } from "@/Composeables/Permission.js";
import { MenuItem, Switch, SwitchGroup } from "@headlessui/vue";
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from "vue";
import { useSortEnumTranslation } from "@/Composeables/SortEnumTranslation.js";
import BasePaginator from "@/Components/Paginate/BasePaginator.vue";
import ProjectHistoryComponent from "@/Layouts/Components/ProjectHistoryComponent.vue";
import SuccessModal from "@/Layouts/Components/General/SuccessModal.vue";
import ProjectCreateModal from "@/Layouts/Components/ProjectCreateModal.vue";
import AddBulkEventsModal from "@/Pages/Projects/Components/AddBulkEventsModal.vue";
import SideNotification from "@/Layouts/Components/General/SideNotification.vue";
import ExportModal from "@/Layouts/Components/Export/Modals/ExportModal.vue";
import debounce from "lodash.debounce";
import SingleProjectInManagement from "@/Pages/Projects/ProjectManagmentComponents/SingleProjectInManagement.vue";
import { useExportTabEnums } from "@/Layouts/Components/Export/Enums/ExportTabEnum.js";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BaseMenu from "@/Components/Menu/BaseMenu.vue";
import ToolbarHeader from "@/Artwork/Toolbar/ToolbarHeader.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import EmptyState from "@/Artwork/Feedback/EmptyState.vue";
import { useI18n } from "vue-i18n";

const { can, role, canSeeComponent } = usePermission(usePage().props);
const { t } = useI18n();
const { getSortEnumTranslation } = useSortEnumTranslation();
const exportTabEnums = useExportTabEnums();

const props = defineProps({
    components: { type: Object, required: true },
    projectComponents: { type: Object, required: true },
    projects: { type: Object, required: true },
    projectSortEnumNames: { type: Object, required: true },
    eventTypes: { type: Object, required: true },
    rooms: { type: Object, required: true },
    userProjectManagementSetting: { type: Object, required: true },
    eventStatuses: { type: Object, required: true },
    sectors: { type: Object, required: true },
    genres: { type: Object, required: true },
    categories: { type: Object, required: true },
    states: { type: Object, required: true },
    projectGroups: { type: Object, required: true },
    createSettings: { type: Object, required: true },
    first_project_tab_id: { type: Number, required: true },
    pinnedProjects: { type: Object, required: true },
    myLastProject: { type: Object, required: false },
    pinnedProjectsAll: { type: Object, required: true },
    lastProject: { type: Object, required: true },
    lastProjectCanEnter: { type: Boolean, required: false, default: true },
    entitiesPerPage: { type: Number, required: true },
});

// Icon-Buttons auf dem dunklen Toolbar-Band (CI »Bühnenlicht«)
const bandIconButtonClasses =
    'size-[30px] inline-flex items-center justify-center rounded-md bg-white/8 hover:bg-white/16 text-text-inverse ' +
    'transition-[background-color] duration-150 ease-out cursor-pointer';
const bandIconButtonActiveClasses =
    'size-[30px] inline-flex items-center justify-center rounded-md bg-accent-500 hover:bg-accent-600 text-text-inverse ' +
    'transition-[background-color] duration-150 ease-out cursor-pointer';

const project_search = ref(route().params.query);
const showProjectHistoryTab = ref(true);
const showSearchbar = ref(route().params.query?.length > 0);
const showSuccessModal2 = ref(false);
const showProjectHistory = ref(false);
const selectedProjectId = ref(null);
const createProject = ref(false);
const showExportModal = ref(false);
const page = ref(route().params.page ?? 1);
const perPage = ref(props.entitiesPerPage ?? 10);
const showAddBulkEventModal = ref(false);
const dropFeedbackShown = ref(null);
let dropFeedbackTimer = null;

// Rückmeldung nach dem Anlegen eines Projekts (ProjectCreateModal emittiert dropFeedback)
const showDropFeedback = () => {
    dropFeedbackShown.value = true;
    clearTimeout(dropFeedbackTimer);
    dropFeedbackTimer = setTimeout(() => {
        dropFeedbackShown.value = false;
    }, 3000);
};
onBeforeUnmount(() => clearTimeout(dropFeedbackTimer));

// Bulk selection (move multiple projects to trash)
const selectionMode = ref(false);
const selectedProjectIds = ref([]);
const bulkDeleting = ref(false);
const bulkDeleteProcessing = ref(false);
const pageProjectIds = computed(() => (props.projects?.data ?? []).map((p) => p.id));
const allOnPageSelected = computed(
    () => pageProjectIds.value.length > 0 && pageProjectIds.value.every((id) => selectedProjectIds.value.includes(id))
);
const toggleSelectionMode = () => {
    selectionMode.value = !selectionMode.value;
    if (!selectionMode.value) selectedProjectIds.value = [];
};
const toggleProjectSelection = (projectId) => {
    const i = selectedProjectIds.value.indexOf(projectId);
    if (i === -1) selectedProjectIds.value.push(projectId);
    else selectedProjectIds.value.splice(i, 1);
};
const toggleSelectAllOnPage = () => {
    if (allOnPageSelected.value) {
        selectedProjectIds.value = selectedProjectIds.value.filter((id) => !pageProjectIds.value.includes(id));
    } else {
        selectedProjectIds.value = [...new Set([...selectedProjectIds.value, ...pageProjectIds.value])];
    }
};
const openBulkDeleteModal = () => {
    if (selectedProjectIds.value.length) bulkDeleting.value = true;
};
const closeBulkDeleteModal = () => (bulkDeleting.value = false);
const bulkDeleteProjects = () => {
    if (bulkDeleteProcessing.value || selectedProjectIds.value.length === 0) return;
    bulkDeleteProcessing.value = true;
    router.delete(route("projects.bulk-destroy"), {
        data: {
            project_ids: selectedProjectIds.value,
            page: page.value,
            query: project_search.value,
        },
        preserveScroll: true,
        onSuccess: () => {
            selectedProjectIds.value = [];
            bulkDeleting.value = false;
            selectionMode.value = false;
        },
        onFinish: () => (bulkDeleteProcessing.value = false),
    });
};

// Loading-State für Skeletons
const isLoading = ref(false);
const skeletonCols = computed(() => props.components?.length ?? 6);
const skeletonCount = computed(() => Math.min(perPage.value || 10, 10)); // max. 10 Skeletons

// Settings
const userProjectManagementSetting = props.userProjectManagementSetting;
const showOnlyMyProjects = ref(userProjectManagementSetting?.project_filters.showOnlyMyProjects);
const showProjectGroups = ref(userProjectManagementSetting?.project_filters.showProjectGroups);
const showProjects = ref(userProjectManagementSetting?.project_filters.showProjects);
const showExpiredProjects = ref(userProjectManagementSetting?.project_filters.showExpiredProjects);
const showFutureProjects = ref(userProjectManagementSetting?.project_filters.showFutureProjects ?? false);
const hideProjectsWithoutEvents = ref(userProjectManagementSetting?.project_filters.hideProjectsWithoutEvents);
const showOnlyProjectsWithoutGroup = ref(userProjectManagementSetting?.project_filters.showOnlyProjectsWithoutGroup);
const showOnlyWithBiData = ref(userProjectManagementSetting?.project_filters.showOnlyWithBiData);
const sortBy = ref(userProjectManagementSetting?.sort_by === null ? undefined : userProjectManagementSetting?.sort_by);

const showProjectStateFilter = ref(true);

// Filter nach Kategorie, Genre und Bereich: Auswahl je Gruppe, am Konto gespeichert
const classificationFilterGroups = reactive(
    [
        {key: 'project_category_ids', label: 'Categories', options: props.categories},
        {key: 'project_genre_ids', label: 'Genres', options: props.genres},
        {key: 'project_sector_ids', label: 'Sectors', options: props.sectors},
    ].map((group) => {
        const selected = [...(userProjectManagementSetting?.[group.key] ?? [])];
        return {...group, options: Object.values(group.options ?? {}), selected, open: selected.length > 0};
    })
);
const classificationFilterPayload = () =>
    Object.fromEntries(classificationFilterGroups.map((group) => [group.key, group.selected]));

// Leerzustand der Liste: mit Suche/Filter "nichts gefunden" samt Zurücksetzen, sonst Erklärung und Anlegen
const canCreateProject = computed(() => can('create and edit own project') || role('artwork admin'));
const isNarrowed = computed(() => hasActiveFilters.value || Boolean(project_search.value));
const showEmptyState = computed(() => !isLoading.value
    && Object.keys(props.projectComponents ?? {}).length === 0
    && Object.keys(props.pinnedProjects ?? {}).length === 0);
const emptyStateDescription = computed(() => {
    if (isNarrowed.value) {
        return t('Change the search term or the filters to see more projects.');
    }
    const explanation = t('A project bundles events, team, budget and documents of a production.');
    return canCreateProject.value
        ? explanation
        : `${explanation} ${t('Creating projects needs the permission "{permission}".', {permission: t('Create own projects')})}`;
});
const emptyStateActionLabel = computed(() => {
    if (isNarrowed.value) {
        return project_search.value ? t('Reset search') : '';
    }
    return canCreateProject.value ? t('New project') : '';
});
const onEmptyStateAction = () => {
    if (isNarrowed.value) {
        project_search.value = "";
        return;
    }
    openCreateProjectModal();
};

const hasActiveFilters = computed(() => {
    return !!showOnlyMyProjects.value
        || !!showProjectGroups.value
        || !!showProjects.value
        || !!showExpiredProjects.value
        || !!showFutureProjects.value
        || !!hideProjectsWithoutEvents.value
        || !!showOnlyProjectsWithoutGroup.value
        || !!showOnlyWithBiData.value
        || props.states.some((s) => s.clicked)
        || classificationFilterGroups.some((group) => group.selected.length > 0);
});

// Grid wird 1x berechnet und an Zeilen weitergegeben → weniger Recalcs
// minmax: bisherige Fixbreite = Mindestbreite, Restplatz wächst proportional (fr);
// bei zu vielen Spalten greift weiterhin der overflow-x-Scroll (min-w-fit-Wrapper)
const gridTemplateColumns = computed(() =>
    props.components
        .map((component) => {
            if (component.type === "ProjectTitleComponent") return "minmax(20rem, 1.5fr)";
            if (component.type === "ActionsComponent") return "8rem";
            return "minmax(14rem, 1fr)";
        })
        .join(" ")
);

const checkIfComponentIsVisible = (component) => {
    if (component?.type === "ProjectTitleComponent" || component?.type === "ActionsComponent" || component?.type === null) return true;
    return canSeeComponent(component.component);
};

// Headbar Aktionen
const openCreateProjectModal = () => (createProject.value = true);
const closeCreateProjectModal = (showSuccessModalFlag) => {
    createProject.value = false;
    if (showSuccessModalFlag) showAddBulkEventModal.value = true;
};
const closeSearchbar = () => {
    showSearchbar.value = !showSearchbar.value;
    project_search.value = "";
};
const openSearchbar = () => {
    showSearchbar.value = !showSearchbar.value;
    nextTick(() => {
        if (showSearchbar.value) document.querySelector("#searchBarInput")?.focus();
    });
};
const closeSuccessModal2 = () => {
    showSuccessModal2.value = false;
    if (showSearchbar.value) closeSearchbar();
};
const closeProjectHistoryModal = () => {
    showProjectHistory.value = false;
    selectedProjectId.value = null;
};
const openExportModal = () => (showExportModal.value = true);

// Filter/Sort -> laden mit Skeleton.
// Gespeichert wird per axios und danach EINMAL gezielt nachgeladen. Vorher lief router.post:
// leere Antwort -> Redirect -> kompletter Index, anschließend noch einmal reloadProjects
// (doppelte Serverarbeit und doppelter Payload pro Klick).
const saveFilterAndReload = async (payload, resetPage) => {
    isLoading.value = true;
    try {
        await axios.post(route("projects.filter"), payload);
    } catch (error) {
        // Meldung kommt über den globalen Interceptor
        isLoading.value = false;
        return;
    }
    reloadProjects(resetPage);
};

const applyFiltersAndSort = (resetPage = true) => {
    saveFilterAndReload({
        project_state_ids: props.states.filter((s) => s.clicked).map((s) => s.id),
        ...classificationFilterPayload(),
        project_filters: {
            showOnlyMyProjects: getTruthyOrUndefined(showOnlyMyProjects.value),
            showProjectGroups: getTruthyOrUndefined(showProjectGroups.value),
            showProjects: getTruthyOrUndefined(showProjects.value),
            showExpiredProjects: getTruthyOrUndefined(showExpiredProjects.value),
            showFutureProjects: getTruthyOrUndefined(showFutureProjects.value),
            hideProjectsWithoutEvents: getTruthyOrUndefined(hideProjectsWithoutEvents.value),
            showOnlyProjectsWithoutGroup: getTruthyOrUndefined(showOnlyProjectsWithoutGroup.value),
            showOnlyWithBiData: getTruthyOrUndefined(showOnlyWithBiData.value),
        },
        sort: sortBy.value,
    }, resetPage);
};

const resetFilter = () => {
    showOnlyMyProjects.value = false;
    showProjectGroups.value = false;
    showProjects.value = false;
    showExpiredProjects.value = false;
    showFutureProjects.value = false;
    hideProjectsWithoutEvents.value = false;
    showOnlyProjectsWithoutGroup.value = false;
    showOnlyWithBiData.value = false;

    props.states.forEach((s) => (s.clicked = false));
    classificationFilterGroups.forEach((group) => (group.selected = []));

    saveFilterAndReload({sort: sortBy.value}, true);
};

const resetSort = () => {
    sortBy.value = undefined;
    applyFiltersAndSort();
};

const updatePage = (newPage, entitiesPerPage) => {
    page.value = newPage;
    perPage.value = entitiesPerPage;
    applyFiltersAndSort(false);
};

const changeEntitiesPerPage = (entitiesPerPage) => {
    perPage.value = entitiesPerPage;
    applyFiltersAndSort();
};

const getTruthyOrUndefined = (value) => (value ? 1 : undefined);

// Reload (wird von applyFiltersAndSort etc. getriggert)
const reloadProjects = (resetPage = true) => {
    router.reload({
        only: ["projects", "pinnedProjects", "projectComponents", "components", "pinnedProjectsAll"],
        data: {
            page: resetPage ? 1 : page.value,
            entitiesPerPage: perPage.value,
            query: project_search.value,
        },
        onStart: () => (isLoading.value = true),
        onFinish: () => (isLoading.value = false),
    });
};

// Debounced search
const reloadProjectsDebounced = debounce(reloadProjects, 800);
watch(project_search, () => reloadProjectsDebounced());

// Export-Konfig
// Recht "Exporte aus der Projektübersicht" steuert den ganzen Export-Button; Budget und Rollenmatrix
// lesen alle Projekte und brauchen zusätzlich das globale Leserecht (Budget auch den globalen Budgetzugriff)
const canUseOverviewExports = computed(() => role('artwork admin') || can('can export from project overview'));
const canReadAllProjects = computed(() => role('artwork admin') || can('view projects'));

const exportTabs = computed(() => {
    const tabs = [
        exportTabEnums.EXCEL_EVENT_LIST_EXPORT,
        exportTabEnums.EXCEL_CALENDAR_EXPORT,
        exportTabEnums.PROJECT_CONTENT_EXCEL_EXPORT,
        exportTabEnums.PROJECT_CONTENT_WORD_EXPORT,
    ];
    if (props.createSettings.budget_deadline && canReadAllProjects.value &&
        (role('artwork admin') || can('can manage global project budgets'))) {
        tabs.push(exportTabEnums.EXCEL_BUDGET_BY_BUDGET_DEADLINE_EXPORT);
    }
    if (canReadAllProjects.value) {
        tabs.push(exportTabEnums.EXCEL_PROJECT_ROLE_MATRIX_EXPORT);
    }
    return tabs;
});

const getExportModalConfiguration = () => ({
    [exportTabEnums.EXCEL_EVENT_LIST_EXPORT]: { show_artists: props.createSettings.show_artists },
});

// States (unverändert)
const computedStates = computed(() => {
    if (props.userProjectManagementSetting) {
        props.states.forEach((state) => {
            state.clicked = props.userProjectManagementSetting.project_state_ids.includes(state.id);
        });
    }
    return props.states;
});
</script>
