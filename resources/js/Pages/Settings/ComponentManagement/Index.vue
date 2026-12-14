<template>
    <ProjectSettingsHeader
        :title="$t('Component Settings')"
        :description="$t('Create the building blocks for project tabs, the print layout and the project overview.')"
    >
        <template #actions>
            <BaseUIButton
                variant="primary"
                icon="IconCirclePlus"
                label="Create a new component"
                @click="editing = {component: null}"
            />
        </template>

        <SettingsGuideBanner
            storage-key="settings-guide.project.components"
            title="How does this area work?"
            :paragraphs="[
                'Only the building blocks are created here — they become visible once you place them in the tab settings, the print layout or the project overview builder.',
                'The builder chain: create building blocks in the component settings, build the project detail page in the tab settings, arrange the blocks for the PDF in the print layout, and turn them into columns of the project list in the overview builder. All four use the same component pool with different filters — that is why you do not see every component everywhere.',
                '“Not placed anywhere yet” means the component exists but is not visible in any project.',
                'Deleting a component also removes all values already entered in projects.',
            ]"
        />

        <SettingsCard
            class="mt-4"
            :title="$t('Components')"
            :description="$t('System components ship with the program: their permissions can be adjusted, but they cannot be deleted.')"
            :count="rows.length"
        >
            <div class="flex flex-wrap items-center gap-3">
                <div class="w-full max-w-md">
                    <BaseInput
                        id="component-search"
                        v-model="query"
                        label="Search components"
                        :show-label="false"
                        :placeholder="$t('Search components')"
                        is-small
                    />
                </div>
            </div>
            <SettingsFilterChips
                class="mt-3"
                :model-value="activeFilter"
                :options="filterOptions"
                :label="$t('Filter by component type')"
                @update:model-value="filter = $event"
            />

            <ul
                v-if="visibleRows.length > 0"
                class="mt-4 divide-y divide-border-subtle border-y border-border-subtle"
            >
                <SettingsRow
                    v-for="row in visibleRows"
                    :key="row.key"
                    :name="row.displayName"
                    :clickable="Boolean(row.id)"
                    :data-component-row="row.id"
                    @open="editing = {component: row}"
                >
                    <template #leading>
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-md bg-surface-sunken text-text-subtle">
                            <PropertyIcon :name="iconOf(row)" class="size-4.5" aria-hidden="true" />
                        </span>
                    </template>
                    <template #chips>
                        <BaseChip>{{ row.typeLabel }}</BaseChip>
                        <BaseChip v-if="row.special" variant="accent">{{ $t('System component') }}</BaseChip>
                    </template>
                    <template #meta>
                        <span
                            v-if="row.usages.length > 0"
                            v-tooltip.top="{ value: usageTooltip(row), class: 'aw-tooltip' }"
                            class="cursor-help underline decoration-dotted underline-offset-2"
                        >
                            {{ usageText(row) }}
                        </span>
                        <span v-else>{{ $t('Not placed anywhere yet') }}</span>
                        <template v-if="row.type === 'DisclosureComponent' && row.data?.label">
                            <span aria-hidden="true">·</span>
                            <span>{{ $t('Title in the project: {title}', {title: row.data.label}) }}</span>
                        </template>
                        <template v-if="row.data?.height">
                            <span aria-hidden="true">·</span>
                            <span>{{ row.data.height }} {{ $t('Pixel') }}</span>
                        </template>
                        <template v-if="row.data?.title_size">
                            <span aria-hidden="true">·</span>
                            <span>{{ row.data.title_size }} {{ $t('Pixel') }}</span>
                        </template>
                    </template>
                    <template #actions>
                        <SettingsRowAction
                            icon="IconEdit"
                            :label="$t('Edit')"
                            :subject="row.displayName"
                            :disabled="!row.id"
                            @click="editing = {component: row}"
                        />
                        <SettingsRowAction
                            icon="IconTrash"
                            :label="$t('Delete')"
                            :subject="row.displayName"
                            danger
                            :disabled="row.special || !row.id"
                            :disabled-hint="$t('System components cannot be deleted.')"
                            @click="deleting = row"
                        />
                    </template>
                </SettingsRow>
            </ul>

            <SettingsListEmpty
                v-else
                class="mt-4"
                :text="$t('No components yet.')"
                :filtered-text="$t('No component matches your search or filter.')"
                :filtered="filtered"
                action-label="Create a new component"
                @reset="resetFilter"
                @action="editing = {component: null}"
            />

            <p v-if="filtered && visibleRows.length > 0" class="mt-3 text-xs text-text-subtle">
                {{ $t('{shown} of {total} components', {shown: visibleRows.length, total: rows.length}) }}
            </p>
        </SettingsCard>

        <ComponentModal
            v-if="editing"
            :key="editing.component?.id ?? 'new'"
            :show="true"
            :mode="editing.component ? 'edit' : 'create'"
            :tab-component-types="tabComponentTypes"
            :component-id="editing.component?.id ?? null"
            :other-names="otherNames"
            @close="editing = null"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete component')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteComponent"
            @closed="closeDelete"
        />
    </ProjectSettingsHeader>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ProjectSettingsHeader from '@/Pages/Settings/Components/ProjectSettingsHeader.vue'
