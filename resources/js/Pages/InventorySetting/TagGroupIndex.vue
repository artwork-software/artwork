<template>
    <InventorySettingsHeader
        :title="$t('Tags & Tag Groups')"
        :description="$t('Manage your inventory tags and tag groups to better organize and categorize your items.')"
    >
        <template #actions>
            <BaseUIButton variant="secondary" icon="IconFolderPlus" label="Add tag group" @click="editingGroup = {group: null}" />
            <BaseUIButton variant="primary" icon="IconCirclePlus" label="Add tag" @click="openCreateTag(null)" />
        </template>

        <SettingsGuideBanner
            variant="static"
            class="mb-4"
            title="How tags work"
            :paragraphs="[
                'Tags help you filter your inventory more precisely and control who is allowed to create, edit or delete tagged items.',
                'Tags of a group appear together in the inventory filter. Drag a tag by its handle to sort it within its group or to move it to another group.',
                'A restricted tag may only be used by the selected users and departments. It therefore needs at least one of them.',
            ]"
        />

        <div
            v-if="counts.invalid > 0"
            class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-warning-border bg-warning-surface px-4 py-3"
            data-tag-invalid-notice
        >
            <p class="min-w-0 text-sm text-text">
                {{ $t('{count} tags are restricted, but nobody is permitted to use them.', {count: counts.invalid}, counts.invalid) }}
            </p>
            <BaseUIButton
                v-if="filter.kind !== 'invalid'"
                variant="secondary"
                size="sm"
                hide-icon
                label="Show these tags"
                @click="filter.kind = 'invalid'"
            />
        </div>

        <div v-if="allTags.length > 0" class="mb-4 flex flex-wrap items-center gap-3">
            <div class="min-w-0 flex-1 basis-56 sm:max-w-md">
                <BaseInput
                    id="inventory-tag-search"
                    v-model="filter.query"
                    label="Search tags and groups"
                    :show-label="false"
                    :placeholder="$t('Search tags and groups')"
                    is-small
                />
            </div>
            <SettingsFilterChips v-model="filter.kind" :options="kindOptions" :label="$t('Filter tags')" />
        </div>

        <SettingsListEmpty
            v-if="allTags.length === 0 && groups.length === 0"
            :text="$t('No tags yet.')"
            action-label="Add tag"
            @action="openCreateTag(null)"
        />

        <SettingsListEmpty
            v-else-if="filtered && visibleTagCount === 0"
            :text="$t('No tags yet.')"
            :filtered-text="$t('No tag matches your search.')"
            filtered
            @reset="resetFilter"
        />

        <div v-else class="space-y-4">
            <draggable
                v-model="draggableGroups"
                item-key="id"
                handle=".group-drag-handle"
                ghost-class="opacity-50"
                :animation="150"
                :disabled="filtered || saving"
                class="grid grid-cols-1 items-start gap-4 xl:grid-cols-2"
                @end="persistGroupOrder"
            >
                <template #item="{ element: group }">
                    <SettingsCard :title="group.name" :count="group.tags.length" :data-tag-group="group.id">
                        <template #actions>
                            <span
                                class="inline-flex rounded p-1.5 text-text-subtle"
                                :class="filtered
                                    ? 'cursor-not-allowed opacity-30'
                                    : 'group-drag-handle cursor-grab hover:bg-surface-sunken active:cursor-grabbing'"
                                v-tooltip.top="{ value: filtered ? $t('The order can only be changed without search and filter.') : $t('Drag to reorder'), class: 'aw-tooltip' }"
                            >
                                <PropertyIcon name="IconGripVertical" class="size-5" aria-hidden="true" />
                            </span>
                            <SettingsRowAction icon="IconCirclePlus" :label="$t('Add tag')" :subject="group.name" @click="openCreateTag(group.id)" />
                            <SettingsRowAction icon="IconEdit" :label="$t('Rename')" :subject="group.name" @click="editingGroup = {group}" />
                            <SettingsRowAction icon="IconTrash" :label="$t('Delete')" :subject="group.name" danger @click="deletingGroup = group" />
                        </template>

                        <TagContainerList
                            :tags="visibleTags(group, filter)"
                            :container-id="group.id"
                            :sortable="!filtered"
                            :disabled="saving"
                            :empty-text="$t(filtered ? 'No tag of this group matches your search.' : 'No tags in this group yet. Drag a tag here or add a new one.')"
                            @update:tags="setTags(group, $event)"
                            @change="onTagsChange(group, $event)"
                            @edit="editingTag = {tag: $event}"
                            @delete="deletingTag = $event"
                        />
                    </SettingsCard>
                </template>
            </draggable>

            <SettingsCard
                v-if="!filtered || visibleTags(ungrouped, filter).length > 0"
                :title="$t('Ungrouped tags')"
                :description="$t('Tags without a group will still be available in filters, but are not grouped.')"
                :count="ungrouped.tags.length"
                data-tag-group="ungrouped"
            >
                <TagContainerList
                    :tags="visibleTags(ungrouped, filter)"
                    :sortable="!filtered"
                    :disabled="saving"
                    :empty-text="$t('Every tag belongs to a group. Drag a tag here to remove it from its group.')"
                    @update:tags="setTags(ungrouped, $event)"
                    @change="onTagsChange(ungrouped, $event)"
                    @edit="editingTag = {tag: $event}"
                    @delete="deletingTag = $event"
                />
            </SettingsCard>

            <p v-if="filtered" class="text-xs text-text-subtle">
                {{ $t('{shown} of {total} tags', {shown: visibleTagCount, total: allTags.length}) }}
                · {{ $t('The order can only be changed without search and filter.') }}
            </p>
        </div>

        <AddEditTagModal
            v-if="editingTag"
            :key="editingTag.tag?.id ?? 'new'"
            :tag="editingTag.tag"
            :tag-groups="groups"
            :initial-group-id="editingTag.groupId ?? null"
            :other-names="namesExcept(allTags, editingTag.tag?.id ?? null)"
            @close="editingTag = null"
        />

        <SettingsNameModal
            v-if="editingGroup"
            :key="'group-' + (editingGroup.group?.id ?? 'new')"
            :title="editingGroup.group ? 'Rename tag group' : 'Add tag group'"
            name-label="Tag group name"
            :initial-name="editingGroup.group?.name ?? ''"
            :other-names="namesExcept(groups, editingGroup.group?.id ?? null)"
            :error="groupForm.errors.name ?? ''"
            :processing="groupForm.processing"
            @save="saveGroup"
            @close="closeGroupEditing"
        />

        <ConfirmDeleteModal
            v-if="deletingTag"
            :title="$t('Delete tag')"
            :description="deleteTagDescription"
            :loading="deleteInProgress"
            @delete="deleteTag"
            @closed="deletingTag = null"
        />

        <ConfirmDeleteModal
            v-if="deletingGroup"
            :title="$t('Delete tag group')"
            :description="deleteGroupDescription"
            :loading="deleteInProgress"
            @delete="deleteGroup"
            @closed="deletingGroup = null"
        />
    </InventorySettingsHeader>
