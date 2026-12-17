<template>
    <ProjectSettingsHeader
        title="Artist residencies"
        description="Set the default values that are pre-filled when an artist residency is created."
    >
        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.project.artist-residencies"
            title="How does this area work?"
            :paragraphs="[
                'These are default values: they are pre-filled when you create a new artist residency and can be overwritten there.',
                'Changing a default does not affect existing residencies.',
                'This tab is only saved when you click the save button.',
            ]"
        />
        <ReadOnlyNotice v-if="!canEdit" class="mb-4" permission="Project settings" />

        <SettingsCard
            :title="$t('Default values for new artist residencies')"
            :description="$t('Settings for artist residencies such as default values for breakfast deductions.')"
        >
            <form id="artistResidencySettingsForm" class="max-w-xl space-y-5" novalidate @submit.prevent="save">
                <BaseInput
                    id="breakfast_deduction"
                    v-model="form.breakfast_deduction_per_day"
                    type="number"
                    :label="$t('Deduction per breakfast') + ' (' + $currencySymbol() + ')'"
                    without-translation
                    :step="0.01"
                    :min="0"
                    required
                    :error="form.errors.breakfast_deduction_per_day ?? ''"
                    :disabled="!canEdit"
                    @update:model-value="form.clearErrors('breakfast_deduction_per_day')"
                />

                <div>
                    <BaseInput
                        id="daily_allowance_default"
                        v-model="form.artist_residency_daily_allowance_default"
                        type="number"
                        :label="$t('Default daily allowance') + ' (' + $currencySymbol() + ')'"
                        without-translation
                        :step="0.01"
                        :min="0"
                        required
                        :error="form.errors.artist_residency_daily_allowance_default ?? ''"
                        :disabled="!canEdit"
                        @update:model-value="form.clearErrors('artist_residency_daily_allowance_default')"
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('Pre-filled into the daily allowance field when creating a new artist residency.') }}
                    </p>
                </div>

                <div>
                    <BaseCheckbox
                        id="artist_residency_do_not_save_default"
                        v-model="form.artist_residency_do_not_save_default"
                        :label="$t('“Do not save artist in database” checked by default')"
                        :disabled="!canEdit"
                    />
                    <p v-if="form.errors.artist_residency_do_not_save_default" class="mt-1 text-[11.5px] text-danger" role="alert">
                        {{ form.errors.artist_residency_do_not_save_default }}
                    </p>
                </div>

                <div>
                    <span class="block font-lexend text-xs font-medium text-text">
                        {{ $t('Name columns in the artist residency table') }}
                    </span>
                    <p class="mt-0.5 text-xs text-text-subtle">
                        {{ $t('Enable/disable and reorder which name columns are shown first (left to right).') }}
                    </p>
                    <ul class="mt-2 divide-y divide-border-subtle border-y border-border-subtle">
                        <li
                            v-for="(column, index) in form.artist_residency_name_columns"
                            :key="column.key"
                            class="flex items-center justify-between gap-3 px-2 py-2"
                        >
                            <BaseCheckbox
                                :id="'artist-residency-name-column-' + column.key"
                                v-model="column.enabled"
                                :label="$t(NAME_COLUMN_LABELS[column.key] ?? column.key)"
                                :disabled="!canEdit"
                            />
                            <div v-if="canEdit" class="flex shrink-0 items-center gap-0.5">
                                <SettingsRowAction
                                    icon="IconChevronUp"
                                    :label="$t('Move up')"
                                    :subject="$t(NAME_COLUMN_LABELS[column.key] ?? column.key)"
                                    :disabled="index === 0"
                                    @click="moveNameColumn(index, -1)"
                                />
                                <SettingsRowAction
                                    icon="IconChevronDown"
                                    :label="$t('Move down')"
                                    :subject="$t(NAME_COLUMN_LABELS[column.key] ?? column.key)"
                                    :disabled="index === form.artist_residency_name_columns.length - 1"
                                    @click="moveNameColumn(index, 1)"
                                />
                            </div>
                        </li>
                    </ul>
                    <p v-if="nameColumnsError" class="mt-1 text-[11.5px] text-danger" role="alert">{{ nameColumnsError }}</p>
                </div>

                <div>
                    <span class="block font-lexend text-xs font-medium text-text">
                        {{ $t('Address books for residencies') }}
                    </span>
                    <p class="mt-0.5 text-xs text-text-subtle">
                        {{ $t('Artists can always be assigned to a residency. Enable further address books here, for example for technicians. Their contact details are only shown at the residency and are maintained in the address book.') }}
                    </p>
                    <p v-if="artistResidencyContactTypes.length === 0" class="mt-2 text-xs text-text-subtle">
                        {{ $t('There are no further address books yet.') }}
                    </p>
                    <ul v-else class="mt-2 divide-y divide-border-subtle border-y border-border-subtle">
                        <li
                            v-for="contactType in artistResidencyContactTypes"
                            :key="contactType.id"
                            class="px-2 py-2"
                        >
                            <BaseCheckbox
                                :id="'artist-residency-contact-type-' + contactType.id"
                                :model-value="form.artist_residency_contact_type_ids.includes(contactType.id)"
                                :label="contactType.name"
                                :disabled="!canEdit"
                                @update:model-value="(checked) => toggleContactType(contactType.id, checked)"
                            />
                        </li>
                    </ul>
                    <p v-if="contactTypesError" class="mt-1 text-[11.5px] text-danger" role="alert">{{ contactTypesError }}</p>
                </div>

                <div v-if="canEdit" class="flex flex-wrap items-center justify-end gap-3 border-t border-border-subtle pt-4">
                    <span v-if="form.isDirty" class="mr-auto text-xs text-text-subtle" role="status">
                        {{ $t('Unsaved changes') }}
                    </span>
                    <BaseUIButton
                        variant="ghost"
                        hide-icon
                        label="Discard"
                        :disabled="!form.isDirty || form.processing"
                        @click="discard"
                    />
                    <BaseUIButton
                        type="submit"
                        form="artistResidencySettingsForm"
                        variant="primary"
                        icon="IconDeviceFloppy"
                        label="Save"
                        :processing="form.processing"
                        :disabled="!form.isDirty || form.processing"
                    />
                </div>
            </form>
        </SettingsCard>
    </ProjectSettingsHeader>
