<template>
    <ArtworkBaseModal
        :title="isEdit ? 'Edit User Contract' : 'Create User Contract'"
        :description="isEdit ? 'Edit the user contract details.' : 'Create a new user contract.'"
        @close="close"
    >
        <form :id="formId" class="space-y-4" @submit.prevent="submit">
            <BaseAlertComponent
                v-if="isEdit"
                message="This is an existing contract template. Its values were copied into the contracts of the people who use it. For them, changes here only affect the three-month average and numeric values that are 0 in their own contract. Change all other values and switches in the contract of each person."
                use-translation
                type="warning"
            />

            <BaseInput
                id="user-contract-name"
                v-model="userContractForm.name"
                label="Name"
                required
                :error="nameError"
            />

            <BaseTextarea
                id="user-contract-description"
                v-model="userContractForm.description"
                label="Description"
                :maxlength="1000"
                :rows="2"
                :error="userContractForm.errors.description ?? ''"
            />

            <SettingsGuideBanner
                variant="static"
                title="Free days"
                :paragraphs="[
                    'Full and half free days per week define how many days off a person is entitled to each week. If the special-day rule is active, different free-day rules apply on special days.',
                    'The compensation period is the deadline in days within which a missed free day must be granted as a substitute day off.'
                ]"
            />

            <!-- Beide Wochenwerte sind Zielwerte der Kennzahlen (Ganze/halbe freie Tage je Spielzeithälfte) -->
            <div class="flex items-start gap-2">
                <div class="grow">
                    <BaseInput
                        id="free_full_days_per_week"
                        v-model="userContractForm.free_full_days_per_week"
                        label="Free Full Days Per Week"
                        type="number"
                        required
                        :min="0"
                        :max="7"
                        :error="fieldError('free_full_days_per_week')"
                    />
                </div>
                <ToolTipComponent
                    direction="left"
                    :tooltip-text="$t('Used as key-figure target: full free days per week × weeks of the season half = target for \'Full free days\' in the key figures (0 = no target).')"
                    icon="IconInfoCircle"
                    icon-size="h-4 w-4"
                    classes="text-text-subtle"
                    classes-button="mt-7"
                />
            </div>
            <div class="flex items-start gap-2">
                <div class="grow">
                    <BaseInput
                        id="free_half_days_per_week"
                        v-model="userContractForm.free_half_days_per_week"
                        label="Free Half Days Per Week"
                        type="number"
                        required
                        :min="0"
                        :max="14"
                        :error="fieldError('free_half_days_per_week')"
                    />
                </div>
                <ToolTipComponent
                    direction="left"
                    :tooltip-text="$t('Used as key-figure target: free half days per week × weeks of the season half = target for \'Granted half free days\' in the key figures (0 = no target).')"
                    icon="IconInfoCircle"
                    icon-size="h-4 w-4"
                    classes="text-text-subtle"
                    classes-button="mt-7"
                />
            </div>

            <div>
                <BaseCheckbox
                    id="special_day_rule_active"
                    v-model="userContractForm.special_day_rule_active"
                    :label="$t('Special Day Rule Active')"
                    :description="$t('Active: special days reduce the daily target of this person. Inactive: special days do not count, every day has the normal daily target (e.g. contracts where public holidays do not matter).')"
                />
                <p v-if="userContractForm.errors.special_day_rule_active" class="mt-1 text-xs text-danger">
                    {{ userContractForm.errors.special_day_rule_active }}
                </p>
            </div>

            <BaseInput
                id="compensation_period"
                v-model="userContractForm.compensation_period"
                label="Compensation Period (in days)"
                type="number"
                required
                :min="0"
                :max="3650"
                :error="fieldError('compensation_period')"
            />

            <div class="rounded-xl border border-accent-200 bg-accent-50/60 p-4">
                <BaseCheckbox
                    id="use_three_month_average_for_target_reduction"
                    v-model="userContractForm.use_three_month_average_for_target_reduction"
                    :label="$t('Use three-month average for target-hour reductions')"
                    :description="$t('For weekly holidays and holiday-related compensation days without work, the target is reduced by the average actual daily working time from the three completed calendar months before the affected day. Only days with recorded work are counted; sickness, non-worked holidays and days off are excluded. Confirmed individual working times are included through the daily working-time booking. If no eligible working day exists, the contractual daily target is used.')"
                />
            </div>

            <!-- Spielzeitbezogene Infodaten (DP-18) -->
            <div class="mt-6 border-t border-border-subtle pt-4">
                <h3 class="text-sm font-semibold text-text">{{ $t('Season-related info data') }}</h3>
                <p class="text-xs text-text-subtle mb-3">
                    {{ $t('Activate the parameters relevant for this contract and define the target value (X). The season is configured in the tool settings under "Communication & Legal".') }}
                </p>

                <SettingsGuideBanner
                    variant="static"
                    title="Season parameters"
                    class="mb-3"
                    :paragraphs="[
                        'These parameters define minimum entitlements per season — the value X is always the minimum that should be reached (e.g. at least X free Sundays per season).',
                        'The season itself is configured in the tool settings under \'Communication & Legal\'. The evaluation appears on the user info pages.'
                    ]"
                />

                <div class="space-y-3">
                    <div
                        v-for="param in seasonInfoParams"
                        :key="param.key"
                        class="rounded-md border border-border-subtle p-3"
                    >
                        <BaseCheckbox
                            :id="`param_${param.key}`"
                            v-model="userContractForm[param.activeKey]"
                            :label="$t(param.label)"
                        />
                        <div v-if="userContractForm[param.activeKey]" class="mt-2 pl-7">
                            <BaseInput
                                :id="param.key"
                                v-model="userContractForm[param.key]"
                                label="Minimum value (X)"
                                type="number"
                                :min="0"
                                :step="param.step || '1'"
                                :error="fieldError(param.key)"
                            />
                        </div>
                        <p v-else-if="fieldError(param.key)" class="mt-1 pl-7 text-xs text-danger">{{ fieldError(param.key) }}</p>
                    </div>

                    <!-- Urlaubsanspruch pro Kalenderjahr -->
                    <div class="rounded-md border border-border-subtle p-3">
                        <BaseInput
                            id="annual_vacation_days"
                            v-model="userContractForm.annual_vacation_days"
                            label="Annual vacation days (per calendar year)"
                            type="number"
                            :min="0"
                            :max="366"
                            :error="fieldError('annual_vacation_days')"
                        />
                    </div>
                </div>
            </div>

            <!-- Überstunden (DP-18 Stufe 2) -->
            <div class="mt-6 border-t border-border-subtle pt-4">
                <h3 class="text-sm font-semibold text-text">{{ $t('Overtime') }}</h3>

                <SettingsGuideBanner
                    variant="static"
                    title="Overtime deadline"
                    class="mt-3"
                    :paragraphs="[
                        'After the deadline has expired, overtime that has not been reduced is considered due for financial compensation — it is then no longer expected to be taken as time off.'
                    ]"
                />

                <div class="mt-3 rounded-md border border-border-subtle p-3">
                    <BaseCheckbox
                        id="overtime_rule_active"
                        v-model="userContractForm.overtime_rule_active"
                        :label="$t('Non-reduced overtime within the deadline leads to financial compensation')"
                    />
                    <div v-if="userContractForm.overtime_rule_active" class="mt-2 pl-7">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <BaseInput
                                id="overtime_compensation_period"
                                v-model="userContractForm.overtime_compensation_period"
                                label="Period within which overtime must be reduced"
                                type="number"
                                :min="1"
                                :error="fieldError('overtime_compensation_period')"
                            />
                            <OvertimePeriodUnitSelect v-model="userContractForm.overtime_compensation_period_unit" />
                        </div>
                        <p v-if="userContractForm.errors.overtime_compensation_period_unit" class="mt-1 text-xs text-danger">
                            {{ userContractForm.errors.overtime_compensation_period_unit }}
                        </p>
                        <p v-if="userContractForm.overtime_compensation_period_unit === 'calendar_weeks'" class="mt-1 text-xs text-text-subtle">
                            {{ $t('Calendar weeks: the deadline ends on the Sunday of the nth calendar week after the week in which the overtime accrued.') }}
                        </p>
                    </div>
                </div>
            </div>
        </form>

        <template #footer>
            <span v-if="submitted && hasClientErrors" class="mr-auto text-xs text-danger">
                {{ $t('Please check the marked fields.') }}
            </span>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="userContractForm.processing" @click="close" />
            <BaseUIButton
                variant="primary"
                type="submit"
                :form="formId"
                label="Save"
                icon="IconCheck"
                :disabled="!canSave"
                :processing="userContractForm.processing"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>

