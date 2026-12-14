<template>
    <InventorySettingsHeader
        :title="$t('Properties')"
        :description="$t('Define the properties that articles can have.')"
    >
        <template #actions>
            <BaseUIButton variant="primary" icon="IconCirclePlus" label="Create Property" @click="creating = true" />
        </template>

        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.inventory.properties"
            title="How does this area work?"
            :paragraphs="[
                'Properties define which fields your articles can have. They take effect once they are assigned to a category or sub-category.',
                'Each row shows where a property is used and how many articles have a value for it. The labels next to the name show how the property behaves. Hover over a label to see what it means.',
                'Dragging a row changes the order of the properties in the article overview and in the filter. The order of the fields in the article form is set per category.',
            ]"
            footnote="System properties such as room and manufacturer cannot be deleted."
        />

        <section class="w-full rounded-lg border border-border-subtle bg-surface p-5 shadow-raised">
            <!-- Einstieg für eine neue Instanz: nur die mitgelieferten Eigenschaften sind da -->
            <div
                v-if="onlySystem"
                class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-md border border-accent-200 bg-accent-50 px-4 py-3"
            >
                <div class="min-w-0">
                    <p class="text-sm font-medium text-text">{{ $t('Create the fields your articles need') }}</p>
                    <p class="mt-0.5 text-xs text-text-subtle">
                        {{ $t('For example weight, dimensions or serial number. You choose the categories right when creating a property. Further fields can also be created directly in a category.') }}
                    </p>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <Link
                        :href="route('inventory-management.settings.category')"
                        class="text-xs font-medium text-accent-700 hover:underline"
                    >
                        {{ $t('To the categories') }}
                    </Link>
                    <BaseUIButton variant="secondary" size="sm" icon="IconCirclePlus" label="Create Property" @click="creating = true" />
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="min-w-0 flex-1 basis-56">
                    <BaseInput
                        id="property-search"
                        v-model="filter.query"
                        label="Search properties"
                        :show-label="false"
                        :placeholder="$t('Search properties')"
                        is-small
                    />
                </div>
                <div class="flex flex-wrap items-center gap-1.5" role="group" :aria-label="$t('Filter by usage')">
                    <button
                        v-for="option in usageOptions"
                        :key="option.value"
                        type="button"
                        class="rounded-full border px-3 py-1 text-xs font-medium transition-colors"
                        :class="filter.usage === option.value
                            ? 'border-accent-200 bg-accent-50 text-accent-700'
                            : 'border-border text-text-subtle hover:bg-surface-sunken hover:text-text'"
                        :aria-pressed="filter.usage === option.value"
                        :data-usage-filter="option.value"
                        @click="filter.usage = option.value"
                    >
                        {{ $t(option.label) }}
                        <span class="tabular-nums">{{ counts[option.value] }}</span>
                    </button>
                </div>
            </div>

            <draggable
                v-if="visibleRows.length > 0"
                v-model="draggableProperties"
                item-key="id"
                handle=".drag-handle"
                ghost-class="opacity-50"
                tag="ul"
                class="mt-4 divide-y divide-border-subtle border-y border-border-subtle"
                :disabled="filtered || processing"
                @end="persistOrder"
            >
                <template #item="{ element: property }">
                    <PropertyRow
                        :row="rowById.get(property.id)"
                        :sortable="!filtered"
                        @edit="editing = property"
                        @assign="assigning = property"
                        @delete="deleting = rowById.get(property.id)"
                    />
                </template>
            </draggable>

            <div
                v-else
                class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-dashed border-border px-3 py-4 text-sm text-text-subtle"
            >
                <span>{{ $t(filtered ? 'No property matches your search.' : 'No properties yet.') }}</span>
                <BaseUIButton
                    v-if="filtered"
                    variant="ghost"
                    size="sm"
                    icon="IconX"
                    label="Reset search and filter"
                    @click="resetFilter"
                />
            </div>

            <p v-if="filtered && visibleRows.length > 0" class="mt-3 text-xs text-text-subtle">
                {{ $t('{shown} of {total} properties', {shown: visibleRows.length, total: rows.length}) }}
                · {{ $t('The order can only be changed without search and filter.') }}
            </p>
        </section>

        <AddEditArticlePropertyModal
            v-if="creating"
            :property="null"
            :category-tree="categoryTree"
            with-assignments
            @close="creating = false"
        />

        <AddEditArticlePropertyModal
            v-if="editing"
            :property="editing"
            :type-locked="typeLocked.has(editing.id)"
            :value-usage="selectionValueUsage?.[editing.id] ?? {}"
            @close="editing = null"
        />

        <PropertyAssignmentsModal
            v-if="assigning"
            :property="assigning"
            :tree="categoryTree"
            @close="assigning = null"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete property')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteProperty"
            @closed="deleting = null"
        />
    </InventorySettingsHeader>
