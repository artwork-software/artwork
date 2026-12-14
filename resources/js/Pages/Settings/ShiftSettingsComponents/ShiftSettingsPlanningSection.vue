<template>
    <div class="space-y-4">
        <ShiftSettingToggleCard
            id="allow_shift_overbooking"
            :title="$t('Overbooking of shifts')"
            :description="$t('If activated, planners can assign more people to a shift than the defined demand. Overbooked positions are marked separately and the demand remains unchanged.')"
            :toggle-label="$t('Allow overbooking')"
            :model-value="allowOverbooking"
            :read-only="!canEdit"
            :disabled="savingField === 'allow_shift_overbooking'"
            @update:model-value="toggle('allow_shift_overbooking', $event)"
        />

        <ShiftSettingToggleCard
            id="project_assignments_enabled"
            :title="$t('Project assignments')"
            :description="$t('If deactivated, all buttons and displays for project assignments and project wishes are hidden in the shift plan, the personal roster and the project shift tab. Existing assignments are kept and reappear when the function is reactivated.')"
            :toggle-label="$t('Use project assignments')"
            :model-value="projectAssignments"
            :read-only="!canEdit"
            :disabled="savingField === 'project_assignments_enabled'"
            @update:model-value="toggle('project_assignments_enabled', $event)"
        />

        <SettingsCard
            :title="$t('Shifts in shift plan subscription')"
            :description="$t('When a user subscribes to their own shift plan, the following shifts should appear:')"
        >
            <SettingsSegmented
                :model-value="aboShowAllShifts"
                :options="aboOptions"
                :disabled="!canEdit || savingField === 'calendar_abo_show_all_shifts'"
                @update:model-value="saveAbo"
            />
            <p class="mt-3 max-w-3xl text-xs text-text-subtle">
                {{ $t('A committed shift is a shift that has been declared as finished in the duty roster by a shift planner using the button Commit all shifts and, if active, has been approved by the duty roster release workflow.') }}
            </p>
            <p class="mt-1 max-w-3xl text-xs text-text-subtle">
                {{ $t('If the option is active, shifts that are not yet committed also appear in the calendar subscription, marked with [vorläufig]. They can still change.') }}
            </p>
            <p v-if="!canEdit" class="mt-2 text-xs text-text-subtle">{{ $t('You have read access only') }}</p>
        </SettingsCard>

        <ShiftSettingToggleCard
            id="hide_uncommitted_shifts_from_own_roster"
            :title="$t('Uncommitted shifts in own roster')"
            :description="$t('Controls whether people can see shifts in their own roster before those shifts have been committed.')"
            :toggle-label="$t('Hide uncommitted shifts from own roster')"
            :toggle-description="hideUncommitted
                ? $t('Active: uncommitted shifts are hidden from a person in their own roster. The individual permission “View own uncommitted shifts” can be granted as an exception.')
                : $t('Inactive: current production behavior is preserved and people continue to see their own uncommitted shifts.')"
            :model-value="hideUncommitted"
            :read-only="!canEdit"
            :disabled="savingField === 'hide_uncommitted_shifts_from_own_roster'"
            @update:model-value="toggle('hide_uncommitted_shifts_from_own_roster', $event)"
        />
    </div>
</template>

<script setup>
import {computed, ref} from 'vue'
import {useI18n} from 'vue-i18n'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsSegmented from '@/Artwork/Settings/SettingsSegmented.vue'
import ShiftSettingToggleCard from '@/Pages/Settings/ShiftSettingsComponents/ShiftSettingToggleCard.vue'
import {useInstantSave} from '@/Composeables/useShiftSettingsFeedback.js'

/**
 * Unterreiter „Dienstplan-Verhalten“: Überbuchung, Projektzuordnungen, Dienstplan-Abo und
 * Sichtbarkeit nicht festgeschriebener Schichten. Alle Einstellungen speichern sofort.
 */
defineOptions({name: 'ShiftSettingsPlanningSection'})

const props = defineProps({
    shiftSettings: {type: Object, required: true},
    canEdit: {type: Boolean, default: false},
})

const {t} = useI18n()
const {saveInstantly} = useInstantSave()

const savingField = ref(null)
const saving = computed({
    get: () => savingField.value !== null,
    set: (value) => {
        if (!value) savingField.value = null
    },
})

const allowOverbooking = ref(Boolean(props.shiftSettings.allow_shift_overbooking))
const projectAssignments = ref(Boolean(props.shiftSettings.project_assignments_enabled))
const aboShowAllShifts = ref(Boolean(props.shiftSettings.calendar_abo_show_all_shifts))
const hideUncommitted = ref(Boolean(props.shiftSettings.hide_uncommitted_shifts_from_own_roster))

// Refs bleiben im Skript: Im Template wären sie bereits ausgepackt und ließen sich nicht zurücksetzen
const FIELDS = {
    allow_shift_overbooking: {state: allowOverbooking, routeName: 'shift.settings.update.allow-shift-overbooking'},
    project_assignments_enabled: {
        state: projectAssignments,
        routeName: 'shift.settings.update.project-assignments-enabled',
    },
    calendar_abo_show_all_shifts: {
        state: aboShowAllShifts,
        routeName: 'shift.settings.update.calendar-abo-show-all-shifts',
    },
    hide_uncommitted_shifts_from_own_roster: {
        state: hideUncommitted,
        routeName: 'shift.settings.update.own-roster-uncommitted-visibility',
    },
}

function toggle(field, value) {
    const {state, routeName} = FIELDS[field]
    savingField.value = field
    saveInstantly({state, value, url: route(routeName), payload: {[field]: value}, saving})
}

const aboOptions = computed(() => [
    {value: false, label: t('Only committed shifts')},
    {value: true, label: t('All shifts')},
])

function saveAbo(value) {
    if (value === aboShowAllShifts.value) return
    toggle('calendar_abo_show_all_shifts', value)
}
</script>