import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import BaseAlertComponent from "@/Components/Alerts/BaseAlertComponent.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BaseTextarea from "@/Artwork/Inputs/BaseTextarea.vue";
import SettingsGuideBanner from "@/Artwork/Guide/SettingsGuideBanner.vue";
import ToolTipComponent from "@/Components/ToolTips/ToolTipComponent.vue";
import {computed, ref} from "vue";
import {useForm} from "@inertiajs/vue3";
import {useI18n} from "vue-i18n";
import BaseCheckbox from "@/Artwork/Inputs/BaseCheckbox.vue";
import {isDuplicateName} from "@/Artwork/Settings/settingsList.js";
import {CONTRACT_NUMBER_LIMITS, contractNumberErrors} from "@/Pages/Settings/WorkTimePattern/workTimePatternList.js";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import OvertimePeriodUnitSelect from "@/Pages/Users/ContractWorkTime/OvertimePeriodUnitSelect.vue";

const DEFAULT_CONTRACT = {
    id: null,
    name: '',
    description: '',
    free_full_days_per_week: 0,
    free_half_days_per_week: 0,
    special_day_rule_active: true,
    compensation_period: 0,
    use_three_month_average_for_target_reduction: false,
    free_sundays_per_season: 0,
    days_off_first_26_weeks: 0.00,
    free_sundays_per_season_active: false,
    days_off_first_26_weeks_active: false,
    free_sundays_sat_mon_per_half: 0,
    free_sundays_sat_mon_per_half_active: false,
    free_sundays_and_saturdays_per_season: 0,
    free_sundays_and_saturdays_per_season_active: false,
    free_sundays_per_calendar_year: 0,
    free_sundays_per_calendar_year_active: false,
    one_and_half_day_combinations: 0,
    one_and_half_day_combinations_active: false,
    annual_vacation_days: 0,
    overtime_rule_active: false,
    overtime_compensation_period: null,
    overtime_compensation_period_unit: null,
}

