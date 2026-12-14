<template>
    <div class="space-y-4">
        <ShiftSettingToggleCard
            v-if="isAdmin"
            id="granular_permissions_enabled"
            :title="$t('Permission model')"
            :description="$t('In simple mode, the existing general shift-settings permission continues to grant access to all areas. In granular mode, separate read and edit permissions are evaluated for each settings area.')"
            :toggle-label="$t('Enable granular shift-setting permissions')"
            :toggle-description="granularPermissions ? $t('Granular mode active') : $t('Simple mode active')"
            :model-value="granularPermissions"
            :disabled="savingField === 'granular_permissions_enabled'"
            @update:model-value="saveGranularPermissions"
        >
            <SettingsGuideBanner
                class="mt-4"
                variant="static"
                title="What the permission model changes"
                :paragraphs="[
                    granularPermissions
                        ? 'The general permission remains the module access. The subordinate permissions now determine which areas may be read or edited. Edit permission also includes read access.'
                        : 'Existing houses retain the current behavior. Subordinate permissions are stored but are not evaluated.',
                    'When granular mode is enabled for the first time, all subordinate permissions are initially granted to existing holders of the general permission and can then be removed individually.',
                ]"
            />
        </ShiftSettingToggleCard>

        <ShiftSettingToggleCard
            id="work_time_accounting_enabled"
            :title="$t('Work time accounting')"
            :description="$t('If deactivated, the shift plan is only used to create and staff shifts: no target hours from work time patterns, no work time balance, no overtime and no nightly booking. Planned hours stay visible. Stored patterns, contracts and balances are kept; days while the calculation is off are not booked afterwards.')"
            :toggle-label="$t('Calculate work time')"
            :model-value="workTimeAccounting"
            :read-only="!canEdit"
            :disabled="savingField === 'work_time_accounting_enabled'"
            @update:model-value="saveWorkTimeAccounting"
        />

        <SettingsCard
            :title="$t('Night work period')"
            :description="$t('Hours in this window are booked as night hours. ArbZG: 23–6 h, TVöD: 21–6 h.')"
        >
            <form id="nightTimesForm" class="max-w-xl" novalidate @submit.prevent="saveNightTimes">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <BaseInput
                        id="start_night_time"
                        v-model="nightTimesForm.start_night_time"
                        type="time"
                        label="Night hours from"
                        required
                        :disabled="!canEdit"
                        :error="nightTimesForm.errors.start_night_time ?? ''"
                        @update:model-value="nightTimesForm.clearErrors('start_night_time')"
                    />
                    <BaseInput
                        id="end_night_time"
                        v-model="nightTimesForm.end_night_time"
                        type="time"
                        label="Night hours until"
                        required
                        :disabled="!canEdit"
                        :error="nightTimesForm.errors.end_night_time ?? ''"
                        @update:model-value="nightTimesForm.clearErrors('end_night_time')"
                    />
                </div>
                <div v-if="canEdit" class="mt-4 flex flex-wrap items-center justify-end gap-3 border-t border-border-subtle pt-4">
                    <span v-if="nightTimesForm.isDirty" class="mr-auto text-xs text-text-subtle" role="status">
                        {{ $t('Unsaved changes') }}
                    </span>
                    <BaseUIButton
                        variant="ghost"
                        hide-icon
                        label="Discard"
                        :disabled="!nightTimesForm.isDirty || nightTimesForm.processing"
                        @click="discardNightTimes"
                    />
                    <BaseUIButton
                        type="submit"
                        form="nightTimesForm"
                        variant="primary"
                        icon="IconDeviceFloppy"
                        label="Save"
                        :processing="nightTimesForm.processing"
                        :disabled="!canSaveNightTimes"
                    />
                </div>
                <p v-else class="mt-2 text-xs text-text-subtle">{{ $t('You have read access only') }}</p>
            </form>
        </SettingsCard>

        <SettingsCard
            :title="$t('Sort settings')"
            :description="$t('Configure the behaviour of shift plans sort opportunity.')"
        >
            <SettingsSegmented
                :model-value="useFirstNameForSort"
                :options="sortOptions"
                :disabled="!canEdit || savingField === 'use_first_name_for_sort'"
                @update:model-value="saveSort"
            />
            <p v-if="!canEdit" class="mt-2 text-xs text-text-subtle">{{ $t('You have read access only') }}</p>
        </SettingsCard>
    </div>