</template>

<script setup>
import {computed, reactive, ref, watch} from 'vue'
import {router, useForm} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import draggable from 'vuedraggable'
import InventorySettingsHeader from '@/Pages/InventorySetting/Components/InventorySettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import SettingsFilterChips from '@/Artwork/Settings/SettingsFilterChips.vue'
import SettingsNameModal from '@/Artwork/Settings/SettingsNameModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import AddEditTagModal from '@/Pages/InventorySetting/Components/AddEditTagModal.vue'
import TagContainerList from '@/Pages/InventorySetting/Components/Tags/TagContainerList.vue'
import {namesExcept} from '@/Artwork/Settings/settingsList.js'
import {showAppToast} from '@/Helper/appToast.js'
import {
    buildContainers,
    changesGroup,
    isFiltered,
    kindCounts,
    movePayload,
    visibleTags,
} from '@/Pages/InventorySetting/Components/Tags/tagList.js'

const props = defineProps({
    /** Gruppen in ihrer Reihenfolge */
    tagGroups: {type: [Array, Object], default: () => []},
    /** Alle Tags mit Berechtigten und articles_count */
    tags: {type: Array, default: () => []},
})

const {t} = useI18n()

const normalizedGroups = computed(() => (Array.isArray(props.tagGroups) ? props.tagGroups : (props.tagGroups?.data ?? [])))

// Lokaler Stand für das Ziehen: nach jeder Antwort des Servers und nach einem Fehlschlag neu aufgebaut
const groups = ref([])
const ungrouped = ref({id: null, name: '', tags: []})

function rebuildState() {
    const state = buildContainers(normalizedGroups.value, props.tags)
    groups.value = state.groups
    ungrouped.value = state.ungrouped
}

watch(() => [props.tagGroups, props.tags], rebuildState, {immediate: true})

const allTags = computed(() => [...groups.value.flatMap((group) => group.tags), ...ungrouped.value.tags])

// --- Suche und Filter ------------------------------------------------------------------
const filter = reactive({query: '', kind: 'all'})
const filtered = computed(() => isFiltered(filter))
const counts = computed(() => kindCounts(allTags.value))
const kindOptions = computed(() => [
    {value: 'all', label: t('All'), count: counts.value.all},
    {value: 'restricted', label: t('Restricted'), count: counts.value.restricted},
    ...(counts.value.invalid > 0 || filter.kind === 'invalid'
        ? [{value: 'invalid', label: t('Nobody permitted'), count: counts.value.invalid}]
        : []),
])
const visibleTagCount = computed(() => [...groups.value, ungrouped.value]
    .reduce((sum, container) => sum + visibleTags(container, filter).length, 0))

