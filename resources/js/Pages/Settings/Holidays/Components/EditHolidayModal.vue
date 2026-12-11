<template>
    <ArtworkBaseModal
        :title="isEdit ? 'Edit holiday' : 'Add holiday'"
        :description="isEdit
            ? 'Change name, period, type, regions and color of the entry.'
            : 'Create your own public holiday or vacation period. It appears in the calendar and in the shift plan.'"
        modal-size="sm:max-w-2xl"
        @close="closeModal(false)"
    >
        <form :id="formId" class="space-y-5" novalidate @submit.prevent="submit">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div class="md:col-span-2">
                    <BaseInput
                        :id="formId + '-name'"
                        v-model="form.name"
                        label="Name"
                        required
                        :error="fieldError('name')"
                    />
                </div>
                <BaseInput
                    :id="formId + '-start'"
                    v-model="form.date"
                    type="date"
                    label="Start date"
                    required
                    :error="fieldError('date')"
                />
                <div>
                    <BaseInput
                        :id="formId + '-end'"
                        v-model="form.end_date"
                        type="date"
                        label="End date"
                        :error="fieldError('end_date')"
                    />
                    <p v-if="!fieldError('end_date')" class="mt-1 text-xs text-text-subtle">
                        {{ $t('Leave empty for a single day.') }}
                    </p>
                </div>
                <!-- Typ: gesetzlich / Schulferien / eigener Eintrag; Typwechsel setzt den Sondertag-Default -->
                <div class="md:col-span-2">
                    <ArtworkBaseListbox
                        v-model="holidayType"
                        :items="holidayTypeOptions"
                        by="id"
                        option-key="id"
                        option-label="name"
                        use-translations
                        label="Holiday type"
                        placeholder="Please select"
                        :enable-search="false"
                    />
                    <p v-if="form.errors.type" class="mt-1 text-[11.5px] text-danger">{{ form.errors.type }}</p>
                    <p v-else class="mt-1 text-xs text-text-subtle">
                        {{ $t('School holidays are not special days by default; statutory public holidays are.') }}
                    </p>
                </div>
            </div>

            <div class="space-y-3 border-t border-border-subtle pt-5">
                <div class="flex items-end gap-4">
                    <div class="min-w-0 flex-1">
                        <ArtworkBaseListbox
                            v-model="form.selectedSubdivisions"
                            :items="subdivisionOptions"
                            by="id"
                            :option-label="optionLabel"
                            label="Regions"
                            placeholder="Select regions"
                            multiple
                        />
                    </div>
                    <div class="shrink-0">
                        <ColorPickerComponent :color="form.color" @update-color="form.color = $event" />
                    </div>
                </div>
                <p v-if="subdivisionError || form.errors.color" class="text-[11.5px] text-danger">
                    {{ subdivisionError || form.errors.color }}
                </p>
                <div v-if="form.selectedSubdivisions.length > 0" class="flex flex-wrap items-center gap-2">
                    <BaseChip v-for="subdivision in form.selectedSubdivisions" :key="subdivision.id">
                        {{ optionLabel(subdivision) }}
                        <button
                            type="button"
                            class="-mr-1 inline-flex size-4 cursor-pointer items-center justify-center rounded-full text-text-subtle transition-colors duration-150 hover:text-danger motion-reduce:transition-none"
                            :aria-label="$t('Remove') + ': ' + subdivision.name"
                            @click="removeSubdivision(subdivision.id)"
                        >
                            <PropertyIcon name="IconX" class="size-3" stroke-width="2" aria-hidden="true" />
                        </button>
                    </BaseChip>
                </div>
                <p v-else class="text-xs text-text-subtle">
                    {{ $t('Without a region the entry applies everywhere.') }}
                </p>
            </div>

            <div class="space-y-4 border-t border-border-subtle pt-5">
                <ArtworkBaseToggle
                    :id="formId + '-yearly'"
                    v-model="form.yearly"
                    :label="$t('Repeat annually')"
                    :description="$t('The entry appears on the same date every year.')"
                />
                <BaseCheckbox
                    :id="formId + '-special-day'"
                    v-model="form.treatAsSpecialDay"
                    :label="$t('Treat as special day')"
                    :description="$t('A special day reduces the daily target of people whose contract has the special day rule active.')"
                />
            </div>
        </form>
        <template #footer>
            <BaseUIButton
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="form.processing"
                @click="closeModal(false)"
            />
            <BaseUIButton
                type="submit"
                :form="formId"
                label="Save"
                variant="primary"
                icon="IconCheck"
                :processing="form.processing"
                :disabled="form.processing"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed, nextTick, onMounted, ref, watch} from 'vue'
