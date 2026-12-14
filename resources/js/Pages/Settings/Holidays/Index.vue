<template>
    <AppLayout :title="$t('Public holidays & school holidays')">
        <!-- Ohne Termin-Einstellungsrecht (reine Dienstplanung) ohne Event-Settings-Tabs: die Tabs führen sonst auf 403-Seiten -->
        <component :is="canManage ? EventSettingHeader : 'div'" v-bind="frameProps">
            <template v-if="canManage" #actions>
                <BaseUIButton
                    variant="secondary"
                    icon="IconDownload"
                    label="Import holidays"
                    @click="showImportModal = true"
                />
                <BaseUIButton
                    variant="primary"
                    icon="IconCirclePlus"
                    label="Add holiday"
                    @click="openHolidayModal(null)"
                />
            </template>

            <div v-if="!canManage" class="mb-4">
                <BasePageTitle
                    title="Public holidays & school holidays"
                    description="Read-only view: you can mark holidays as special days for shift planning. Creating, editing and importing entries requires the event settings permission."
                />
            </div>

            <SettingsGuideBanner
                storage-key="settings-guide.event.holidays"
                title="How does this area work?"
                :paragraphs="guideParagraphs"
                class="mb-4"
            />

            <SettingsCard
                :title="$t('Entries')"
                :description="$t('The special day tick is saved immediately.')"
                :count="holidays.length"
            >
                <template v-if="canManage && visibleHolidays.length > 0" #actions>
                    <BaseUIButton
                        variant="ghost"
                        size="sm"
                        icon="IconChecks"
                        label="Mark shown as special days"
                        :disabled="bulkChanges(true).count === 0"
                        @click="bulkAction = {value: true, ...bulkChanges(true)}"
                    />
                    <BaseUIButton
                        variant="ghost"
                        size="sm"
                        icon="IconSquareOff"
                        label="Remove special day from shown"
                        :disabled="bulkChanges(false).count === 0"
                        @click="bulkAction = {value: false, ...bulkChanges(false)}"
                    />
                </template>

                <div v-if="holidays.length > 0" class="space-y-3">
                    <div class="grid grid-cols-1 items-end gap-3 md:grid-cols-4">
                        <div class="md:col-span-2">
                            <BaseInput
                                id="holiday-search"
                                v-model="filters.query"
                                label="Search by name or region"
                                :show-label="false"
                                :placeholder="$t('Search by name or region')"
                                is-small
                            />
                        </div>
                        <ArtworkBaseListbox
                            v-model="yearOption"
                            :items="yearOptions"
                            by="id"
                            option-key="id"
                            option-label="name"
                            label="Year"
                            :enable-search="false"
                            is-small
                        />
                        <ArtworkBaseListbox
                            v-model="subdivisionOption"
                            :items="subdivisionFilterOptions"
                            by="id"
                            option-key="id"
                            option-label="name"
                            label="Region"
                            is-small
                        />
                    </div>
                    <SettingsFilterChips
                        v-model="filters.type"
                        :label="$t('Filter by type')"
                        :options="typeOptions"
                    />
                </div>

                <ul
                    v-if="visibleHolidays.length > 0"
                    class="mt-4 divide-y divide-border-subtle border-y border-border-subtle"
                >
                    <SettingsRow
                        v-for="holiday in shownHolidays"
                        :key="holiday.id"
                        :name="holiday.name"
                        :color="holiday.color ?? ''"
                        :clickable="canEdit(holiday)"
                        :data-holiday-row="holiday.id"
                        @open="openHolidayModal(holiday)"
                    >
                        <template #chips>
                            <BaseChip :variant="holidayTypeMeta(holiday.type).variant">
                                {{ $t(holidayTypeMeta(holiday.type).label) }}
                            </BaseChip>
                            <BaseChip v-if="holiday.from_api">{{ $t('Imported') }}</BaseChip>
                            <BaseChip v-if="holiday.yearly">{{ $t('Every year') }}</BaseChip>
                        </template>
                        <template #meta>
                            <span class="tabular-nums">{{ formatDateRange(holiday, $t('until')) }}</span>
                            <span aria-hidden="true">·</span>
                            <span>{{ regionNames(holiday) || $t('Applies everywhere') }}</span>
                        </template>
                        <template #actions>
                            <div class="mr-2">
                                <BaseCheckbox
                                    :id="`treat-as-special-day-${holiday.id}`"
                                    :model-value="specialDayValue(holiday, specialDayOverrides)"
                                    :label="$t('Special Day')"
                                    :disabled="!canToggleSpecialDay || savingSpecialDayIds.has(holiday.id)"
                                    @update:model-value="saveSpecialDay(holiday, $event)"
                                />
                            </div>
                            <template v-if="canManage">
                                <SettingsRowAction
                                    icon="IconEdit"
                                    :label="$t('Edit')"
                                    :subject="holiday.name"
                                    :disabled="holiday.from_api"
                                    :disabled-hint="$t('Imported entries are maintained by the import and cannot be edited.')"
                                    @click="openHolidayModal(holiday)"
                                />
                                <SettingsRowAction
                                    icon="IconTrash"
                                    :label="$t('Delete')"
                                    :subject="holiday.name"
                                    danger
                                    :disabled="holiday.from_api"
                                    :disabled-hint="$t('Imported entries are maintained by the import and cannot be deleted.')"
                                    @click="holidayToDelete = holiday"
                                />
                            </template>
                        </template>
                    </SettingsRow>
                </ul>

                <SettingsListEmpty
                    v-else
                    :class="holidays.length > 0 ? 'mt-4' : ''"
                    :text="$t(canManage
                        ? 'No public holidays or school vacations yet. Import them via the interface or add your own.'
                        : 'No public holidays or school vacations have been entered yet.')"
                    :filtered-text="$t('No entries match the search or the filters.')"
                    :filtered="filtered"
                    :action-label="canManage ? 'Add holiday' : ''"
                    @reset="resetFilters"
                    @action="openHolidayModal(null)"
                />

                <div
                    v-if="visibleHolidays.length > 0 && (filtered || hiddenCount > 0)"
                    class="mt-3 flex flex-wrap items-center justify-between gap-3 text-xs text-text-subtle"
                >
                    <span>
                        {{ $t('{shown} of {total} entries shown', {shown: shownHolidays.length, total: holidays.length}) }}
                    </span>
                    <BaseUIButton
                        v-if="hiddenCount > 0"
                        variant="ghost"
                        size="sm"
                        hide-icon
                        :use-translation="false"
                        :label="$t('Show {count} more entries', {count: hiddenCount})"
                        @click="showAll = true"
                    />
                </div>
            </SettingsCard>

            <!-- Dialoge -->
            <ImportHolidaysModal
                v-if="showImportModal"
                :subdivisions="subdivisions"
                :settings="settings"
                :instance-country="instanceCountry"
                :initial-color="importColor"
                @close="showImportModal = false"
                @imported="onImported"
            />

            <EditHolidayModal
                v-if="holidayModal"
                :key="holidayModal.holiday?.id ?? 'new'"
                :holiday-to-edit="holidayModal.holiday"
                :sub-divisions="subdivisions"
                :holiday-type-options="holidayTypeOptions"
                @close="holidayModal = null"
            />

            <ConfirmDeleteModal
                v-if="holidayToDelete"
                :title="$t('Delete holiday')"
                :description="$t('Do you really want to delete {name} ({date})? This cannot be undone.', {
                    name: holidayToDelete.name,
                    date: formatDateRange(holidayToDelete, $t('until')),
                })"
                :loading="deleting"
                @delete="deleteHoliday"
                @closed="closeDeleteModal"
            />

            <ArtworkBaseModal
                v-if="bulkAction"
                :title="bulkAction.value ? 'Mark shown as special days' : 'Remove special day from shown'"
                modal-size="sm:max-w-lg"
                @close="closeBulkAction"
            >
                <p class="text-sm text-text">
                    {{ $t(bulkAction.value
                        ? 'The special day tick is set for {count} of the entries shown.'
                        : 'The special day tick is removed from {count} of the entries shown.',
                        {count: bulkAction.count}) }}
                </p>
                <template #footer>
                    <BaseUIButton
                        label="Cancel"
                        is-cancel-button
                        hide-icon
                        :disabled="bulkSaving"
                        @click="closeBulkAction"
                    />
                    <BaseUIButton
                        variant="primary"
                        icon="IconCheck"
                        label="Apply"
                        :processing="bulkSaving"
                        :disabled="bulkSaving"
                        @click="runBulkAction"
                    />
                </template>
            </ArtworkBaseModal>
        </component>
    </AppLayout>
