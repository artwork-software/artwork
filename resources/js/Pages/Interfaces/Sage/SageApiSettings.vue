<template>
    <SettingsCard
        :title="$t('Sage interface')"
        :description="$t('Would you like to have the bookings from Sage automatically imported into the respective project budgets? Then simply enter your API key here and say when the daily API query should take place.')"
    >
        <InterfaceStatus :state="status" :text="statusText" />

        <!-- Verbindung: Formular mit eigenem Speichern-Knopf -->
        <form class="max-w-2xl space-y-4" novalidate @submit.prevent="saveSettings">
            <BaseInput
                id="sageHost"
                v-model="sageForm.host"
                label="Host"
                placeholder="https://"
                required
                :error="fieldError('host')"
            />
            <BaseInput
                id="sageEndpoint"
                v-model="sageForm.endpoint"
                label="Endpoint"
                required
                :error="fieldError('endpoint')"
            />
            <BaseInput
                id="sageUser"
                v-model="sageForm.user"
                label="User"
                required
                :error="fieldError('user')"
            />
            <div>
                <BaseInput
                    id="sagePassword"
                    v-model="sageForm.password"
                    type="password"
                    label="Password"
                    autocomplete="new-password"
                    :placeholder="sageSettings?.has_password ? '••••••••' : ''"
                    :error="fieldError('password')"
                />
                <p v-if="sageSettings?.has_password" class="mt-1 text-xs text-text-subtle">
                    {{ $t('A password is stored. Leave blank to keep it, or enter a new one to replace it.') }}
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <BaseInput
                        id="sageBookingDate"
                        v-model="sageForm.bookingDate"
                        type="date"
                        label="Query data from this booking date"
                        :error="fieldError('bookingDate')"
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('Is automatically adjusted to the last posting date of the data already imported after the data has been imported.') }}
                    </p>
                </div>
                <BaseInput
                    id="sageFetchTime"
                    v-model="sageForm.fetchTime"
                    type="time"
                    label="Query daily at"
                    :error="fieldError('fetchTime')"
                />
            </div>

            <ArtworkBaseToggle
                id="sageEnabled"
                v-model="sageForm.enabled"
                :label="$t('Interface enabled')"
                :description="$t('Only an enabled interface fetches bookings from Sage every day.')"
            />
            <p v-if="fieldError('enabled')" class="text-[11.5px] text-danger" role="alert">{{ fieldError('enabled') }}</p>

            <BaseCheckbox
                id="sageVerifySsl"
                v-model="sageForm.verify_ssl"
                :label="$t('Verify TLS certificate of the Sage server')"
                :description="$t('Recommended. Only disable for Sage servers with a self-signed certificate on an internal network.')"
            />

            <div class="flex flex-wrap items-center gap-3">
                <BaseUIButton
                    type="submit"
                    label="Save interface settings"
                    variant="primary"
                    icon="IconDeviceFloppy"
                    :processing="sageForm.processing"
                    :disabled="sageForm.processing || !sageForm.isDirty"
                />
                <span v-if="sageForm.isDirty" class="text-xs text-text-subtle">{{ $t('Unsaved changes') }}</span>
            </div>
        </form>

        <!-- Import -->
        <section class="mt-6 border-t border-border-subtle pt-5">
            <h3 class="font-lexend text-sm font-semibold text-text">{{ $t('Import') }}</h3>
            <p class="mt-0.5 max-w-3xl text-xs text-text-subtle">
                {{ $t('Import specific bookings by KTR (cost center), date range, or both. Existing data is overwritten with new data.') }}
            </p>
            <p v-if="!configured" class="mt-2 text-xs text-danger" role="alert">
                {{ $t('Please configure the Sage interface first.') }}
            </p>

            <form class="mt-3 flex flex-wrap items-end gap-3" novalidate @submit.prevent="importRange">
                <div class="w-44">
                    <BaseInput
                        id="specificDayImportKtr"
                        v-model="importForm.ktr"
                        label="KTR"
                        :placeholder="$t('e.g. R12364')"
                        :disabled="!configured"
                        :error="importForm.errors.ktr"
                    />
                </div>
                <div class="w-44">
                    <BaseInput
                        id="specificDayImportDateFrom"
                        v-model="importForm.specificDayFrom"
                        type="date"
                        label="From"
                        :disabled="!configured"
                        :error="importForm.errors.specificDayFrom"
                    />
                </div>
                <div class="w-44">
                    <BaseInput
                        id="specificDayImportDateTo"
                        v-model="importForm.specificDayTo"
                        type="date"
                        label="Until"
                        :disabled="!configured"
                        :error="importForm.errors.specificDayTo"
                    />
                </div>
                <BaseUIButton
                    type="submit"
                    label="Import selection"
                    variant="secondary"
                    icon="IconRefresh"
                    :processing="running === 'import-range'"
                    :disabled="!configured || running !== null || importRangeValues === null"
                />
            </form>

            <div class="mt-4 flex flex-wrap items-center gap-3">
                <BaseUIButton
                    label="Execute data retrieval from Sage again"
                    variant="secondary"
                    icon="IconRefresh"
                    :processing="running === 'import-all'"
                    :disabled="!configured || running !== null"
                    @click="importAll"
                />
            </div>
        </section>

        <!-- Buchungen löschen -->
        <section class="mt-6 border-t border-border-subtle pt-5">
            <h3 class="font-lexend text-sm font-semibold text-text">{{ $t('Delete bookings') }}</h3>
            <p class="mt-0.5 max-w-3xl text-xs text-text-subtle">
                {{ $t('Delete Sage booking data by KTR (cost center), date range, or both. Unassigned data is always deleted, optionally also assigned data can be removed.') }}
            </p>

            <form class="mt-3 flex flex-wrap items-end gap-3" novalidate @submit.prevent="askDeleteRange">
                <div class="w-44">
                    <BaseInput
                        id="deleteBookingDaysKtr"
                        v-model="deleteForm.ktr"
                        label="KTR"
                        :placeholder="$t('e.g. R12364')"
                        :error="deleteForm.errors.ktr"
                    />
                </div>
                <div class="w-44">
                    <BaseInput
                        id="deleteBookingDaysDateFrom"
                        v-model="deleteForm.dateFrom"
                        type="date"
                        label="From"
                        :error="deleteForm.errors.dateFrom"
                    />
                </div>
                <div class="w-44">
                    <BaseInput
                        id="deleteBookingDaysDateTo"
                        v-model="deleteForm.dateTo"
                        type="date"
                        label="Until"
                        :error="deleteForm.errors.dateTo"
                    />
                </div>
                <BaseUIButton
                    type="submit"
                    label="Delete bookings"
                    variant="danger"
                    icon="IconTrash"
                    :disabled="running !== null || deleteRangeValues === null"
                />
            </form>
            <div class="mt-3">
                <BaseCheckbox
                    id="deleteAssignedData"
                    v-model="deleteForm.deleteAssignedData"
                    :label="$t('Also delete already assigned records')"
                />
            </div>

            <div class="mt-4">
                <BaseUIButton
                    label="Delete all Sage data"
                    variant="danger"
                    icon="IconTrash"
                    :disabled="!configured || running !== null"
                    @click="confirming = 'delete-all'"
                />
            </div>
        </section>

        <!-- Protokoll -->
        <section class="mt-6 border-t border-border-subtle pt-5">
            <h3 class="font-lexend text-sm font-semibold text-text">{{ $t('Sage protocol') }}</h3>
            <p class="mt-0.5 max-w-3xl text-xs text-text-subtle">
                {{ $t('Log of imported and deleted Sage bookings') }}
            </p>
            <div class="mt-3">
                <BaseUIButton
                    label="Open protocol"
                    variant="secondary"
                    icon="IconHistory"
                    @click="showLogModal = true"
                />
            </div>
        </section>

        <!-- Spaltenreihenfolge -->
        <section class="mt-6 border-t border-border-subtle pt-5">
            <h3 class="font-lexend text-sm font-semibold text-text">{{ $t('Column Order') }}</h3>
            <p class="mt-0.5 max-w-3xl text-xs text-text-subtle">
                {{ $t("Configure the order of the first two columns in the budget. This sorting is only used when displaying columns. The first column is always considered the 'Debit account' and the second the 'Cost center'.") }}
            </p>
            <draggable
                v-model="columnOrder"
                tag="ul"
                class="mt-3 max-w-2xl divide-y divide-border-subtle border-y border-border-subtle"
                ghost-class="opacity-50"
                handle=".drag-handle"
                item-key="id"
                :disabled="savingColumnOrder"
                @change="saveColumnOrder"
            >
                <template #item="{element, index}">
                    <SettingsRow
                        :name="$t(element.display_text, [index === 0 ? $t('Debit account') : $t('Cost center')])"
                        :sortable="!savingColumnOrder"
                        :clickable="false"
                    />
                </template>
            </draggable>
        </section>

        <ConfirmDeleteModal
            v-if="confirming === 'delete-range'"
            :title="$t('Delete bookings')"
            :description="deleteRangeDescription"
            :loading="running === 'delete-range'"
            @delete="deleteRange"
            @closed="closeConfirmation"
        />
        <ConfirmDeleteModal
            v-if="confirming === 'delete-all'"
            :title="$t('Delete all Sage data')"
            :description="$t('Are you sure you want to delete all imported Sage data? All bookings, including those already assigned to budgets and their comments, will be permanently deleted. This cannot be undone.')"
            :loading="running === 'delete-all'"
            @delete="deleteAll"
            @closed="closeConfirmation"
        />
        <SageBookingLogModal v-if="showLogModal" @closed="showLogModal = false" />
    </SettingsCard>
