<template>
    <SettingsCard
        :title="$t('Craft functions')"
        :description="$t('Craft functions define the staffing rows of a shift: for each function you specify how many people are needed.')"
        :count="localQualifications.length"
    >
        <template v-if="canManage" #actions>
            <BaseUIButton variant="primary" icon="IconCirclePlus" label="New qualification" @click="openModal('create')" />
        </template>

        <SettingsGuideBanner
            variant="inline"
            storage-key="settings-guide.shift.general.craft-functions"
            title="Craft functions vs. global qualifications"
            class="mb-4"
            :paragraphs="[
                'Craft functions define the staffing rows of a shift: for each function you specify how many people are needed (e.g. 2 technicians, 1 stage manager).',
                'Global qualifications, on the other hand, are cross-craft attributes of people (e.g. driving licence, first aider) and do not create any demand of their own.'
            ]"
        />

        <draggable
            v-if="localQualifications.length > 0"
            v-model="localQualifications"
            item-key="id"
            handle=".drag-handle"
            ghost-class="opacity-50"
            tag="ul"
            class="divide-y divide-border-subtle border-y border-border-subtle"
            :disabled="!canEdit || reordering"
            @end="persistOrder"
        >
            <template #item="{ element: qualification }">
                <SettingsRow
                    :name="qualification.name"
                    :icon="qualification.icon ?? ''"
                    :sortable="canEdit ? true : null"
                    :clickable="canManage"
                    @open="openModal('edit', qualification)"
                >
                    <template v-if="qualification.available" #chips>
                        <BaseChip variant="success">{{ $t('Considered for new shifts') }}</BaseChip>
                    </template>
                    <template #meta>
                        <span>{{ usageText(qualification) }}</span>
                    </template>
                    <template v-if="canManage" #actions>
                        <SettingsRowAction
                            icon="IconEdit"
                            :label="$t('Edit')"
                            :subject="qualification.name"
                            @click="openModal('edit', qualification)"
                        />
                        <SettingsRowAction
                            icon="IconTrash"
                            :label="$t('Delete')"
                            :subject="qualification.name"
                            danger
                            :disabled="qualification.id === DEFAULT_FUNCTION_ID"
                            :disabled-hint="$t('The default function cannot be deleted.')"
                            @click="deleting = qualification"
                        />
                    </template>
                </SettingsRow>
            </template>
        </draggable>

        <SettingsListEmpty
            v-else
            :text="$t('No qualifications have been created yet.')"
            :action-label="canManage ? 'New qualification' : ''"
            @action="openModal('create')"
        />

        <p v-if="canEdit && !canManage" class="mt-3 text-xs text-text-subtle">
            {{ $t('Only administrators can create, edit and delete craft functions. You can change the order.') }}
        </p>

        <ShiftQualificationModal
            v-if="modal"
            :key="modal.shiftQualification?.id ?? 'new'"
            :show="true"
            :mode="modal.mode"
            :shift-qualification="modal.shiftQualification"
            @close="modal = null"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete qualification')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteQualification"
            @closed="deleting = null"
        />
    </SettingsCard>
</template>

<script setup>
import {computed, ref, watch} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import draggable from 'vuedraggable'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import ShiftQualificationModal from '@/Layouts/Components/ShiftQualificationModal.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {showAppToast} from '@/Helper/appToast.js'
import {idsInOrder, orderChanged} from '@/Pages/Settings/ShiftSettingsComponents/shiftSettingsLists.js'

/**
 * Gewerks-Funktionen: sortierbare Zeilenliste. Anlegen, Bearbeiten und Löschen erlaubt der Server
 * nur Admins (ShiftQualificationPolicy), die Reihenfolge darf ändern, wer den Bereich bearbeiten darf.
 */
defineOptions({name: 'CraftFunctionsCard'})

const props = defineProps({
    /** Funktionen in ihrer Reihenfolge, je Funktion mit shifts_qualifications_count */
    shiftQualifications: {type: Array, default: () => []},
    /** Bereichsrecht „Bearbeiten“: Reihenfolge ändern */
    canEdit: {type: Boolean, default: false},
    /** Admin: Anlegen, Bearbeiten, Löschen */
    canManage: {type: Boolean, default: false},
})

/** Standard-Funktion: nimmt beim Löschen einer Funktion deren Schichtplätze auf */
const DEFAULT_FUNCTION_ID = 1

const {t} = useI18n()

const localQualifications = ref([...props.shiftQualifications])
watch(() => props.shiftQualifications, (value) => {
    localQualifications.value = [...(value ?? [])]
})

function usageText(qualification) {
    const count = qualification.shifts_qualifications_count ?? 0

    return count > 0 ? t('Used in {count} shifts', {count}, count) : t('Not used in any shift yet')
}

// --- Reihenfolge ------------------------------------------------------------------------------
const reordering = ref(false)

function persistOrder() {
    if (!orderChanged(props.shiftQualifications, localQualifications.value)) return
    router.post(route('shift-qualifications.reorder'), {ids: idsInOrder(localQualifications.value)}, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            reordering.value = true
        },
        onError: () => {
            localQualifications.value = [...props.shiftQualifications]
            showAppToast('error', t('The order could not be saved.'))
        },
        onFinish: (visit) => {
            reordering.value = false
            if (!visit.completed) localQualifications.value = [...props.shiftQualifications]
        },
    })
}

// --- Anlegen, Bearbeiten, Löschen -------------------------------------------------------------
const modal = ref(null)

function openModal(mode, shiftQualification = null) {
    modal.value = {mode, shiftQualification}
}

const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const count = deleting.value.shifts_qualifications_count ?? 0
    const text = t('The function “{name}” is deleted permanently.', {name: deleting.value.name})
    if (count === 0) {
        return text + ' ' + t('No shift uses it.')
    }

    return text + ' ' + t(
        'Its staffing rows in {count} shifts are transferred to the default function together with the assigned people.',
        {count},
        count
    )
})

function deleteQualification() {
    if (!deleting.value || deletingInProgress.value) return
    // Erfolg und Fehler meldet der Server als Flash
    router.delete(route('shift-qualifications.destroy', {shift_qualification: deleting.value.id}), {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            deletingInProgress.value = true
        },
        onFinish: () => {
            deletingInProgress.value = false
            deleting.value = null
        },
    })
}
</script>