</template>

<script setup>
import {computed, reactive, ref, watch} from 'vue'
import axios from 'axios'
import {router, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import AppLayout from '@/Layouts/AppLayout.vue'
import EventSettingHeader from '@/Pages/Settings/EventSettingComponents/EventSettingHeader.vue'
import {usePermission} from '@/Composeables/Permission.js'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BasePageTitle from '@/Artwork/Titles/BasePageTitle.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import SettingsFilterChips from '@/Artwork/Settings/SettingsFilterChips.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import EditHolidayModal from '@/Pages/Settings/Holidays/Components/EditHolidayModal.vue'
import ImportHolidaysModal from '@/Pages/Settings/Holidays/Components/ImportHolidaysModal.vue'
import {failedRequestMessage, showAppToast} from '@/Helper/appToast.js'
import {
    HOLIDAY_TYPE_META,
    bulkSpecialDayChanges,
    countByType,
    defaultYear,
    filterHolidays,
    formatDateRange,
    holidayTypeMeta,
    holidayYears,
    isFiltered,
    regionNames,
    specialDayValue,
} from './holidaySettings.js'

const props = defineProps({
    /** Alle Einträge, nach Datum sortiert */
    holidays: {type: Array, required: true},
    subdivisions: {type: Array, required: true},
    settings: {type: Object, required: true},
    /** Vorauswahl des Typfilters aus der Adresse */
    typeFilter: {type: String, required: false, default: null},
    holidayTypes: {type: Array, required: false, default: () => ['public', 'school', 'custom']},
    instanceCountry: {type: String, required: false, default: null},
    importColor: {type: String, required: false, default: null},
})

const {t} = useI18n()

// Rechte: Termin-Einstellungen = volle Verwaltung; "can plan shifts" = read-only + Sondertag-Häkchen
const {can, hasAdminRole} = usePermission(usePage().props)
const canManage = computed(() => hasAdminRole() || can('change event settings'))
const canPlanShifts = computed(() => hasAdminRole() || can('can plan shifts'))
const canToggleSpecialDay = computed(() => canManage.value || canPlanShifts.value)
const canEdit = (holiday) => canManage.value && !holiday.from_api

// Kopf mit Reitern nur für die Verwaltung; Titel und Beschreibung liefert der Kopf für den aktiven Reiter
const frameProps = computed(() => (canManage.value ? {} : {class: 'artwork-container'}))

const guideParagraphs = computed(() => [
    'Public holidays and school vacations appear coloured in the calendar, the planning calendar and the shift plan. Import them via the interface or create them yourself.',
    'Special days reduce the daily target to 0 or by the weekday average (three-month mode), provided the contract has the special day rule active and no work was done on that day. School vacations are not special days.',
    canManage.value
        ? 'Imported entries are maintained by the import. It adds new entries, updates existing ones and keeps the special day ticks you have set.'
        : 'Tick \'Special Day\' to reduce the daily target of people with an active special day rule on that day. Changes are saved immediately.',
])

// --- Suche und Filter -----------------------------------------------------------------
const holidayTypeOptions = (props.holidayTypes ?? []).map((id) => ({id, name: holidayTypeMeta(id).label}))
const initialType = Object.keys(HOLIDAY_TYPE_META).includes(props.typeFilter) ? props.typeFilter : 'all'

const filters = reactive({
    query: '',
    year: defaultYear(props.holidays, new Date().getFullYear()),
    type: initialType,
    subdivisionId: 'all',
})

const yearOptions = computed(() => [
    {id: 'all', name: t('All years')},
    ...holidayYears(props.holidays).map((year) => ({id: year, name: String(year)})),
])
const yearOption = computed({
    get: () => yearOptions.value.find((option) => option.id === filters.year) ?? yearOptions.value[0],
    set: (option) => { filters.year = option?.id ?? 'all' },
})

// Nur Regionen, die in den Einträgen vorkommen
const subdivisionFilterOptions = computed(() => {
    const used = new Map()
    props.holidays.forEach((holiday) => {
        (holiday.subdivisions ?? []).forEach((subdivision) => used.set(subdivision.id, subdivision))
    })
    const sorted = [...used.values()].sort((a, b) => a.name.localeCompare(b.name))
    return [{id: 'all', name: t('All regions')}, ...sorted.map(({id, name}) => ({id, name}))]
})
const subdivisionOption = computed({
    get: () => subdivisionFilterOptions.value.find((option) => option.id === filters.subdivisionId)
        ?? subdivisionFilterOptions.value[0],
    set: (option) => { filters.subdivisionId = option?.id ?? 'all' },
})

const typeOptions = computed(() => {
    const counts = countByType(props.holidays, filters)
    return [
        {value: 'all', label: t('All'), count: counts.all},
        ...holidayTypeOptions.map((option) => ({
            value: option.id,
            label: t(option.name),
            count: counts[option.id] ?? 0,
        })),
    ]
})

const visibleHolidays = computed(() => filterHolidays(props.holidays, filters))
const filtered = computed(() => isFiltered(filters))

// Lange Listen (mehrere Jahre, viele Regionen) zuerst gekürzt zeigen
const PAGE_SIZE = 150
const showAll = ref(false)
const shownHolidays = computed(() => (showAll.value ? visibleHolidays.value : visibleHolidays.value.slice(0, PAGE_SIZE)))
const hiddenCount = computed(() => visibleHolidays.value.length - shownHolidays.value.length)

watch(filters, () => { showAll.value = false })

function resetFilters() {
    filters.query = ''
    filters.year = 'all'
    filters.type = 'all'
    filters.subdivisionId = 'all'
}

function reloadHolidays() {
    router.reload({only: ['holidays', 'settings', 'importColor']})
}

// --- Sondertag: speichert sofort, bei Fehler zurück auf den gespeicherten Stand --------
const specialDayOverrides = ref({})
const savingSpecialDayIds = ref(new Set())

// Frisch geladene Liste ist der gespeicherte Stand
watch(() => props.holidays, () => { specialDayOverrides.value = {} })

function setSaving(id, saving) {
    const next = new Set(savingSpecialDayIds.value)
    if (saving) {
        next.add(id)
    } else {
        next.delete(id)
    }
    savingSpecialDayIds.value = next
}

function dropOverride(id) {
    const next = {...specialDayOverrides.value}
    delete next[id]
    specialDayOverrides.value = next
}

async function saveSpecialDay(holiday, checked) {
    const id = holiday.id
    if (!canToggleSpecialDay.value || savingSpecialDayIds.value.has(id)) return

    specialDayOverrides.value = {...specialDayOverrides.value, [id]: checked}
    setSaving(id, true)

    try {
        if (canPlanShifts.value) {
            const {data} = await axios.patch(
                route('holiday.special-day.update', id),
                {treatAsSpecialDay: checked},
                {skipErrorToast: true}
            )
            specialDayOverrides.value = {...specialDayOverrides.value, [id]: Boolean(data?.treatAsSpecialDay)}
        } else {
            // Termin-Einstellungen ohne Dienstplanungsrecht: die Einzelroute ist der Dienstplanung
            // vorbehalten, deshalb über die Sammelroute der Verwaltung
            await axios.post(route('holiday.batch-update'), {holidays: {[id]: checked}}, {skipErrorToast: true})
        }
        showAppToast('success', holiday.name + ': ' + t(checked ? 'Marked as special day.' : 'No longer marked as special day.'))
    } catch (error) {
        dropOverride(id)
        showAppToast('error', failedRequestMessage(error, 'Saving failed'))
    } finally {
        setSaving(id, false)
    }
}

// --- Sammelaktion über die angezeigten Einträge -----------------------------------------
const bulkAction = ref(null)
const bulkSaving = ref(false)

function bulkChanges(value) {
    const changes = bulkSpecialDayChanges(visibleHolidays.value, value, specialDayOverrides.value)
    return {changes, count: Object.keys(changes).length}
}

function closeBulkAction() {
    if (!bulkSaving.value) {
        bulkAction.value = null
    }
}

async function runBulkAction() {
    if (!bulkAction.value || bulkSaving.value) return

    const {changes, count} = bulkAction.value
    bulkSaving.value = true
    try {
        await axios.post(route('holiday.batch-update'), {holidays: changes}, {skipErrorToast: true})
        specialDayOverrides.value = {...specialDayOverrides.value, ...changes}
        showAppToast('success', t('{count} entries updated.', {count}, count))
        bulkAction.value = null
    } catch (error) {
        showAppToast('error', failedRequestMessage(error, 'Saving failed'))
    } finally {
        bulkSaving.value = false
    }
}

// --- Anlegen, Bearbeiten, Löschen, Import -------------------------------------------------
const showImportModal = ref(false)
const holidayModal = ref(null)
const holidayToDelete = ref(null)
const deleting = ref(false)

function openHolidayModal(holiday) {
    if (!canManage.value || (holiday && holiday.from_api)) return
    holidayModal.value = {holiday}
}

function onImported() {
    showImportModal.value = false
    reloadHolidays()
}

function closeDeleteModal() {
    if (!deleting.value) {
        holidayToDelete.value = null
    }
}

function deleteHoliday() {
    if (!holidayToDelete.value || deleting.value) return

    const name = holidayToDelete.value.name
    deleting.value = true
    router.delete(route('holiday.delete', holidayToDelete.value.id), {
        preserveScroll: true,
        onSuccess: () => showAppToast('success', t('{name} was deleted.', {name})),
        onFinish: () => {
            deleting.value = false
            holidayToDelete.value = null
        },
    })
}
</script>
