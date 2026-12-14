<template>
    <ArtworkBaseModal
        :title="isEdit ? 'Edit Work Time Pattern' : 'Create Work Time Pattern'"
        :description="isEdit ? 'Edit the work time pattern details.' : 'Create a new work time pattern.'"
        @close="close"
    >
        <form :id="formId" class="space-y-4" @submit.prevent="submit">
            <BaseAlertComponent
                v-if="isEdit && usersCount > 0"
                :message="$t('1 person uses this pattern. Saving also changes their daily target hours. | {count} people use this pattern. Saving also changes their daily target hours.', {count: usersCount}, usersCount)"
                type="warning"
            />

            <BaseInput
                id="work-time-pattern-name"
                v-model="form.name"
                label="Name"
                required
                :error="nameError"
            />

            <BaseTextarea
                id="work-time-pattern-description"
                v-model="form.description"
                label="Description"
                :maxlength="500"
                :rows="2"
                :error="form.errors.description ?? ''"
            />

            <div>
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h3 class="text-sm font-semibold text-text">{{ $t('Daily Target Hours') }}</h3>
                    <span class="text-xs tabular-nums text-text-subtle">
                        {{ $t('Total per week: {hours} h', {hours: weeklyTotal(form)}) }}
                    </span>
                </div>
                <p class="mt-0.5 text-xs text-text-subtle">
                    {{ $t('Hours and minutes per weekday as HH:MM. Leave a day empty or at 00:00 if nobody works on it.') }}
                </p>
                <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <BaseInput
                        v-for="day in WEEKDAYS"
                        :id="'work-time-pattern-' + day.key"
                        :key="day.key"
                        v-model="form[day.key]"
                        :label="day.label"
                        type="time"
                        placeholder="00:00"
                        :error="dayError(day.key)"
                    />
                </div>
            </div>
        </form>

        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="form.processing" @click="close" />
            <BaseUIButton
                variant="primary"
                type="submit"
                :form="formId"
                label="Save"
                icon="IconCheck"
                :disabled="!canSave"
                :processing="form.processing"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed, ref} from 'vue'
import {useForm} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseTextarea from '@/Artwork/Inputs/BaseTextarea.vue'
import BaseAlertComponent from '@/Components/Alerts/BaseAlertComponent.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import {isDuplicateName} from '@/Artwork/Settings/settingsList.js'
import {
    WEEKDAYS,
    invalidWeekdays,
    toHourMinute,
    weeklyTotal,
} from '@/Pages/Settings/WorkTimePattern/workTimePatternList.js'

const props = defineProps({
    /** Muster zum Bearbeiten, null beim Anlegen */
    workTimePattern: {type: Object, default: null},
    /** Namen der übrigen Muster für die Dublettenprüfung */
    otherNames: {type: Array, default: () => []},
})

const emit = defineEmits(['close'])

const {t} = useI18n()
const formId = 'work-time-pattern-form'
const isEdit = computed(() => !!props.workTimePattern?.id)
const usersCount = computed(() => props.workTimePattern?.users_count ?? 0)

const form = useForm({
    id: props.workTimePattern?.id ?? null,
    name: props.workTimePattern?.name ?? '',
    description: props.workTimePattern?.description ?? '',
    ...Object.fromEntries(WEEKDAYS.map((day) => [day.key, toHourMinute(props.workTimePattern?.[day.key] ?? '00:00')])),
})

// Fehler erst nach dem ersten Speicherversuch zeigen, damit halb getippte Zeiten nicht rot aufleuchten
const submitted = ref(false)

const duplicate = computed(() => isDuplicateName(props.otherNames, form.name))
const nameError = computed(() => {
    if (duplicate.value) return t('A work time pattern with this name already exists.')
    return form.errors.name ?? ''
})
const invalidDays = computed(() => invalidWeekdays(form))

function dayError(key) {
    if (submitted.value && invalidDays.value.includes(key)) {
        return t('Please enter the daily target hours as HH:MM, at most 23:59.')
    }
    return form.errors[key] ?? ''
}

const canSave = computed(() => String(form.name ?? '').trim() !== '' && !duplicate.value)

function close() {
    if (form.processing) return
    if (form.isDirty && !window.confirm(t('You have unsaved changes. Close without saving?'))) return
    emit('close')
}

function submit() {
    if (!canSave.value || form.processing) return
    submitted.value = true
    if (invalidDays.value.length > 0) return

    const options = {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    }

    form.transform((data) => ({
        ...data,
        name: String(data.name ?? '').trim(),
        ...Object.fromEntries(WEEKDAYS.map((day) => [day.key, toHourMinute(data[day.key]) || null])),
    }))

    if (isEdit.value) {
        form.patch(route('shift.work-time-pattern.update', props.workTimePattern.id), options)
        return
    }
    form.post(route('shift.work-time-pattern.store'), options)
}
</script>