</template>

<script setup>
import {computed, ref, watch} from 'vue'
import {router, useForm} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import draggable from 'vuedraggable'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import InterfaceStatus from '@/Pages/Interfaces/Components/InterfaceStatus.vue'
import SageBookingLogModal from '@/Pages/Interfaces/Sage/SageBookingLogModal.vue'
import {showAppToast, toastValidationErrors} from '@/Helper/appToast.js'
import {
    bookingRange,
    isSageConfigured,
    sageFormDefaults,
    sageFormErrors,
    sageStatus,
} from '@/Pages/ToolSettings/toolSettingsUx.js'

/**
 * Karte „Schnittstelle Sage“: Verbindung (Formular mit Speichern-Knopf), Import, Löschen,
 * Protokoll und Spaltenreihenfolge. Die Karte bleibt nach jeder Aktion offen; Erfolg und Fehler
 * meldet der Server und die Seite zeigt sie als Toast.
 */
defineOptions({name: 'SageApiSettings'})

const props = defineProps({
    /** null, solange Sage noch nie gespeichert wurde. Das Passwort kommt nie mit, nur has_password. */
    sageSettings: {type: Object, default: null},
    tableColumnOrder: {type: Array, default: () => []},
})

const emit = defineEmits(['dirty'])

const {t} = useI18n()