</template>

<script setup>
import {computed, reactive, ref, watch} from 'vue'
import {Link, router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import draggable from 'vuedraggable'
import InventorySettingsHeader from '@/Pages/InventorySetting/Components/InventorySettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import AddEditArticlePropertyModal from '@/Pages/InventorySetting/Components/AddEditArticlePropertyModal.vue'
import PropertyAssignmentsModal from '@/Pages/InventorySetting/Components/PropertyAssignmentsModal.vue'
import PropertyRow from '@/Pages/InventorySetting/Components/Properties/PropertyRow.vue'
import {
    filterRows,
    isFiltered,
    onlySystemProperties,
    toRows,
    usageCounts,
} from '@/Pages/InventorySetting/Components/Properties/propertyList.js'

const props = defineProps({
    /** Alle Eigenschaften in ihrer globalen Reihenfolge */
    properties: {
        type: Array,
        default: () => []
    },
    /** Kategorien und Unterkategorien mit den IDs ihrer Eigenschaften */
    categoryTree: {
        type: Array,
        default: () => []
    },
    /** Eigenschafts-ID → Anzahl der Artikel mit Wert */
    valueUsage: {
        type: [Object, Array],
        default: () => ({})
    },
    /** Eigenschaften mit Werten: ihr Typ lässt sich nicht mehr ändern */
    typeLockedIds: {
        type: Array,
        default: () => []
    },
    /** Eigenschafts-ID → Auswahlwert → Anzahl der Artikel */
    selectionValueUsage: {
        type: [Object, Array],
        default: () => ({})
    },
})

const {t} = useI18n()

const usageOptions = [
    {value: 'all', label: 'All'},
    {value: 'used', label: 'Currently used'},
    {value: 'unused', label: 'Not used yet'},
]

// Lokale Kopie für das Sortieren per Ziehen, nach jeder Server-Antwort neu aufgebaut
const localProperties = ref([...props.properties])
watch(() => props.properties, (value) => {
    localProperties.value = [...(value ?? [])]
})

const filter = reactive({query: '', usage: 'all'})
const processing = ref(false)

const rows = computed(() => toRows(localProperties.value, props.categoryTree, props.valueUsage))
const rowById = computed(() => new Map(rows.value.map((row) => [row.property.id, row])))
const counts = computed(() => usageCounts(rows.value))
const visibleRows = computed(() => filterRows(rows.value, filter))
const filtered = computed(() => isFiltered(filter))
const onlySystem = computed(() => onlySystemProperties(rows.value))
const typeLocked = computed(() => new Set(props.typeLockedIds))

/** Die Liste für vuedraggable. Geschrieben wird nur ungefiltert: dann ist sie die ganze Reihenfolge. */
const draggableProperties = computed({
    get: () => visibleRows.value.map((row) => row.property),
    set: (value) => {
        if (!filtered.value) {
            localProperties.value = value
        }
    },
})

const resetFilter = () => {
    filter.query = ''
    filter.usage = 'all'
}

const creating = ref(false)
const editing = ref(null)
const assigning = ref(null)
const deleting = ref(null)

const persistOrder = (event) => {
    if (filtered.value || event?.oldIndex === event?.newIndex) {
        return
    }
    router.post(route('inventory-management.settings.properties.reorder'), {
        ids: localProperties.value.map((property) => property.id),
        start: 0,
    }, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            processing.value = true
        },
        // Abgelehnt oder nicht angekommen: die Liste zeigt wieder die Reihenfolge des Servers
        onError: () => {
            localProperties.value = [...props.properties]
        },
        onFinish: (visit) => {
            processing.value = false
            if (!visit.completed) {
                localProperties.value = [...props.properties]
            }
        },
    })
}

/** Das Löschen entfernt die Eigenschaft überall: vorher sagen, was dabei verloren geht */
const deleteDescription = computed(() => {
    const row = deleting.value
    if (!row) {
        return ''
    }
    return [
        t('Do you really want to delete the property “{name}”?', {name: row.property.name}),
        row.places.length > 0
            ? t('It is used in {count} places and disappears from the articles there.', {count: row.places.length}, row.places.length)
            : null,
        row.articles > 0
            ? t('{count} articles have a value for it. These values are deleted for good.', {count: row.articles}, row.articles)
            : null,
    ].filter(Boolean).join(' ')
})

const deletingInProgress = ref(false)

const deleteProperty = () => {
    const row = deleting.value
    if (!row || deletingInProgress.value) {
        return
    }
    router.delete(route('inventory-management.settings.properties.delete', {inventoryArticleProperty: row.property.id}), {
        preserveScroll: true,
        onStart: () => {
            deletingInProgress.value = true
        },
        onSuccess: () => {
            deleting.value = null
        },
        onFinish: () => {
            deletingInProgress.value = false
        },
    })
}
</script>