const componentProps = defineProps({
    /** Vorlage zum Bearbeiten, null beim Anlegen */
    userContract: {type: Object, default: null},
    /** Namen der übrigen Vorlagen für die Dublettenprüfung */
    otherNames: {type: Array, default: () => []},
})

// Beim Anlegen (null) gelten die Vorgabewerte
const props = {userContract: {...DEFAULT_CONTRACT, ...(componentProps.userContract ?? {})}}

const {t} = useI18n()
const formId = 'user-contract-form'
const isEdit = computed(() => !!componentProps.userContract?.id)

const emit = defineEmits(['close']);

const userContractForm = useForm({
    id: props.userContract.id,
    name: props.userContract.name,
    description: props.userContract.description ?? '',
    free_full_days_per_week: props.userContract.free_full_days_per_week,
    free_half_days_per_week: props.userContract.free_half_days_per_week,
    special_day_rule_active: props.userContract.special_day_rule_active,
    compensation_period: props.userContract.compensation_period,
    use_three_month_average_for_target_reduction: props.userContract.use_three_month_average_for_target_reduction ?? false,
    free_sundays_per_season: props.userContract.free_sundays_per_season,
    days_off_first_26_weeks: props.userContract.days_off_first_26_weeks,
    // Spielzeitbezogene Infodaten (DP-18)
    free_sundays_per_season_active: props.userContract.free_sundays_per_season_active ?? false,
    days_off_first_26_weeks_active: props.userContract.days_off_first_26_weeks_active ?? false,
    free_sundays_sat_mon_per_half: props.userContract.free_sundays_sat_mon_per_half ?? 0,
    free_sundays_sat_mon_per_half_active: props.userContract.free_sundays_sat_mon_per_half_active ?? false,
    free_sundays_and_saturdays_per_season: props.userContract.free_sundays_and_saturdays_per_season ?? 0,
    free_sundays_and_saturdays_per_season_active:
        props.userContract.free_sundays_and_saturdays_per_season_active ?? false,
    free_sundays_per_calendar_year: props.userContract.free_sundays_per_calendar_year ?? 0,
    free_sundays_per_calendar_year_active: props.userContract.free_sundays_per_calendar_year_active ?? false,
    one_and_half_day_combinations: props.userContract.one_and_half_day_combinations ?? 0,
    one_and_half_day_combinations_active: props.userContract.one_and_half_day_combinations_active ?? false,
    annual_vacation_days: props.userContract.annual_vacation_days ?? 0,
    // Überstunden (DP-18 Stufe 2)
    overtime_rule_active: props.userContract.overtime_rule_active ?? false,
    overtime_compensation_period: props.userContract.overtime_compensation_period ?? null,
    overtime_compensation_period_unit: props.userContract.overtime_compensation_period_unit ?? null,
})

