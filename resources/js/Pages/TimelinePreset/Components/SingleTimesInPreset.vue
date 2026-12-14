<template>
    <li class="flex items-center gap-x-3 py-2 pl-7 pr-1">
        <span class="w-36 shrink-0 text-sm tabular-nums text-text">{{ timeLabel }}</span>
        <span class="min-w-0 flex-1 truncate text-sm text-text-subtle" :title="time.description ?? ''">
            {{ time.description }}
        </span>
        <SettingsRowAction
            icon="IconTrash"
            :label="$t('Delete time')"
            :subject="subject"
            danger
            @click="showConfirmDeleteModal = true"
        />

        <ConfirmDeleteModal
            v-if="showConfirmDeleteModal"
            :title="$t('Delete time')"
            :description="$t('The time “{time}” is removed from the timeline preset “{name}”. This cannot be undone.', {time: subject, name: presetName})"
            :loading="deleting"
            @closed="showConfirmDeleteModal = false"
            @delete="deleteTime"
        />
    </li>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import {showAppToast} from '@/Helper/appToast.js'
import {formatPresetTime} from '@/Pages/TimelinePreset/Components/timelinePresetTimes.js'

defineOptions({name: 'SingleTimesInPreset'})

const props = defineProps({
    time: {type: Object, required: true},
    /** Name der Vorlage für die Rückfrage */
    presetName: {type: String, default: ''},
})

const {t} = useI18n()

const showConfirmDeleteModal = ref(false)
const deleting = ref(false)

const timeLabel = computed(() => formatPresetTime(props.time, {from: t('from (time)'), until: t('until')}))
const subject = computed(() => [timeLabel.value, props.time.description].filter(Boolean).join(' '))

const deleteTime = () => {
    deleting.value = true
    router.delete(route('timeline-preset.time.destroy', {presetTimelineTime: props.time.id}), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => showAppToast('success', t('Time deleted')),
        onFinish: () => {
            deleting.value = false
            showConfirmDeleteModal.value = false
        },
    })
}
</script>
