<template>
    <div
        ref="root"
        class="scroll-mb-28 rounded-lg border border-border bg-surface shadow-raised"
        role="group"
        :aria-label="$t('Add property')"
        @keydown.esc.stop.prevent="$emit('close')"
    >
        <div class="border-b border-border-subtle p-3">
            <BaseInput
                :id="idPrefix + '-search'"
                ref="searchInput"
                v-model="query"
                label="Search properties"
                :show-label="false"
                :placeholder="$t('Search by name or type')"
                @keydown.enter.prevent="onEnter"
            />
        </div>

        <div class="max-h-80 overflow-y-auto p-1.5">
            <template v-for="group in groups" :key="group.key">
                <p class="px-2.5 pt-2 pb-1 text-xs font-medium text-text-subtle">{{ $t(group.label) }}</p>
                <label
                    v-for="property in group.items"
                    :key="property.id"
                    class="flex items-center gap-3 rounded-md px-2.5 py-1.5 text-sm"
                    :class="property.disabledReason
                        ? 'cursor-not-allowed text-text-subtle'
                        : 'cursor-pointer text-text hover:bg-surface-sunken'"
                >
                    <input
                        type="checkbox"
                        class="aw-checklist-input shrink-0"
                        :checked="selectedIds.includes(property.id)"
                        :disabled="!!property.disabledReason"
                        @change="toggle(property.id)"
                    />
                    <PropertyIcon :name="propertyTypeIcon(property.type)" class="size-4 shrink-0 text-text-subtle" aria-hidden="true" />
                    <span class="min-w-0 flex-1 truncate" :title="property.name">
                        {{ property.name }}
                        <span class="ml-1 text-xs text-text-subtle">{{ $t(propertyTypeLabel(property.type)) }}</span>
                    </span>
                    <span class="shrink-0 text-xs" :class="property.note ? 'text-accent-700' : 'text-text-subtle'">
                        {{ property.disabledReason || property.note || usageLabel(property.id) }}
                    </span>
                </label>
            </template>

            <p v-if="!hasMatches && !canCreate" class="px-2.5 py-3 text-sm text-text-subtle">
                {{ catalog.length === 0 ? $t('No properties exist yet.') : $t('No property matches your search.') }}
            </p>

            <button
                v-if="canCreate"
                type="button"
                class="mt-1 flex w-full items-center gap-2 rounded-md px-2.5 py-2 text-left text-sm font-medium text-accent-700 hover:bg-accent-50"
                @click="showCreateModal = true"
            >
                <PropertyIcon name="IconCirclePlus" class="size-4 shrink-0" aria-hidden="true" />
                <span v-if="trimmedQuery">{{ $t('Create new property “{name}”', {name: trimmedQuery}) }}</span>
                <span v-else>{{ $t('Create new property') }}</span>
            </button>
        </div>

        <div class="flex items-center justify-between gap-3 border-t border-border-subtle bg-surface-sunken px-3 py-2 rounded-b-lg">
            <span class="text-xs text-text-subtle">
                {{ $t('{count} selected', {count: selectedIds.length}) }}
                <span v-if="selectedIds.length > 0" class="hidden sm:inline">· {{ $t('Enter adds the selection') }}</span>
            </span>
            <div class="flex items-center gap-2">
                <BaseUIButton label="Cancel" variant="secondary" size="sm" hide-icon @click="$emit('close')" />
                <BaseUIButton
                    label="Add"
                    variant="primary"
                    size="sm"
                    icon="IconPlus"
                    :disabled="selectedIds.length === 0"
                    @click="confirm"
                />
            </div>
        </div>

        <AddEditArticlePropertyModal
            v-if="showCreateModal"
            :property="null"
            :initial-name="trimmedQuery"
            @saved="onCreated"
            @close="showCreateModal = false"
        />
    </div>
</template>

<script setup>
import {computed, nextTick, onMounted, ref, watch} from 'vue'
import {useI18n} from 'vue-i18n'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import AddEditArticlePropertyModal from '@/Pages/InventorySetting/Components/AddEditArticlePropertyModal.vue'
import {propertyTypeIcon, propertyTypeLabel} from './propertyTypes.js'

defineOptions({name: 'PropertyPicker'})

const props = defineProps({
    /** Alle Eigenschaften (globale Reihenfolge) */
    catalog: {type: Array, default: () => []},
    /** Schon in dieser Liste zugeordnet */
    assignedIds: {type: Array, default: () => []},
    /** Hier nicht wählbar: { [id]: Begründung (übersetzt) }, z. B. „kommt schon über Licht“ */
    blocked: {type: Object, default: () => ({})},
    /** Wählbar mit Hinweis: { [id]: Hinweis (übersetzt) }, z. B. „wird aus 2 Unterkategorien hochgezogen“ */
    notes: {type: Object, default: () => ({})},
    /** IDs, die in Geschwister-Unterkategorien genutzt werden: stehen oben */
    suggestedIds: {type: Array, default: () => []},
    /** { [id]: Anzahl der Kategorien und Unterkategorien, die die Eigenschaft führen } */
    usage: {type: Object, default: () => ({})},
    idPrefix: {type: String, required: true},
})

