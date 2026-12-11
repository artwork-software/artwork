<template>
    <InventorySettingsHeader
        :title="$t('Material Sets')"
        :description="$t('Manage material sets for inventory planning.')"
    >
        <template #actions>
            <BaseUIButton
                v-if="canEdit"
                variant="primary"
                icon="IconCopyPlus"
                label="New Material Set"
                @click="openCreate()"
            />
        </template>

        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.material-sets.index"
            title="How does this area work?"
            :paragraphs="[
                'Material sets are reusable compilations of articles.',
                'When you create an internal, external or project-related material issue, you apply a set with one click - all articles and quantities are filled in automatically.',
            ]"
            footnote="The filter in the set modal is the same as in the inventory overview: it is fed by the properties marked as filterable and by the tags."
        />

        <SettingsCard :title="$t('Material Sets')" :count="rawSets.length">
            <template #actions>
                <SettingsSegmented
                    v-model="viewMode"
                    :options="[
                        {value: 'table', label: $t('List')},
                        {value: 'cards', label: $t('Cards')},
                    ]"
                />
            </template>

            <div v-if="rawSets.length > 0" class="max-w-md">
                <BaseInput
                    id="material-set-search"
                    v-model="search"
                    label="Search material sets…"
                    :show-label="false"
                    :placeholder="$t('Search material sets…')"
                    is-small
                />
            </div>

            <!-- Listenansicht -->
            <ul
                v-if="filteredSets.length > 0 && viewMode === 'table'"
                class="mt-4 divide-y divide-border-subtle border-y border-border-subtle"
            >
                <SettingsRow
                    v-for="set in filteredSets"
                    :key="set.id"
                    :name="set.name"
                    icon="IconStack2"
                    :clickable="canEdit"
                    :data-material-set-row="set.id"
                    @open="openEdit(set)"
                >
                    <template #meta>
                        <span v-tooltip.top="{ value: itemsTooltip(set), class: 'aw-tooltip' }">{{ contentText(set) }}</span>
                        <template v-if="set.description">
                            <span aria-hidden="true">·</span>
                            <span class="max-w-xl truncate" :title="set.description">{{ set.description }}</span>
                        </template>
                    </template>
                    <template #actions>
                        <SettingsRowAction v-if="canEdit" icon="IconEdit" :label="$t('Edit')" :subject="set.name" @click="openEdit(set)" />
                        <SettingsRowAction v-if="canDelete" icon="IconTrash" :label="$t('Delete')" :subject="set.name" danger @click="deleting = set" />
                    </template>
                </SettingsRow>
            </ul>

            <!-- Kartenansicht: dieselben Aktionen wie in der Liste -->
            <div
                v-else-if="filteredSets.length > 0"
                class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
            >
                <article
                    v-for="set in filteredSets"
                    :key="set.id"
                    class="flex flex-col rounded-lg border border-border-subtle bg-surface p-4"
                    :data-material-set-card="set.id"
                >
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="min-w-0 truncate text-sm font-semibold text-text" :title="set.name">{{ set.name }}</h3>
                        <div class="flex shrink-0 items-center gap-0.5">
                            <SettingsRowAction v-if="canEdit" icon="IconEdit" :label="$t('Edit')" :subject="set.name" @click="openEdit(set)" />
                            <SettingsRowAction v-if="canDelete" icon="IconTrash" :label="$t('Delete')" :subject="set.name" danger @click="deleting = set" />
                        </div>
                    </div>
                    <p class="mt-0.5 text-xs text-text-subtle">
                        <span v-tooltip.top="{ value: itemsTooltip(set), class: 'aw-tooltip' }">{{ contentText(set) }}</span>
                    </p>
                    <p v-if="set.description" class="mt-2 line-clamp-3 text-xs text-text-muted">{{ set.description }}</p>
                </article>
            </div>

            <SettingsListEmpty
                v-else
                :class="rawSets.length > 0 ? 'mt-4' : ''"
                :text="$t('No material sets yet.')"
                :filtered-text="$t('No material set matches your search.')"
                :filtered="search.trim() !== ''"
                :action-label="canEdit ? 'New Material Set' : ''"
                @reset="search = ''"
                @action="openCreate()"
            />
        </SettingsCard>

        <CreateOrUpdateMaterialSetModal
            v-if="showCreateOrUpdateMaterialSetModal"
            :material-set="selectedSet"
            @close="closeModal"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete Material Set')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteSet"
            @closed="deleting = null"
        />
    </InventorySettingsHeader>
</template>

