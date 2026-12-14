<template>
    <SettingsCard
        :title="$t('Time presets for shifts')"
        :description="$t('A time preset only stores times (start, end, break) as a quick selection when creating shifts.')"
        :count="sortedPresets.length"
    >
        <ul
            v-if="sortedPresets.length > 0"
            class="divide-y divide-border-subtle border-y border-border-subtle"
        >
            <SettingsRow
                v-for="timePreset in sortedPresets"
                :key="timePreset.id"
                :name="timePreset.name"
                icon="IconClock"
                :clickable="canEdit"
                @open="$emit('edit', timePreset)"
            >
                <template #meta>
                    <span class="tabular-nums">{{ timeRange(timePreset.start_time, timePreset.end_time) }}</span>
                    <template v-if="Number(timePreset.break_time) > 0">
                        <span aria-hidden="true">·</span>
                        <span>{{ $t('{count} min break', {count: Number(timePreset.break_time)}) }}</span>
                    </template>
                </template>
                <template v-if="canEdit" #actions>
                    <SettingsRowAction
                        icon="IconEdit"
                        :label="$t('Edit')"
                        :subject="timePreset.name"
                        @click="$emit('edit', timePreset)"
                    />
                    <SettingsRowAction
                        icon="IconTrash"
                        :label="$t('Delete')"
                        :subject="timePreset.name"
                        danger
                        @click="deleting = timePreset"
                    />
                </template>
            </SettingsRow>
        </ul>

        <SettingsListEmpty
            v-else
            :text="$t('No time presets for shifts have been created yet.')"
            :action-label="canEdit ? 'New time preset' : ''"
            @action="$emit('create')"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete time preset')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteTimePreset"
            @closed="deleting = null"
        />
    </SettingsCard>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {showAppToast} from '@/Helper/appToast.js'
import {sortPresets, timeRange} from '@/Pages/Settings/ShiftSettingsComponents/shiftSettingsLists.js'

/**
 * Zeitvorlagen für Schichten (Beginn, Ende, Pause) als Zeilenliste. Anlegen und Bearbeiten öffnet
 * die Seite (Dialog AddEditShiftTimePreset), gelöscht wird hier mit Rückfrage.
 */
defineOptions({name: 'ShiftTimePresetsCard'})

const props = defineProps({
    /** [{id, name, start_time, end_time, break_time}] */
    shiftTimePresets: {type: Array, default: () => []},
    canEdit: {type: Boolean, default: false},
})

defineEmits(['create', 'edit'])

const {t} = useI18n()

const sortedPresets = computed(() => sortPresets(props.shiftTimePresets ?? [], 'start_time'))

const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => deleting.value
    ? t('The time preset “{name}” is deleted permanently. Existing shifts keep their times.', {name: deleting.value.name})
    : '')

function deleteTimePreset() {
    if (!deleting.value || deletingInProgress.value) return
    const name = deleting.value.name
    router.delete(route('shift-time-preset.destroy', deleting.value.id), {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            deletingInProgress.value = true
        },
        onSuccess: () => showAppToast('success', t('“{name}” has been deleted.', {name})),
        onFinish: () => {
            deletingInProgress.value = false
            deleting.value = null
        },
    })
}
</script>