import {useForm} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import ColorPickerComponent from '@/Components/Globale/ColorPickerComponent.vue'
import {showAppToast} from '@/Helper/appToast.js'
import {countriesOf, subdivisionLabel, validateHolidayForm} from '../holidaySettings.js'

/**
 * Dialog zum Anlegen (ohne `holidayToEdit`) und Bearbeiten eines eigenen Feiertags oder Ferienzeitraums.
 */
defineOptions({name: 'EditHolidayModal'})

const props = defineProps({
    /** Eintrag zum Bearbeiten, null beim Anlegen */
    holidayToEdit: {
        type: Object,
        default: null,
    },
    subDivisions: {
        type: [Array, Object],
        required: true,
    },
    // [{id: 'public'|'school'|'custom', name: Übersetzungsschlüssel}]
    holidayTypeOptions: {
        type: Array,
        required: false,
        default: () => [
            {id: 'public', name: 'Statutory public holiday'},
            {id: 'school', name: 'School vacations'},
            {id: 'custom', name: 'Custom entry'},
        ],
    },
})

// close(true) nach erfolgreichem Speichern
const emit = defineEmits(['close'])

const {t} = useI18n()
const formId = 'holiday-form'
const isEdit = computed(() => props.holidayToEdit !== null)
const initialType = props.holidayToEdit?.type || 'custom'

const form = useForm({
    name: props.holidayToEdit?.name ?? '',
    date: props.holidayToEdit?.date ?? '',
    end_date: props.holidayToEdit?.end_date ?? '',
    color: props.holidayToEdit?.color ?? '#1c77d7',
    yearly: Boolean(props.holidayToEdit?.yearly),
    treatAsSpecialDay: Boolean(props.holidayToEdit?.treatAsSpecialDay),
    selectedSubdivisions: [...(props.holidayToEdit?.subdivisions ?? [])],
    type: initialType,
})

const subdivisionOptions = computed(() => Object.values(props.subDivisions ?? {}))
const hasSeveralCountries = computed(() => countriesOf(subdivisionOptions.value).length > 1)
const optionLabel = (subdivision) => subdivisionLabel(subdivision, hasSeveralCountries.value)

// Eigene Prüfung vor dem Absenden; danach gelten die Meldungen des Servers
const clientErrors = ref({})
const fieldError = (field) => (clientErrors.value[field] ? t(clientErrors.value[field]) : (form.errors[field] ?? ''))
const subdivisionError = computed(() => {
    const key = Object.keys(form.errors).find((name) => name.startsWith('selectedSubdivisions'))
    return key ? form.errors[key] : ''
})

watch(() => [form.name, form.date, form.end_date], () => {
    if (Object.keys(clientErrors.value).length > 0) {
        clientErrors.value = validateHolidayForm(form)
    }
})

const holidayType = ref(props.holidayTypeOptions.find((option) => option.id === initialType) ?? props.holidayTypeOptions[0] ?? null)
watch(holidayType, (option) => {
    const type = option?.id ?? 'custom'
    if (type === form.type) {
        return
    }
    form.type = type
    // Typwechsel: Sondertag-Default = gesetzlicher Feiertag (kann danach manuell überschrieben werden)
    form.treatAsSpecialDay = type === 'public'
})

onMounted(() => nextTick(() => document.getElementById(formId + '-name')?.focus()))

function closeModal(saved) {
    if (form.processing) {
        return
    }
    if (saved) {
        emit('close', true)
        return
    }
    emit('close')
}

function removeSubdivision(id) {
    form.selectedSubdivisions = form.selectedSubdivisions.filter((subdivision) => subdivision.id !== id)
}

function submit() {
    if (form.processing) {
        return
    }
    clientErrors.value = validateHolidayForm(form)
    if (Object.keys(clientErrors.value).length > 0) {
        return
    }

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showAppToast('success', t(isEdit.value ? 'Holiday saved.' : 'Holiday added.'))
            emit('close', true)
        },
    }
    // Leeres Enddatum als null senden: der Eintrag endet dann am Starttag
    const request = form.transform((data) => ({...data, end_date: data.end_date || null}))

    if (isEdit.value) {
        request.patch(route('holiday.update', props.holidayToEdit.id), options)
        return
    }
    request.post(route('holiday.store'), options)
}
</script>
