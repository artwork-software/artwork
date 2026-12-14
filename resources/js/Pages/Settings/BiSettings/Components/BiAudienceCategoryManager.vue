<template>
    <SettingsCard
        :title="$t('Audience categories')"
        :description="$t('Categories break visitors down into e.g. full price, reduced and free tickets. The calculation role determines how a category counts in the free-ticket and reduced-ticket rates — regardless of its name.')"
        :count="loading ? null : categories.length"
    >
        <template #actions>
            <BaseUIButton variant="secondary" icon="IconCirclePlus" label="Add category" @click="startCreate" />
        </template>

        <div v-if="loading" class="flex items-center gap-2 py-6 text-sm text-text-subtle" role="status">
            <PropertyIcon name="IconLoader2" class="size-5 animate-spin" aria-hidden="true" />
            {{ $t('Loading') }}…
        </div>

        <SettingsListEmpty
            v-else-if="loadFailed"
            :text="$t('The audience categories could not be loaded.')"
            action-label="Try again"
            @action="load"
        />

        <SettingsListEmpty
            v-else-if="categories.length === 0"
            :text="$t('No categories yet.')"
            action-label="Add category"
            @action="startCreate"
        />

        <draggable
            v-else
            v-model="categories"
            item-key="id"
            handle=".drag-handle"
            ghost-class="opacity-50"
            tag="ul"
            class="divide-y divide-border-subtle border-y border-border-subtle"
            :disabled="reordering"
            @start="rememberOrder"
            @end="saveOrder"
        >
            <template #item="{ element }">
                <SettingsRow
                    :name="element.name"
                    :sortable="true"
                    :muted="!element.is_active"
                    icon="IconTicket"
                    @open="startEdit(element)"
                >
                    <template #chips>
                        <BaseChip>{{ pricingTypeLabel(element.pricing_type) }}</BaseChip>
                        <BaseChip v-if="!element.is_active" variant="warning">{{ $t('Inactive') }}</BaseChip>
                    </template>
                    <template #meta>
                        <span>{{ usageText(element) }}</span>
                    </template>
                    <template #actions>
                        <SettingsRowAction
                            :icon="element.is_active ? 'IconEyeOff' : 'IconEye'"
                            :label="element.is_active ? $t('Deactivate') : $t('Activate')"
                            :subject="element.name"
                            :disabled="togglingId !== null"
                            @click="toggleActive(element)"
                        />
                        <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="element.name" @click="startEdit(element)" />
                        <SettingsRowAction
                            icon="IconTrash"
                            :label="$t('Delete')"
                            :subject="element.name"
                            danger
                            :disabled="(element.values_count ?? 0) > 0"
                            :disabled-hint="$t('Categories with recorded values can only be deactivated, not deleted.')"
                            @click="toDelete = element"
                        />
                    </template>
                </SettingsRow>
            </template>
        </draggable>

        <!-- Anlage/Bearbeitung -->
        <SettingsNameModal
            v-if="showEditModal"
            :key="editing?.id ?? 'new'"
            :title="editing?.id ? 'Edit category' : 'Add category'"
            description="The calculation role determines how the category counts in the quotas."
            :initial-name="editing?.name ?? ''"
            :other-names="namesExcept(categories, editing?.id ?? null)"
            :error="formError"
            :processing="saving"
            @save="submitEdit"
            @close="closeEdit"
        >
            <ArtworkBaseListbox
                v-model="pricingTypeItem"
                :items="pricingTypeItems"
                by="id"
                option-label="name"
                :label="$t('Calculation role')"
            />
        </SettingsNameModal>

        <!-- Löschen -->
        <ConfirmDeleteModal
            v-if="toDelete"
            :title="$t('Delete category')"
            :description="$t('The audience category “{name}” is deleted permanently. No values have been recorded for it.', {name: toDelete.name})"
            :loading="deleting"
            @closed="closeDelete"
            @delete="deleteCategory"
        />
    </SettingsCard>
</template>

<script setup>
import {onMounted, ref} from 'vue'
import axios from 'axios'
import draggable from 'vuedraggable'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import SettingsNameModal from '@/Artwork/Settings/SettingsNameModal.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {namesExcept} from '@/Artwork/Settings/settingsList.js'
import {showAppToast} from '@/Helper/appToast.js'
import {useTranslation} from '@/Composeables/Translation.js'
import {BI_REQUEST_CONFIG, extractSaveErrorMessage} from '@/Composeables/BiSaveFeedback.js'

defineOptions({name: 'BiAudienceCategoryManager'})

const t = useTranslation()

