<template>
    <div class="rounded-lg border border-border-subtle bg-surface">
        <!-- Kopf -->
        <div class="flex items-center gap-2 px-3 py-2.5">
            <button
                type="button"
                class="flex min-w-0 flex-1 items-center gap-3 text-left"
                :aria-expanded="expanded"
                @click="expanded = !expanded"
            >
                <PropertyIcon
                    :name="expanded ? 'IconChevronDown' : 'IconChevronRight'"
                    class="size-4 shrink-0 text-text-subtle"
                    aria-hidden="true"
                />
                <span class="min-w-0">
                    <span class="block truncate text-sm font-medium text-text" :title="timelinePreset.name">
                        {{ timelinePreset.name }}
                    </span>
                    <span class="mt-0.5 block truncate text-xs text-text-subtle">
                        {{ $t('{count} times', {count: times.length}, times.length) }}
                    </span>
                </span>
            </button>
            <div class="flex shrink-0 items-center gap-0.5">
                <SettingsRowAction
                    icon="IconEdit"
                    :label="$t('Edit')"
                    :subject="timelinePreset.name"
                    @click="showEditModal = true"
                />
                <SettingsRowAction
                    icon="IconCopy"
                    :label="$t('Duplicate')"
                    :subject="timelinePreset.name"
                    :disabled="duplicating"
                    @click="duplicatePreset"
                />
                <SettingsRowAction
                    icon="IconTrash"
                    :label="$t('Delete')"
                    :subject="timelinePreset.name"
                    danger
                    @click="showDeleteModal = true"
                />
            </div>
        </div>

        <!-- Zeiten -->
        <div v-if="expanded" class="border-t border-border-subtle px-3 pb-2">
            <ul v-if="times.length > 0" class="divide-y divide-border-subtle">
                <SingleTimesInPreset
                    v-for="time in times"
                    :key="time.id"
                    :time="time"
                    :preset-name="timelinePreset.name"
                />
            </ul>
            <SettingsListEmpty
                v-else
                class="mt-3 mb-1"
                :text="$t('This timeline preset has no times yet.')"
            />
        </div>

        <AddEditTimelinePresetModal
            v-if="showEditModal"
            :preset-to-edit="timelinePreset"
            @close="showEditModal = false"
        />

        <ConfirmDeleteModal
            v-if="showDeleteModal"
            :title="$t('Delete timeline preset')"
            :description="$t('The timeline preset “{name}” with {count} times is deleted permanently. This cannot be undone. Timelines already imported into events stay unchanged.', {name: timelinePreset.name, count: times.length}, times.length)"
            :loading="deleting"
            @closed="showDeleteModal = false"
            @delete="deletePreset"
        />
    </div>
</template>

<script setup>
import {computed, ref, watch} from 'vue'
import {router} from '@inertiajs/vue3'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import AddEditTimelinePresetModal from '@/Pages/TimelinePreset/Components/AddEditTimelinePresetModal.vue'
import SingleTimesInPreset from '@/Pages/TimelinePreset/Components/SingleTimesInPreset.vue'
import {sortPresetTimes} from '@/Pages/TimelinePreset/Components/timelinePresetTimes.js'

/**
 * Zeile einer Timeline-Vorlage: Name und Zahl der Zeiten, aufklappbar, mit Bearbeiten,
 * Duplizieren und Löschen.
 */
defineOptions({name: 'SingleTimelinePreset'})

const props = defineProps({
    timelinePreset: {type: Object, required: true},
    initiallyExpanded: {type: Boolean, default: false},
})

const expanded = ref(props.initiallyExpanded)
const showEditModal = ref(false)
const showDeleteModal = ref(false)
const deleting = ref(false)
const duplicating = ref(false)

watch(() => props.initiallyExpanded, (value) => {
    if (value) expanded.value = true
})

const times = computed(() => sortPresetTimes(props.timelinePreset.times))

const duplicatePreset = () => {
    duplicating.value = true
    router.post(route('timeline-preset.duplicate', {shiftPresetTimeline: props.timelinePreset.id}), {}, {
        preserveScroll: true,
        onFinish: () => { duplicating.value = false },
    })
}

const deletePreset = () => {
    deleting.value = true
    router.delete(route('timeline-preset.destroy', {shiftPresetTimeline: props.timelinePreset.id}), {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false
            showDeleteModal.value = false
        },
    })
}
</script>