</template>

<script setup>
import {computed} from 'vue'
import {useForm, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ProjectSettingsHeader from '@/Pages/Settings/Components/ProjectSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import ReadOnlyNotice from '@/Artwork/Feedback/ReadOnlyNotice.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import {usePermission} from '@/Composeables/Permission.js'
import {useUnsavedChangesGuard} from '@/Composeables/useUnsavedChangesGuard.js'
import {toastValidationErrors} from '@/Helper/appToast.js'
import {firstErrorFor} from '@/Pages/Settings/ProjectSettingComponents/masterDataLists.js'
import {
    NAME_COLUMN_LABELS,
    invalidResidencyFields,
    moveItem,
    normalizeResidencySettings,
    residencyPayload,
    toggleId,
} from '@/Pages/Settings/ProjectSettingComponents/artistResidencySettings.js'

/**
 * Projekt-Einstellungen, Reiter „Künstler*innenaufenthalte“: ein Formular mit Speichern-Knopf.
 * Fehler des Servers stehen am Feld, ungespeicherte Änderungen halten den Seitenwechsel an.
 */
defineOptions({name: 'ArtistResidencySettings'})

const props = defineProps({
    breakfastDeductionPerDay: {type: Number, default: 5.60},
    artistResidencyDoNotSaveDefault: {type: Boolean, default: false},
    artistResidencyDailyAllowanceDefault: {type: Number, default: 0.00},
    artistResidencyNameColumns: {type: Array, default: () => []},
    /** Freischaltbare Kontaktarten: [{id, name, mirrored}] */
    artistResidencyContactTypes: {type: Array, default: () => []},
    artistResidencyContactTypeIds: {type: Array, default: () => []},
})

const {t} = useI18n()
const page = usePage()
const {can, hasAdminRole} = usePermission(page.props)
const canEdit = computed(() => hasAdminRole() || can('change project settings'))

const form = useForm(normalizeResidencySettings(props))

useUnsavedChangesGuard(() => form.isDirty)

const nameColumnsError = computed(() => firstErrorFor(form.errors, 'artist_residency_name_columns'))

const contactTypesError = computed(() => firstErrorFor(form.errors, 'artist_residency_contact_type_ids'))

function toggleContactType(id, checked) {
    form.artist_residency_contact_type_ids = toggleId(form.artist_residency_contact_type_ids, id, checked === true)
}

function moveNameColumn(index, direction) {
    form.artist_residency_name_columns = moveItem(form.artist_residency_name_columns, index, direction)
}

function save() {
    if (form.processing) return
    form.clearErrors()
    const invalidFields = invalidResidencyFields(form.data())
    if (invalidFields.length > 0) {
        invalidFields.forEach((field) => form.setError(field, t('Please enter an amount of 0 or more.')))
        return
    }

    form
        .transform((data) => residencyPayload(data))
        .patch(route('project_settings.artist_residency.update'), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                // Gespeicherter Stand wird zur neuen Ausgangslage (isDirty wieder false)
                form.defaults(normalizeResidencySettings(page.props))
                form.reset()
            },
            onError: (errors) => toastValidationErrors(errors),
        })
}

function discard() {
    form.reset()
    form.clearErrors()
}
</script>