const configured = computed(() => isSageConfigured(props.sageSettings))
const status = computed(() => sageStatus(props.sageSettings))
const statusText = computed(() => ({
    active: t('Bookings are fetched from Sage every day.'),
    inactive: t('The connection is stored, but the daily query is switched off.'),
    not_set_up: t('Enter host, endpoint, user and password to set up the connection.'),
}[status.value]))

// --- Verbindung ---
const sageForm = useForm(sageFormDefaults(props.sageSettings))
const clientErrors = ref({})

watch(() => sageForm.isDirty, (dirty) => emit('dirty', dirty), {immediate: true})

function fieldError(field) {
    if (clientErrors.value[field]) return t(clientErrors.value[field])
    return sageForm.errors[field] ?? ''
}

function saveSettings() {
    if (sageForm.processing) return
    clientErrors.value = sageFormErrors(sageForm, props.sageSettings)
    if (Object.keys(clientErrors.value).length > 0) {
        showAppToast('error', t(Object.values(clientErrors.value)[0]))
        return
    }

    sageForm.post(route('tool.interfaces.sage.update'), {
        preserveScroll: true,
        preserveState: true,
        // Der gespeicherte Stand ist der neue Ausgangspunkt; das Passwortfeld wird wieder leer
        onSuccess: (page) => {
            sageForm.defaults(sageFormDefaults(page?.props?.sageSettings ?? props.sageSettings))
            sageForm.reset()
        },
        onError: (errors) => toastValidationErrors(errors, 'The setting could not be saved.'),
    })
}

// --- Import und Löschen ---
/** Laufende Aktion: 'import-all' | 'import-range' | 'delete-range' | 'delete-all' | null */
const running = ref(null)
/** Offene Rückfrage: 'delete-range' | 'delete-all' | null */
const confirming = ref(null)
const showLogModal = ref(false)

