<template>
    <ProjectSettingsHeader
        :title="$t('BI Field Settings')"
        :description="$t('Setup checklist, audience categories and BI fields for Business Intelligence.')"
    >
        <template #actions>
            <BaseUIButton variant="primary" icon="IconCirclePlus" label="Create BI field" @click="openCreateModal" />
        </template>

        <SettingsGuideBanner
            storage-key="settings-guide.project.bi-fields"
            title="How does this area work?"
            :paragraphs="[
                'This tab bundles the BI setup: the checklist shows what the module still needs, audience categories structure how ticket numbers are recorded, BI fields are free additional fields for your projects.',
                'Everyone who may change the project settings can maintain this tab. BI tags are maintained under System → Events → BI tags.',
            ]"
        />

        <div class="mt-4 space-y-4">
            <BiSetupChecklist :items="setup" />

            <BiAudienceCategoryManager />

            <SettingsCard
                :title="$t('BI fields')"
                :description="$t('The order of this list is the order in the BI section of the project and in the BI export.')"
                :count="orderedFields.length"
            >
                <SettingsGuideBanner
                    class="mb-4"
                    variant="inline"
                    storage-key="settings-guide.project.bi-fields.fields"
                    title="What are BI fields?"
                    :paragraphs="[
                        'BI fields appear in the BI section of the project detail page and as extra columns in the BI export.',
                        'Drag the fields to change their order — it defines both the display order and the export order.',
                        'Only simple field types are available on purpose, so the values stay exportable.',
                    ]"
                />

                <draggable
                    v-if="orderedFields.length > 0"
                    v-model="orderedFields"
                    item-key="id"
                    handle=".drag-handle"
                    ghost-class="opacity-50"
                    tag="ul"
                    class="divide-y divide-border-subtle border-y border-border-subtle"
                    :disabled="reordering"
                    @end="saveOrder"
                >
                    <template #item="{ element }">
                        <SettingsRow
                            :name="element.name"
                            :sortable="true"
                            :data-bi-field-row="element.id"
                            @open="openEditModal(element)"
                        >
                            <template #leading>
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-md bg-surface-sunken text-text-subtle">
                                    <PropertyIcon :name="iconOf(element)" class="size-4.5" aria-hidden="true" />
                                </span>
                            </template>
                            <template #chips>
                                <BaseChip>{{ $t(element.type) }}</BaseChip>
                            </template>
                            <template #meta>
                                <span>{{ usageText(element) }}</span>
                            </template>
                            <template #actions>
                                <SettingsRowAction
                                    icon="IconEdit"
                                    :label="$t('Edit')"
                                    :subject="element.name"
                                    @click="openEditModal(element)"
                                />
                                <SettingsRowAction
                                    icon="IconTrash"
                                    :label="$t('Delete')"
                                    :subject="element.name"
                                    danger
                                    @click="fieldToDelete = element"
                                />
                            </template>
                        </SettingsRow>
                    </template>
                </draggable>

                <SettingsListEmpty
                    v-else
                    :text="$t('No BI fields created yet.')"
                    action-label="Create BI field"
                    @action="openCreateModal"
                />
            </SettingsCard>
        </div>

        <!-- Anlegen und Bearbeiten: die Erfolgsmeldung flasht der Server -->
        <ComponentModal
            v-if="showModal"
            :key="editingFieldId ?? 'new'"
            :show="showModal"
            :mode="modalMode"
            :tab-component-types="tabComponentTypes"
            :component-id="editingFieldId"
            :other-names="otherNames"
            show-route-name="bi.settings.show"
            store-route-name="bi.settings.store"
            update-route-name="bi.settings.update"
            created-message=""
            saved-message=""
            @close="closeModal"
        />

        <ConfirmDeleteModal
            v-if="fieldToDelete"
            :title="$t('Delete BI field')"
            :description="deleteDescription"
            :loading="deleting"
            @closed="closeDelete"
            @delete="deleteField"
        />
    </ProjectSettingsHeader>
</template>