const categories = ref([])
const loading = ref(true)
const loadFailed = ref(false)

const pricingTypeItems = [
    {id: 'full', name: t('Full price')},
    {id: 'reduced', name: t('Reduced')},
    {id: 'free', name: t('Free')},
]

const pricingTypeLabel = (type) => pricingTypeItems.find((item) => item.id === type)?.name ?? type

function usageText(category) {
    const count = category.values_count ?? 0
    return count > 0 ? t('{count} recorded values', {count}, count) : t('No values recorded yet')
}

async function load() {
    try {
        const {data} = await axios.get(route('bi.audience-categories.index'))
        categories.value = data
        loadFailed.value = false
    } catch (error) {
        loadFailed.value = categories.value.length === 0
    } finally {
        loading.value = false
    }
}

onMounted(load)

// --- Anlage / Bearbeitung -----------------------------------------------------------------------
const showEditModal = ref(false)
const editing = ref(null)
const saving = ref(false)
const formError = ref('')
const pricingTypeItem = ref(pricingTypeItems[0])

function startCreate() {
    editing.value = null
    pricingTypeItem.value = pricingTypeItems[0]
    formError.value = ''
    showEditModal.value = true
}

function startEdit(category) {
    editing.value = category
    pricingTypeItem.value = pricingTypeItems.find((item) => item.id === category.pricing_type) ?? pricingTypeItems[0]
    formError.value = ''
    showEditModal.value = true
}

function closeEdit() {
    if (saving.value) return
    showEditModal.value = false
    editing.value = null
}

async function submitEdit({name}) {
    if (saving.value) return
    saving.value = true
    formError.value = ''
    const payload = {name, pricing_type: pricingTypeItem.value?.id ?? 'full'}
    try {
        if (editing.value?.id) {
            await axios.patch(route('bi.audience-categories.update', editing.value.id), payload, BI_REQUEST_CONFIG)
        } else {
            await axios.post(route('bi.audience-categories.store'), payload, BI_REQUEST_CONFIG)
        }
        showAppToast('success', t(editing.value?.id ? 'Category saved' : 'Category created'))
        showEditModal.value = false
        editing.value = null
        await load()
    } catch (error) {
        // Fehler steht am Feld (BI_REQUEST_CONFIG unterdrückt den globalen Toast)
        formError.value = extractSaveErrorMessage(error) ?? t('Saving failed. Please try again.')
    } finally {
        saving.value = false
    }
}

// --- Aktiv-Schalter: speichert sofort, bei Fehler zurück -----------------------------------------
const togglingId = ref(null)

async function toggleActive(category) {
    if (togglingId.value !== null) return
    const previous = category.is_active
    togglingId.value = category.id
    category.is_active = !previous
    try {
        await axios.patch(route('bi.audience-categories.update', category.id), {is_active: !previous})
        showAppToast('success', t(previous ? 'Category deactivated' : 'Category activated'))
    } catch (error) {
        // Der globale Fehler-Toast meldet den Grund
        category.is_active = previous
    } finally {
        togglingId.value = null
    }
}

// --- Löschen ----------------------------------------------------------------------------------
const toDelete = ref(null)
const deleting = ref(false)

function closeDelete() {
    if (!deleting.value) {
        toDelete.value = null
    }
}

async function deleteCategory() {
    if (!toDelete.value || deleting.value) return
    deleting.value = true
    try {
        await axios.delete(route('bi.audience-categories.destroy', toDelete.value.id), BI_REQUEST_CONFIG)
        showAppToast('success', t('Category deleted'))
        await load()
    } catch (error) {
        // 422 = inzwischen Werte vorhanden: die Kategorie kann nur deaktiviert werden
        showAppToast('error', extractSaveErrorMessage(error) ?? t('The category could not be deleted.'))
        await load()
    } finally {
        deleting.value = false
        toDelete.value = null
    }
}

// --- Reihenfolge: bei Fehler zurück auf den Stand vor dem Ziehen -------------------------------
const reordering = ref(false)
let orderBeforeDrag = []

function rememberOrder() {
    orderBeforeDrag = [...categories.value]
}

async function saveOrder() {
    const unchanged = orderBeforeDrag.length === categories.value.length
        && orderBeforeDrag.every((category, index) => category.id === categories.value[index].id)
    if (unchanged) return
    reordering.value = true
    try {
        await axios.post(route('bi.audience-categories.order'), {
            ordered_ids: categories.value.map((category) => category.id),
        })
    } catch (error) {
        // Der globale Fehler-Toast meldet den Grund
        categories.value = orderBeforeDrag
    } finally {
        reordering.value = false
    }
}
</script>