const importForm = useForm({ktr: '', specificDayFrom: null, specificDayTo: null})
const deleteForm = useForm({ktr: '', dateFrom: null, dateTo: null, deleteAssignedData: false})

const importRangeValues = computed(
    () => bookingRange(importForm.ktr, importForm.specificDayFrom, importForm.specificDayTo)
)
const deleteRangeValues = computed(() => bookingRange(deleteForm.ktr, deleteForm.dateFrom, deleteForm.dateTo))

const visitOptions = (action, extra = {}) => ({
    preserveScroll: true,
    preserveState: true,
    onStart: () => {
        running.value = action
    },
    onFinish: () => {
        running.value = null
    },
    ...extra,
})

function importAll() {
    if (!configured.value || running.value !== null) return
    router.post(route('tool.interfaces.sage.initialize'), {}, visitOptions('import-all'))
}

function importRange() {
    const range = importRangeValues.value
    if (!configured.value || running.value !== null || range === null) return
    importForm
        .transform(() => ({ktr: range.ktr, specificDayFrom: range.from, specificDayTo: range.to}))
        .post(route('tool.interfaces.sage.initializeSpecificDay'), visitOptions('import-range', {
            onError: (errors) => toastValidationErrors(errors, 'The action could not be completed. Please try again.'),
        }))
}

const deleteRangeDescription = computed(() => {
    const range = deleteRangeValues.value
    if (range === null) return ''
    const parts = []
    if (range.ktr) parts.push(t('KTR') + ' ' + range.ktr)
    if (range.from) parts.push(range.from === range.to ? formatDay(range.from) : formatDay(range.from) + ' ' + t('to') + ' ' + formatDay(range.to))
    const question = t('Delete the Sage bookings for {selection}?', {selection: parts.join(', ')})
    return question + ' ' + (deleteForm.deleteAssignedData
        ? t('Bookings already assigned to budgets are deleted as well. This cannot be undone.')
        : t('Only bookings that are not assigned to a budget are deleted. This cannot be undone.'))
})

/** 2026-12-31 → 31.12.2026 */
function formatDay(day) {
    const [year, month, date] = String(day).split('-')
    return date && month && year ? `${date}.${month}.${year}` : String(day)
}

function askDeleteRange() {
    if (running.value !== null || deleteRangeValues.value === null) return
    deleteForm.clearErrors()
    confirming.value = 'delete-range'
}

function closeConfirmation() {
    if (running.value !== null) return
    confirming.value = null
}

function deleteRange() {
    const range = deleteRangeValues.value
    if (running.value !== null || range === null) return
    deleteForm
        .transform((data) => ({
            ktr: range.ktr,
            dateFrom: range.from,
            dateTo: range.to,
            deleteAssignedData: data.deleteAssignedData === true,
        }))
        .post(route('tool.interfaces.sage.deleteBookingDays'), visitOptions('delete-range', {
            onSuccess: () => {
                confirming.value = null
            },
            onError: (errors) => {
                confirming.value = null
                toastValidationErrors(errors, 'The action could not be completed. Please try again.')
            },
        }))
}

function deleteAll() {
    if (!configured.value || running.value !== null) return
    router.delete(route('tool.interfaces.sage.delete'), visitOptions('delete-all', {
        onSuccess: () => {
            confirming.value = null
        },
    }))
}

// --- Spaltenreihenfolge ---
const columnOrder = ref([...props.tableColumnOrder])
const savingColumnOrder = ref(false)
watch(() => props.tableColumnOrder, (value) => {
    columnOrder.value = [...value]
})

function saveColumnOrder() {
    const previous = [...props.tableColumnOrder]
    let saved = false
    router.patch(route('project.budget.updateTableColumnOrders'), {
        tableColumnOrders: columnOrder.value.map((column) => column.id),
    }, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            savingColumnOrder.value = true
        },
        onSuccess: () => {
            saved = true
            showAppToast('success', t('Order saved'))
        },
        // Abgelehnt oder nicht angekommen: die Liste zeigt wieder die gespeicherte Reihenfolge
        onFinish: () => {
            savingColumnOrder.value = false
            if (!saved) {
                columnOrder.value = previous
            }
        },
    })
}
</script>