const emit = defineEmits(['add', 'close'])

const {t} = useI18n()

const query = ref('')
const selectedIds = ref([])
const searchInput = ref(null)
const root = ref(null)
const showCreateModal = ref(false)
const createdName = ref(null)

const trimmedQuery = computed(() => query.value.trim())

const matches = (property) => {
    const needle = trimmedQuery.value.toLowerCase()
    if (!needle) {
        return true
    }
    return String(property.name ?? '').toLowerCase().includes(needle)
        || t(propertyTypeLabel(property.type)).toLowerCase().includes(needle)
}

const decorated = computed(() => props.catalog.filter(matches).map((property) => ({
    ...property,
    disabledReason: props.assignedIds.includes(property.id)
        ? t('Already added')
        : (props.blocked[property.id] ?? null),
    note: props.notes[property.id] ?? null,
})))

const groups = computed(() => {
    const available = decorated.value.filter((property) => !property.disabledReason)
    const suggested = available.filter((property) => props.suggestedIds.includes(property.id))
    const others = available.filter((property) => !props.suggestedIds.includes(property.id))
    const unavailable = decorated.value.filter((property) => property.disabledReason)

    return [
        {key: 'suggested', label: 'Used in neighbouring sub-categories', items: suggested},
        {key: 'all', label: suggested.length ? 'More properties' : 'Properties', items: others},
        {key: 'unavailable', label: 'Already part of this category', items: unavailable},
    ].filter((group) => group.items.length > 0)
})

const hasMatches = computed(() => groups.value.length > 0)

const exactMatch = computed(() => props.catalog.some(
    (property) => String(property.name ?? '').trim().toLowerCase() === trimmedQuery.value.toLowerCase()
))

// Ohne Suchtext nur anbieten, wenn es noch gar keine Eigenschaft gibt
const canCreate = computed(() => trimmedQuery.value ? !exactMatch.value : props.catalog.length === 0)

const usageLabel = (id) => {
    const count = props.usage[id] ?? 0
    return count === 0 ? t('Not used yet') : t('Used in {count} places', {count}, count)
}

const toggle = (id) => {
    selectedIds.value = selectedIds.value.includes(id)
        ? selectedIds.value.filter((selected) => selected !== id)
        : [...selectedIds.value, id]
}

// Enter: einziger Treffer wird angehakt; ohne Treffer öffnet sich „Neu anlegen“.
// Mit leerer Suche (oder Strg/Cmd) übernimmt Enter die Auswahl: suchen, Enter, suchen, Enter, Enter.
const onEnter = (event) => {
    if ((trimmedQuery.value === '' || event?.metaKey || event?.ctrlKey) && selectedIds.value.length > 0) {
        confirm()
        return
    }
    const selectable = decorated.value.filter((property) => !property.disabledReason)
    if (selectable.length === 1) {
        if (!selectedIds.value.includes(selectable[0].id)) {
            toggle(selectable[0].id)
        }
        query.value = ''
    } else if (selectable.length === 0 && canCreate.value) {
        showCreateModal.value = true
    }
}

const confirm = () => {
    // In Katalog-Reihenfolge übernehmen, nicht in Klick-Reihenfolge
    const ids = props.catalog.map((property) => property.id).filter((id) => selectedIds.value.includes(id))
    if (ids.length > 0) {
        emit('add', ids)
    }
}

// Neu angelegte Eigenschaft: sobald sie im Katalog ankommt, gleich anhaken
const onCreated = (name) => {
    createdName.value = String(name ?? '').trim().toLowerCase()
    selectCreated()
}

const selectCreated = () => {
    if (!createdName.value) {
        return
    }
    const created = [...props.catalog]
        .sort((a, b) => b.id - a.id)
        .find((property) => String(property.name ?? '').trim().toLowerCase() === createdName.value)
    if (created && !props.assignedIds.includes(created.id) && !props.blocked[created.id]) {
        if (!selectedIds.value.includes(created.id)) {
            selectedIds.value = [...selectedIds.value, created.id]
        }
        createdName.value = null
        query.value = ''
    }
}

watch(() => props.catalog, selectCreated)

onMounted(() => nextTick(() => {
    searchInput.value?.focus?.()
    // Ganz ins Bild holen; scroll-mb hält Abstand zur Speichern-Leiste am unteren Rand
    root.value?.scrollIntoView?.({block: 'nearest', behavior: 'smooth'})
}))
</script>