</template>

<script setup>
import {computed, ref} from 'vue'
import {useForm} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsSegmented from '@/Artwork/Settings/SettingsSegmented.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import ShiftSettingToggleCard from '@/Pages/Settings/ShiftSettingsComponents/ShiftSettingToggleCard.vue'
import {useUnsavedChangesGuard} from '@/Composeables/useUnsavedChangesGuard.js'
import {useInstantSave} from '@/Composeables/useShiftSettingsFeedback.js'

/**
 * Unterreiter „Allgemein“ der Schicht-Einstellungen: Berechtigungsmodell (nur Admins),
 * Arbeitszeitberechnung, Nachtarbeitszeitraum und Sortierung.
 */
defineOptions({name: 'ShiftSettingsGeneralSection'})

const props = defineProps({
    shiftSettings: {type: Object, required: true},
    nightTimes: {type: Object, default: () => ({})},
    canEdit: {type: Boolean, default: false},
    isAdmin: {type: Boolean, default: false},
})

const {t} = useI18n()
const {saveInstantly} = useInstantSave()

// Welcher Schalter gerade speichert (sperrt nur diesen)
const savingField = ref(null)
const saving = computed({
    get: () => savingField.value !== null,
    set: (value) => {
        if (!value) savingField.value = null
    },
})

function save(field, state, value, routeName) {
    savingField.value = field
    saveInstantly({state, value, url: route(routeName), payload: {[field]: value}, saving})
}

// --- Schalter ---------------------------------------------------------------------------------
const granularPermissions = ref(Boolean(props.shiftSettings.granular_permissions_enabled))
const workTimeAccounting = ref(Boolean(props.shiftSettings.work_time_accounting_enabled))
const useFirstNameForSort = ref(Boolean(props.shiftSettings.use_first_name_for_sort))

function saveGranularPermissions(value) {
    save('granular_permissions_enabled', granularPermissions, value, 'shift.settings.update.granular-permissions')
}

function saveWorkTimeAccounting(value) {
    save('work_time_accounting_enabled', workTimeAccounting, value, 'shift.settings.update.work-time-accounting-enabled')
}

// Der gespeicherte Wert `true` steht seit jeher für die Sortierung nach Nachnamen (so liest ihn der Dienstplan)
const sortOptions = computed(() => [
    {value: false, label: t('Sort by first name')},
    {value: true, label: t('Sort by last name')},
])

function saveSort(value) {
    if (value === useFirstNameForSort.value) return
    save('use_first_name_for_sort', useFirstNameForSort, value, 'shift.settings.update.shift-settings.use-first-name-for-sort')
}

// --- Nachtarbeitszeitraum: Formular mit Speichern-Knopf ----------------------------------------
const nightTimesForm = useForm({
    start_night_time: props.nightTimes?.start_night_time || '22:00',
    end_night_time: props.nightTimes?.end_night_time || '06:00',
})

useUnsavedChangesGuard(() => nightTimesForm.isDirty)

const canSaveNightTimes = computed(() => nightTimesForm.isDirty
    && !nightTimesForm.processing
    && Boolean(nightTimesForm.start_night_time)
    && Boolean(nightTimesForm.end_night_time))

function saveNightTimes() {
    if (!canSaveNightTimes.value) return
    nightTimesForm.patch(route('shift.settings.update.night-times'), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            // Gespeicherter Stand wird zur neuen Ausgangslage (isDirty wieder false);
            // die Erfolgsmeldung kommt als Flash vom Server
            nightTimesForm.defaults()
        },
    })
}

function discardNightTimes() {
    nightTimesForm.reset()
    nightTimesForm.clearErrors()
}
</script>