const seasonInfoParams = [
    { key: 'free_sundays_per_season', activeKey: 'free_sundays_per_season_active', label: 'Free Sundays per season' },
    { key: 'days_off_first_26_weeks', activeKey: 'days_off_first_26_weeks_active', label: 'Days off in the first 26 weeks', step: '0.5' },
    { key: 'free_sundays_sat_mon_per_half', activeKey: 'free_sundays_sat_mon_per_half_active', label: 'Free Sundays connected with Saturday/Monday per season half' },
    { key: 'free_sundays_and_saturdays_per_season', activeKey: 'free_sundays_and_saturdays_per_season_active', label: 'Free Sundays + Saturdays per season' },
    { key: 'free_sundays_per_calendar_year', activeKey: 'free_sundays_per_calendar_year_active', label: 'Free Sundays per calendar year' },
    { key: 'one_and_half_day_combinations', activeKey: 'one_and_half_day_combinations_active', label: '1.5-day combinations' },
];

// Fehler der Zahlenfelder erst nach dem ersten Speicherversuch zeigen
const submitted = ref(false)

const duplicate = computed(() => isDuplicateName(componentProps.otherNames, userContractForm.name))
const nameError = computed(() => {
    if (duplicate.value) return t('A contract template with this name already exists.')
    return userContractForm.errors.name ?? ''
})

const numberErrors = computed(() => contractNumberErrors(userContractForm))
const hasClientErrors = computed(() => Object.keys(numberErrors.value).length > 0)

/** Fehlertext eines Feldes: Prüfung im Dialog (nach dem ersten Speicherversuch), sonst die Servermeldung */
function fieldError(field) {
    const kind = submitted.value ? numberErrors.value[field] : null
    if (kind === 'required') return t('Please enter a value.')
    if (kind === 'integer') return t('Please enter a whole number.')
    if (kind === 'range') {
        return t('Please enter a value between {min} and {max}.', {
            min: CONTRACT_NUMBER_LIMITS[field].min,
            max: CONTRACT_NUMBER_LIMITS[field].max,
        })
    }
    return userContractForm.errors[field] ?? ''
}

const canSave = computed(() => String(userContractForm.name ?? '').trim() !== '' && !duplicate.value)

function close() {
    if (userContractForm.processing) return
    if (userContractForm.isDirty && !window.confirm(t('You have unsaved changes. Close without saving?'))) return
    emit('close')
}

const submit = () => {
    if (!canSave.value || userContractForm.processing) return
    submitted.value = true
    if (hasClientErrors.value) return

    const options = {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    }

    userContractForm.transform((data) => ({...data, name: String(data.name ?? '').trim()}))

    if (isEdit.value) {
        userContractForm.patch(route('user-contract-settings.update', userContractForm.id), options)
        return
    }
    userContractForm.post(route('user-contract-settings.store'), options)
}

</script>