import ComponentModal from '@/Pages/Settings/ComponentManagement/Components/ComponentModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import SettingsFilterChips from '@/Artwork/Settings/SettingsFilterChips.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {showAppToast} from '@/Helper/appToast.js'
import {componentIcon} from '@/Pages/Projects/Tab/projectTabComponentRules.js'
import {
    FILTER_ALL,
    buildComponentRows,
    componentFilterOptions,
    filterComponentRows,
    firstError,
    usageLines,
    usageSummary,
    validFilter,
} from '@/Pages/Settings/ComponentManagement/componentSettingsList.js'

defineOptions({name: 'ComponentSettingsIndex'})

const props = defineProps({
    /** Eigene Komponenten, nach Typ gruppiert */
    components: {type: Object, default: () => ({})},
    /** Feste Systemkomponenten */
    componentsSpecial: {type: Array, default: () => []},
    tabComponentTypes: {type: Object, default: () => ({})},
    /** component_id => Einsatzorte [{tab, folder, sidebar}] */
    componentUsages: {type: Object, default: () => ({})},
})

const {t} = useI18n()

// --- Liste, Filter und Suche ------------------------------------------------------------------
const rows = computed(() => buildComponentRows(props.components, props.componentsSpecial, props.componentUsages, t))

const query = ref('')
const filter = ref(FILTER_ALL)

const filterOptions = computed(() => componentFilterOptions(rows.value, {
    all: t('All'),
    system: t('System components'),
    unused: t('Not used'),
}))
// Der letzte Eintrag eines Typs kann gelöscht worden sein: dann gilt wieder „alle“
const activeFilter = computed(() => validFilter(filter.value, filterOptions.value))
const visibleRows = computed(() => filterComponentRows(rows.value, activeFilter.value, query.value))
const filtered = computed(() => query.value.trim() !== '' || activeFilter.value !== FILTER_ALL)

function resetFilter() {
    query.value = ''
    filter.value = FILTER_ALL
}

function iconOf(row) {
    return componentIcon(row.type) ?? 'IconPuzzle'
}

function usageText(row) {
    const {total, tabs} = usageSummary(row.usages)
    const text = t('Used in {count} tabs', {count: tabs}, tabs)
    // Mehrfach im selben Tab (Ordner, Seitenleiste): die Zahl der Platzierungen dazu
    return total === tabs ? text : text + ' (' + t('{count} placements', {count: total}, total) + ')'
}

function usageTooltip(row) {
    return usageLines(row.usages, {folder: t('Folder'), sidebar: t('Sidebar')}).join('\n')
}

// --- Anlegen und Bearbeiten -------------------------------------------------------------------
const editing = ref(null)

/** Namen der übrigen eigenen Komponenten für die Dublettenprüfung im Dialog */
const otherNames = computed(() => rows.value
    .filter((row) => !row.special && row.id !== (editing.value?.component?.id ?? null))
    .map((row) => row.displayName))

// --- Löschen ----------------------------------------------------------------------------------
const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const {total} = usageSummary(deleting.value.usages)
    const text = t(
        'The component “{name}” is deleted permanently, together with all values entered for it in projects.',
        {name: deleting.value.displayName},
    )
    if (total === 0) {
        return text + ' ' + t('It is not placed anywhere.')
    }
    return text + ' ' + t('It is removed from {count} places.', {count: total}, total)
})

function closeDelete() {
    if (!deletingInProgress.value) {
        deleting.value = null
    }
}

function deleteComponent() {
    if (!deleting.value?.id || deletingInProgress.value) {
        return
    }
    router.delete(route('component.destroy', {component: deleting.value.id}), {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            deletingInProgress.value = true
        },
        onSuccess: () => {
            showAppToast('success', t('Component deleted'))
        },
        onError: (errors) => {
            showAppToast('error', firstError(errors) || t('The component could not be deleted.'))
        },
        onFinish: () => {
            deletingInProgress.value = false
            deleting.value = null
        },
    })
}
</script>
