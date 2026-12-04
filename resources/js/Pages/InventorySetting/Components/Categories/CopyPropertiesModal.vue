<template>
    <ArtworkBaseModal
        title="Take over properties"
        description="Choose a category or sub-category whose properties you want to add here."
        modal-size="sm:max-w-xl"
        @close="$emit('close')"
    >
        <ArtworkBaseListbox
            v-model="source"
            :items="sources"
            by="key"
            option-key="key"
            option-label="label"
            label="Source"
            placeholder="Please select"
        />

        <div v-if="source" class="mt-4">
            <p v-if="candidates.length === 0" class="text-sm text-text-subtle">
                {{ $t('All properties of this source are already part of the category.') }}
            </p>
            <ul v-else class="max-h-72 space-y-1 overflow-y-auto">
                <li v-for="property in candidates" :key="property.id">
                    <label class="flex cursor-pointer items-center gap-3 rounded-md px-2 py-1.5 text-sm hover:bg-surface-sunken">
                        <input
                            type="checkbox"
                            class="aw-checklist-input shrink-0"
                            :checked="selectedIds.includes(property.id)"
                            @change="toggle(property.id)"
                        />
                        <PropertyIcon :name="propertyTypeIcon(property.type)" class="size-4 shrink-0 text-text-subtle" aria-hidden="true" />
                        <span class="min-w-0 flex-1 truncate">{{ property.name }}</span>
                        <span class="shrink-0 text-xs text-text-subtle">{{ $t(propertyTypeLabel(property.type)) }}</span>
                    </label>
                </li>
            </ul>
            <p v-if="skipped > 0" class="mt-2 text-xs text-text-subtle">
                {{ $t('{count} properties of the source are already part of the category.', {count: skipped}, skipped) }}
            </p>
        </div>

        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon @click="$emit('close')" />
            <BaseUIButton
                label="Take over"
                variant="primary"
                icon="IconCopy"
                :disabled="selectedIds.length === 0"
                @click="confirm"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed, ref, watch} from 'vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import {propertyTypeIcon, propertyTypeLabel} from './propertyTypes.js'

defineOptions({name: 'CopyPropertiesModal'})

const props = defineProps({
    /** [{ key, label, assignments: [{ id, defaultValue, isRequired }] }] */
    sources: {type: Array, default: () => []},
    /** Map: Eigenschafts-ID → Eigenschaft */
    catalog: {type: Map, required: true},
    /** IDs, die am Ziel schon stehen oder dort nicht stehen dürfen */
    unavailableIds: {type: Array, default: () => []},
})

const emit = defineEmits(['close', 'copy'])

const source = ref(null)
const selectedIds = ref([])

const known = computed(() => (source.value?.assignments ?? []).filter((assignment) => props.catalog.has(assignment.id)))

const candidates = computed(() => known.value
    .filter((assignment) => !props.unavailableIds.includes(assignment.id))
    .map((assignment) => props.catalog.get(assignment.id)))

const skipped = computed(() => known.value.length - candidates.value.length)

watch(candidates, (list) => {
    selectedIds.value = list.map((property) => property.id)
})

const toggle = (id) => {
    selectedIds.value = selectedIds.value.includes(id)
        ? selectedIds.value.filter((selected) => selected !== id)
        : [...selectedIds.value, id]
}

const confirm = () => {
    // Standardwert und Pflicht-Kennzeichen der Quelle mitnehmen
    emit('copy', known.value.filter((assignment) => selectedIds.value.includes(assignment.id)).map((assignment) => ({...assignment})))
    emit('close')
}
</script>
