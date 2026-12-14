<template>
    <ArtworkBaseModal
        title="Import holidays"
        :description="preview
            ? 'Check what the import changes before you start it.'
            : 'Fetch public holidays and school vacations for your regions via the interface. The selection is remembered for the next import.'"
        modal-size="sm:max-w-2xl"
        @close="close"
    >
        <!-- Schritt 1: Auswahl -->
        <div v-if="!preview" class="space-y-5">
            <SettingsSegmented
                v-if="countries.length > 1"
                v-model="country"
                :label="$t('Country')"
                :options="countries.map((entry) => ({value: entry.code, label: $t(entry.name)}))"
                :disabled="loading"
            />

            <div class="space-y-3">
                <div class="flex items-end gap-4">
                    <div class="min-w-0 flex-1">
                        <ArtworkBaseListbox
                            v-model="selectedSubdivisions"
                            :items="countrySubdivisions"
                            by="id"
                            :option-label="optionLabel"
                            label="Regions"
                            placeholder="Select regions"
                            :empty-text="$t('No regions are available for this country.')"
                            :disabled="loading"
                            multiple
                        />
                    </div>
                    <div class="shrink-0">
                        <ColorPickerComponent :color="color" @update-color="color = $event" />
                    </div>
                </div>
                <div v-if="selectedSubdivisions.length > 0" class="flex flex-wrap items-center gap-2">
                    <BaseChip v-for="subdivision in selectedSubdivisions" :key="subdivision.id">
                        {{ optionLabel(subdivision) }}
                        <button
                            type="button"
                            class="-mr-1 inline-flex size-4 cursor-pointer items-center justify-center rounded-full text-text-subtle transition-colors duration-150 hover:text-danger motion-reduce:transition-none"
                            :aria-label="$t('Remove') + ': ' + subdivision.name"
                            :disabled="loading"
                            @click="removeSubdivision(subdivision.id)"
                        >
                            <PropertyIcon name="IconX" class="size-3" stroke-width="2" aria-hidden="true" />
                        </button>
                    </BaseChip>
                </div>
                <p class="text-xs text-text-subtle">
                    {{ $t('The color is used for all imported entries in the calendar.') }}
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 border-t border-border-subtle pt-5 md:grid-cols-2">
                <BaseCheckbox
                    id="import-public-holidays"
                    v-model="publicHolidays"
                    :label="$t('Holidays')"
                    :description="$t('Statutory public holidays of the selected regions. They are marked as special days.')"
                    :disabled="loading"
                />
                <BaseCheckbox
                    id="import-school-holidays"
                    v-model="schoolHolidays"
                    :label="$t('School vacations')"
                    :description="$t('School vacations of the selected regions. They are not special days.')"
                    :disabled="loading"
                />
            </div>

            <p class="text-xs text-text-subtle">
                {{ $t('The import covers the current year and the two following years. Entries you created yourself are never changed.') }}
            </p>
        </div>

        <!-- Schritt 2: Rückfrage mit den Zahlen aus der Vorschau -->
        <div v-else class="space-y-4">
            <ul class="divide-y divide-border-subtle rounded-md border border-border-subtle" data-import-preview>
                <li class="flex items-start gap-3 px-3 py-2.5">
                    <span class="w-10 shrink-0 text-right font-lexend text-sm font-semibold tabular-nums text-text">{{ preview.created }}</span>
                    <span class="text-sm text-text">{{ $t('new entries are created', {count: preview.created}, preview.created) }}</span>
                </li>
                <li class="flex items-start gap-3 px-3 py-2.5">
                    <span class="w-10 shrink-0 text-right font-lexend text-sm font-semibold tabular-nums text-text">{{ preview.updated }}</span>
                    <span class="text-sm text-text">
                        {{ $t('existing entries are updated', {count: preview.updated}, preview.updated) }}
                        <span class="block text-xs text-text-subtle">{{ $t('Their special day ticks are kept.') }}</span>
                    </span>
                </li>
                <li class="flex items-start gap-3 px-3 py-2.5">
                    <span
                        class="w-10 shrink-0 text-right font-lexend text-sm font-semibold tabular-nums"
                        :class="preview.removed > 0 ? 'text-danger' : 'text-text'"
                    >{{ preview.removed }}</span>
                    <span class="text-sm text-text">
                        {{ $t('imported entries are removed', {count: preview.removed}, preview.removed) }}
                        <span class="block text-xs text-text-subtle">
                            {{ $t('These are entries the interface no longer returns for your selection.') }}
                        </span>
                    </span>
                </li>
            </ul>
            <p v-if="nothingToDo" class="text-sm text-text-subtle">
                {{ $t('The interface returned no entries for this selection.') }}
            </p>
        </div>

        <template #footer>
            <p v-if="!preview && blockedReason" class="mr-auto text-xs text-text-subtle" role="status">
                {{ $t(blockedReason) }}
            </p>
            <BaseUIButton
                v-if="!preview"
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="loading"
                @click="close"
            />
            <BaseUIButton
                v-else
                label="Back"
                variant="secondary"
                icon="IconArrowLeft"
                :disabled="loading"
                @click="preview = null"
            />
            <BaseUIButton
                v-if="!preview"
                label="Check import"
                variant="primary"
                icon="IconListSearch"
                :disabled="blockedReason !== null || loading"
                :processing="loading"
                @click="loadPreview"
            />
            <BaseUIButton
                v-else
                label="Import now"
                variant="primary"
                icon="IconDownload"
                :disabled="loading"
                :processing="loading"
                @click="runImport"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed, ref} from 'vue'