function resetFilter() {
    filter.query = ''
    filter.kind = 'all'
}

/** Gruppen für vuedraggable: bei Suche nur Gruppen mit Treffern, geschrieben wird nur ungefiltert */
const draggableGroups = computed({
    get: () => (filtered.value
        ? groups.value.filter((group) => visibleTags(group, filter).length > 0)
        : groups.value),
    set: (value) => {
        if (!filtered.value) {
            groups.value = value
        }
    },
})

// --- Ziehen ----------------------------------------------------------------------------
const saving = ref(false)

function setTags(container, tags) {
    if (!filtered.value) {
        container.tags = tags
    }
}

/**
 * Speichert die Anfrage eines Ziehvorgangs. Schlägt sie fehl, zeigt die Seite wieder den Stand
 * des Servers und meldet den Fehler.
 */
function persist(url, data, errorMessage, onSaved = null) {
    let saved = false
    router.post(url, data, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            saving.value = true
        },
        onSuccess: () => {
            saved = true
            onSaved?.()
        },
        onFinish: () => {
            saving.value = false
            if (!saved) {
                rebuildState()
                showAppToast('error', errorMessage)
            }
        },
    })
}

function onTagsChange(container, event) {
    const dropped = event.added ?? event.moved
    if (!dropped || filtered.value) {
        return
    }
    const tag = dropped.element
    const movedToOtherGroup = changesGroup(tag, container)
    const name = tag.name
    const groupName = container.name

    persist(
        route('settings.inventory-tags.move'),
        movePayload(tag, container),
        t('The tag could not be moved. The previous order has been restored.'),
        () => {
            if (!movedToOtherGroup) return
            showAppToast('success', container.id === null
                ? t('“{name}” no longer belongs to a group.', {name})
                : t('“{name}” moved to “{group}”.', {name, group: groupName}))
        },
    )
}

function persistGroupOrder(event) {
    if (filtered.value || event?.oldIndex === event?.newIndex) {
        return
    }
    persist(
        route('settings.inventory-tag-groups.reorder'),
        {ordered_ids: groups.value.map((group) => group.id)},
        t('The order could not be saved.'),
    )
}

// --- Tags anlegen und bearbeiten -------------------------------------------------------
const editingTag = ref(null)

function openCreateTag(groupId) {
    editingTag.value = {tag: null, groupId}
}

// --- Gruppen anlegen und umbenennen ----------------------------------------------------
const editingGroup = ref(null)
const groupForm = useForm({id: null, name: ''})

function closeGroupEditing() {
    editingGroup.value = null
    groupForm.clearErrors()
}

function saveGroup({name}) {
    const group = editingGroup.value.group
    groupForm.id = group?.id ?? null
    groupForm.name = name
    const options = {preserveScroll: true, onSuccess: closeGroupEditing}
    if (group) {
        groupForm.put(route('settings.inventory-tag-groups.update', {inventoryTagGroup: group.id}), options)
        return
    }
    groupForm.post(route('settings.inventory-tag-groups.store'), options)
}

// --- Löschen ---------------------------------------------------------------------------
const deletingTag = ref(null)
const deletingGroup = ref(null)
const deleteInProgress = ref(false)

const deleteTagDescription = computed(() => {
    const tag = deletingTag.value
    if (!tag) return ''
    const count = tag.articles_count ?? 0
    const text = t('The tag “{name}” is deleted permanently.', {name: tag.name})
    return count > 0
        ? text + ' ' + t('{count} articles lose this tag.', {count}, count)
        : text + ' ' + t('It is not used by any article.')
})

const deleteGroupDescription = computed(() => {
    const group = deletingGroup.value
    if (!group) return ''
    const count = group.tags.length
    const text = t('The tag group “{name}” is deleted permanently.', {name: group.name})
    return count > 0
        ? text + ' ' + t('Its {count} tags are kept and move to the tags without a group.', {count}, count)
        : text + ' ' + t('It contains no tags.')
})

function destroy(url, target) {
    if (deleteInProgress.value) return
    router.delete(url, {
        preserveScroll: true,
        onStart: () => {
            deleteInProgress.value = true
        },
        onFinish: () => {
            deleteInProgress.value = false
            target.value = null
        },
    })
}

function deleteTag() {
    destroy(route('settings.inventory-tags.destroy', {inventoryTag: deletingTag.value.id}), deletingTag)
}

function deleteGroup() {
    destroy(route('settings.inventory-tag-groups.destroy', {inventoryTagGroup: deletingGroup.value.id}), deletingGroup)
}
</script>