<script setup>
import {computed, ref, watch} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import draggable from 'vuedraggable'
import ProjectSettingsHeader from '@/Pages/Settings/Components/ProjectSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import BiAudienceCategoryManager from '@/Pages/Settings/BiSettings/Components/BiAudienceCategoryManager.vue'
import BiSetupChecklist from '@/Pages/Settings/BiSettings/Components/BiSetupChecklist.vue'
import ComponentModal from '@/Pages/Settings/ComponentManagement/Components/ComponentModal.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {showAppToast} from '@/Helper/appToast.js'
import {componentIcon} from '@/Pages/Projects/Tab/projectTabComponentRules.js'
import {
    firstError,
    namesExcept,
    orderChanged,
    usageSummary,
} from '@/Pages/Settings/ComponentManagement/componentSettingsList.js'

defineOptions({name: 'BiSettingsIndex'})

const props = defineProps({
    biFields: {type: Array, default: () => []},
    /** component_id => Einsatzorte [{tab, folder, sidebar}] */
    fieldUsages: {type: Object, default: () => ({})},
    tabComponentTypes: {type: Object, default: () => ({})},
    // Einrichtungs-Checkliste (Status serverseitig ermittelt)
    setup: {type: Array, default: () => []},
})

const {t} = useI18n()

// Lokale Kopie für das Sortieren per Ziehen, nach jeder Server-Antwort neu aufgebaut
const orderedFields = ref([...props.biFields])
watch(() => props.biFields, (value) => {
    orderedFields.value = [...(value ?? [])]
})

function iconOf(field) {
    return componentIcon(field.type) ?? 'IconPuzzle'
}

function usageText(field) {
    const {tabs} = usageSummary(props.fieldUsages?.[field.id])
    return tabs > 0 ? t('Used in {count} tabs', {count: tabs}, tabs) : t('Not placed in any tab yet')
}

// --- Anlegen und Bearbeiten -------------------------------------------------------------------
const showModal = ref(false)
const modalMode = ref('create')
const editingFieldId = ref(null)

const otherNames = computed(() => namesExcept(orderedFields.value, editingFieldId.value))

function openCreateModal() {
    modalMode.value = 'create'
    editingFieldId.value = null
    showModal.value = true
}

function openEditModal(field) {
    modalMode.value = 'edit'
    editingFieldId.value = field.id
    showModal.value = true
}

function closeModal() {
    showModal.value = false
    editingFieldId.value = null
}

// --- Löschen ----------------------------------------------------------------------------------
const fieldToDelete = ref(null)
const deleting = ref(false)

const deleteDescription = computed(() => {
    if (!fieldToDelete.value) return ''
    const {total} = usageSummary(props.fieldUsages?.[fieldToDelete.value.id])
    const text = t(
        'The BI field “{name}” is deleted permanently, together with all values entered for it in projects.',
        {name: fieldToDelete.value.name},
    )
    if (total === 0) {
        return text + ' ' + t('It is not placed anywhere.')
    }
    return text + ' ' + t('It is removed from {count} places.', {count: total}, total)
})

function closeDelete() {
    if (!deleting.value) {
        fieldToDelete.value = null
    }
}

function deleteField() {
    if (!fieldToDelete.value || deleting.value) return
    router.delete(route('bi.settings.destroy', {component: fieldToDelete.value.id}), {
        preserveScroll: true,
        onStart: () => {
            deleting.value = true
        },
        onError: (errors) => {
            showAppToast('error', firstError(errors) || t('The BI field could not be deleted.'))
        },
        onFinish: () => {
            deleting.value = false
            fieldToDelete.value = null
        },
    })
}

// --- Reihenfolge: bei Ablehnung zurück auf den Stand des Servers --------------------------------
const reordering = ref(false)

function restoreServerOrder() {
    orderedFields.value = [...props.biFields]
}

function saveOrder() {
    if (!orderChanged(props.biFields, orderedFields.value)) {
        return
    }
    router.post(route('bi.settings.update-order'), {ordered_ids: orderedFields.value.map((field) => field.id)}, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            reordering.value = true
        },
        onError: () => {
            restoreServerOrder()
            showAppToast('error', t('The order could not be saved.'))
        },
        onFinish: (visit) => {
            reordering.value = false
            if (!visit.completed) {
                restoreServerOrder()
            }
        },
    })
}
</script>