import axios from 'axios'
import {useI18n} from 'vue-i18n'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import SettingsSegmented from '@/Artwork/Settings/SettingsSegmented.vue'
import ColorPickerComponent from '@/Components/Globale/ColorPickerComponent.vue'
import {failedRequestMessage, showAppToast} from '@/Helper/appToast.js'
import {
    countriesOf,
    defaultCountry,
    importBlockedReason,
    subdivisionLabel,
    subdivisionsOfCountry,
} from '../holidaySettings.js'

/**
 * Import über die Feiertags-Schnittstelle in zwei Schritten: Auswahl, dann Rückfrage mit den
 * Zahlen der Vorschau (neu, aktualisiert, entfernt).
 */
defineOptions({name: 'ImportHolidaysModal'})

const props = defineProps({
    subdivisions: {type: Array, required: true},
    /** Gespeicherte Auswahl des letzten Imports: {subdivisions: number[], public_holidays, school_holidays} */
    settings: {type: Object, default: () => ({})},
    /** Land der Instanz (ISO-Code) als Vorauswahl ohne gespeicherte Regionen */
    instanceCountry: {type: String, default: null},
    /** Farbe der bisher importierten Einträge */
    initialColor: {type: String, default: null},
})

// imported({created, updated, removed}) nach erfolgreichem Import
const emit = defineEmits(['close', 'imported'])

const {t} = useI18n()
const savedIds = (props.settings?.subdivisions ?? []).map(Number)

const countries = computed(() => countriesOf(props.subdivisions))
const country = ref(defaultCountry(props.subdivisions, savedIds, props.instanceCountry))
const selectedSubdivisions = ref(props.subdivisions.filter((subdivision) => savedIds.includes(subdivision.id)))
const publicHolidays = ref(savedIds.length > 0 ? Boolean(props.settings?.public_holidays) : true)
const schoolHolidays = ref(Boolean(props.settings?.school_holidays))
const color = ref(props.initialColor || '#1c77d7')

const loading = ref(false)
const preview = ref(null)

const countrySubdivisions = computed(() => subdivisionsOfCountry(props.subdivisions, country.value))
const optionLabel = (subdivision) => subdivisionLabel(subdivision, countries.value.length > 1)
const blockedReason = computed(() => importBlockedReason({
    selectedSubdivisions: selectedSubdivisions.value,
    publicHolidays: publicHolidays.value,
    schoolHolidays: schoolHolidays.value,
}))
const nothingToDo = computed(() => preview.value !== null
    && preview.value.created + preview.value.updated + preview.value.removed === 0)

function payload() {
    return {
        selectedSubdivisions: selectedSubdivisions.value.map(({id, code}) => ({id, code})),
        public_holidays: publicHolidays.value,
        school_holidays: schoolHolidays.value,
        color: color.value,
    }
}

function removeSubdivision(id) {
    selectedSubdivisions.value = selectedSubdivisions.value.filter((subdivision) => subdivision.id !== id)
}

function close() {
    if (!loading.value) {
        emit('close')
    }
}

async function loadPreview() {
    if (blockedReason.value !== null || loading.value) return

    loading.value = true
    try {
        const {data} = await axios.post(route('holiday.api.preview'), payload(), {skipErrorToast: true})
        preview.value = {
            created: Number(data?.created ?? 0),
            updated: Number(data?.updated ?? 0),
            removed: Number(data?.removed ?? 0),
        }
    } catch (error) {
        showAppToast('error', failedRequestMessage(error, 'The import could not be checked. Please try again.'))
    } finally {
        loading.value = false
    }
}

async function runImport() {
    if (preview.value === null || loading.value) return

    loading.value = true
    try {
        const {data} = await axios.post(route('holiday.api.call'), payload(), {skipErrorToast: true})
        showAppToast('success', t('Import finished: {created} new, {updated} updated, {removed} removed.', {
            created: Number(data?.created ?? 0),
            updated: Number(data?.updated ?? 0),
            removed: Number(data?.removed ?? 0),
        }))
        emit('imported', data)
    } catch (error) {
        showAppToast('error', failedRequestMessage(error, 'The import failed. Nothing was changed.'))
    } finally {
        loading.value = false
    }
}
</script>