<script setup lang="ts">
import { safeGetItem, safeSetItem } from "@/Helper/safeStorage.js";
import { ref, computed, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import InventorySettingsHeader from '@/Pages/InventorySetting/Components/InventorySettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import SettingsSegmented from '@/Artwork/Settings/SettingsSegmented.vue'
import CreateOrUpdateMaterialSetModal from '@/Pages/MaterialSet/Components/CreateOrUpdateMaterialSetModal.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import { can, is } from 'laravel-permission-to-vuejs'

const props = defineProps<{
    materialSets: any[] | { data?: any[] } // unterstützt Array oder Paginator-Objekt
}>()

const { t } = useI18n()

// Dieselben Rechte wie die Routen: Anlegen und Bearbeiten mit set.create_edit, Löschen mit set.delete
const canEdit = computed(() => can('set.create_edit') || is('artwork admin'))
const canDelete = computed(() => can('set.delete') || is('artwork admin'))

// Rohdaten vereinheitlichen
const rawSets = computed<any[]>(() => {
    return Array.isArray(props.materialSets)
        ? props.materialSets
        : (props.materialSets?.data ?? [])
})

// Suche & Filter — durchsucht wie das Auswahl-Modal in der Materialausgabe auch die enthaltenen Artikel
const search = ref('')
const normalized = (s: unknown) => String(s ?? '').toLowerCase().trim()
const filteredSets = computed(() => {
    const q = normalized(search.value)
    if (!q) return rawSets.value
    return rawSets.value.filter((s: any) => {
        if (normalized(s.name).includes(q) || normalized(s.description).includes(q)) return true
        return (s.items ?? []).some((i: any) => normalized(i.name ?? i.article?.name).includes(q))
    })
})

// View Toggle (pro Browser gemerkt)
const VIEW_MODE_STORAGE_KEY = 'material-sets.view-mode'
const readStoredViewMode = (): 'table' | 'cards' => {
    try {
        const stored = safeGetItem(VIEW_MODE_STORAGE_KEY)
        return stored === 'cards' ? 'cards' : 'table'
    } catch {
        return 'table'
    }
}
const viewMode = ref<'table' | 'cards'>(readStoredViewMode())
watch(viewMode, (mode) => {
    try {
        safeSetItem(VIEW_MODE_STORAGE_KEY, mode)
    } catch {
        // localStorage nicht verfügbar — Auswahl gilt dann nur für die Sitzung
    }
})

// Zahl der Positionen (verschiedene Artikel) und Gesamtmenge eines Sets
function itemsCount(set: any): number {
    if (set.items_count != null) return Number(set.items_count)
    return Array.isArray(set.items) ? set.items.length : 0
}

function totalQuantity(set: any): number {
    if (set.items_quantity != null) return Number(set.items_quantity)
    return (set.items ?? []).reduce((sum: number, item: any) => sum + (Number(item.quantity) || 0), 0)
}

function contentText(set: any): string {
    const count = itemsCount(set)
    if (count === 0) return t('No articles in this set')
    return t('{count} articles', { count }, count) + ', ' + t('{count} pieces in total', { count: totalQuantity(set) }, totalQuantity(set))
}

function itemsTooltip(set: any): string {
    return (set.items ?? []).map((item: any) => item.quantity + '× ' + (item.name ?? item.article?.name ?? '')).join(', ')
}

// Modal-Steuerung
const showCreateOrUpdateMaterialSetModal = ref(false)
const selectedSet = ref<any | null>(null)

function openCreate() {
    selectedSet.value = null
    showCreateOrUpdateMaterialSetModal.value = true
}
function openEdit(set: any) {
    if (!canEdit.value) return
    selectedSet.value = set
    showCreateOrUpdateMaterialSetModal.value = true
}
function closeModal() {
    showCreateOrUpdateMaterialSetModal.value = false
    selectedSet.value = null
}

// Löschen: eine Rückfrage für beide Ansichten
const deleting = ref<any | null>(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => {
    const set = deleting.value
    if (!set) return ''
    const count = itemsCount(set)
    const text = t('The material set “{name}” is deleted permanently.', { name: set.name })
    return count > 0
        ? text + ' ' + t('It contains {count} articles with {quantity} pieces in total. The articles themselves are kept.', { count, quantity: totalQuantity(set) }, count)
        : text + ' ' + t('It contains no articles.')
})

function deleteSet() {
    if (!deleting.value || deletingInProgress.value) return
    router.delete(route('material-sets.destroy', deleting.value.id), {
        preserveScroll: true,
        onStart: () => {
            deletingInProgress.value = true
        },
        onFinish: () => {
            deletingInProgress.value = false
            deleting.value = null
        },
    })
}
</script>
