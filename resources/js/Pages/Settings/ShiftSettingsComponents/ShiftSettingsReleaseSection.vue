<template>
    <div class="space-y-4">
        <SettingsCard
            :title="$t('Duty roster release workflow')"
            :description="$t('Activates a two-stage approval process for schedules.If activated, authorized persons can send time periods (e.g. entire calendar weeks) to selected users for approval. They receive a notification and can approve or reject the schedule. If deactivated, authorized persons can approve schedules directly, without an additional approval process.')"
        >
            <ArtworkBaseToggle
                id="shift_commit_workflow"
                :model-value="workflowEnabled"
                :label="$t('Use the release workflow')"
                :description="workflowHint"
                :disabled="workflowSwitchDisabled"
                @update:model-value="saveWorkflow"
            />
            <p v-if="!canEdit" class="mt-2 text-xs text-text-subtle">{{ $t('You have read access only') }}</p>

            <div class="mt-5 border-t border-border-subtle pt-4">
                <h3 class="font-lexend text-sm font-semibold text-text">
                    {{ $t('Approvers') }}
                    <span class="ml-1 text-xs font-normal tabular-nums text-text-subtle">{{ workflowUsers.length }}</span>
                </h3>
                <div v-if="canEdit" class="mt-2 max-w-md">
                    <UserSearch
                        :label="$t('Select users who can confirm the shift commit requests')"
                        :disabled="addingUser"
                        @user-selected="addWorkflowUser"
                    />
                </div>
                <ul
                    v-if="workflowUsers.length > 0"
                    class="mt-3 divide-y divide-border-subtle border-y border-border-subtle"
                >
                    <SettingsRow
                        v-for="workflowUser in workflowUsers"
                        :key="workflowUser.id"
                        :name="workflowUser.user?.full_name ?? ''"
                        :clickable="false"
                    >
                        <template #leading>
                            <img
                                class="size-8 shrink-0 rounded-full object-cover"
                                :src="workflowUser.user?.profile_photo_url"
                                alt=""
                            />
                        </template>
                        <template v-if="canEdit" #actions>
                            <SettingsRowAction
                                icon="IconTrash"
                                :label="$t('Remove')"
                                :subject="workflowUser.user?.full_name ?? ''"
                                danger
                                @click="removing = workflowUser"
                            />
                        </template>
                    </SettingsRow>
                </ul>
                <SettingsListEmpty v-else class="mt-3" :text="$t('No approvers have been added yet.')" />
            </div>
        </SettingsCard>

        <ShiftSettingToggleCard
            id="shift_confirmation_enabled"
            :title="$t('Shift confirmation by employees')"
            :description="$t('Scheduled users with the permission “Accept or decline shifts” can accept or decline their shifts in their own operational plan, including provisional shifts that are not committed yet. Planners can record the response on behalf of these users. Freelancers and service providers do not take part.')"
            :toggle-label="$t('Employees confirm their shifts')"
            :model-value="confirmationEnabled"
            :read-only="!canEdit"
            :disabled="savingField === 'shift_confirmation_enabled'"
            @update:model-value="saveConfirmation('shift_confirmation_enabled', $event)"
        >
            <div v-if="confirmationEnabled" class="mt-4 border-t border-border-subtle pt-4">
                <ArtworkBaseToggle
                    id="shift_confirmation_in_history"
                    :model-value="confirmationInHistory"
                    :label="$t('Show confirmations in shift history')"
                    :description="$t('Accepted and declined shifts additionally appear as their own category in the shift history. Responses are always recorded; this only controls their visibility in the history.')"
                    :disabled="!canEdit || savingField === 'shift_confirmation_in_history'"
                    @update:model-value="saveConfirmation('shift_confirmation_in_history', $event)"
                />
            </div>
        </ShiftSettingToggleCard>

        <ShiftSettingToggleCard
            id="short_notice_marking_enabled"
            :title="$t('Mark short-notice changes')"
            :description="$t('If activated, changes to binding shifts made after the cut-off time on the day before the shift are marked as short notice in the change overview, and a reason can be recorded. Useful for houses with announcement deadlines, for example under NV Bühne. If deactivated, nothing is marked and the change overview stays as it is.')"
            :toggle-label="$t('Mark short-notice changes')"
            :model-value="shortNoticeEnabled"
            :read-only="!canEdit"
            :disabled="savingField === 'short_notice_marking_enabled'"
            @update:model-value="saveShortNoticeEnabled"
        >
            <form
                v-if="shortNoticeEnabled"
                id="shortNoticeForm"
                class="mt-4 flex max-w-xl flex-wrap items-end gap-3 border-t border-border-subtle pt-4"
                novalidate
                @submit.prevent="saveCutoff"
            >
                <div class="w-56">
                    <BaseInput
                        id="short_notice_cutoff_time"
                        v-model="cutoffForm.short_notice_cutoff_time"
                        type="time"
                        label="Cut-off time on the day before"
                        required
                        :disabled="!canEdit"
                        :error="cutoffForm.errors.short_notice_cutoff_time ?? ''"
                        @update:model-value="cutoffForm.clearErrors('short_notice_cutoff_time')"
                    />
                </div>
                <BaseUIButton
                    v-if="canEdit"
                    type="submit"
                    form="shortNoticeForm"
                    variant="primary"
                    icon="IconDeviceFloppy"
                    label="Save"
                    :processing="cutoffForm.processing"
                    :disabled="!cutoffForm.isDirty || cutoffForm.processing || !cutoffForm.short_notice_cutoff_time"
                />
                <span v-if="canEdit && cutoffForm.isDirty" class="pb-2 text-xs text-text-subtle" role="status">
                    {{ $t('Unsaved changes') }}
                </span>
            </form>
        </ShiftSettingToggleCard>

        <ConfirmDeleteModal
            v-if="removing"
            :title="$t('Remove approver')"
            :description="removeDescription"
            :button="$t('Remove')"
            :loading="removingInProgress"
            @delete="removeWorkflowUser"
            @closed="removing = null"
        />
    </div>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router, useForm} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import UserSearch from '@/Components/SearchBars/UserSearch.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import ShiftSettingToggleCard from '@/Pages/Settings/ShiftSettingsComponents/ShiftSettingToggleCard.vue'
import {useUnsavedChangesGuard} from '@/Composeables/useUnsavedChangesGuard.js'
import {useInstantSave} from '@/Composeables/useShiftSettingsFeedback.js'
import {showAppToast} from '@/Helper/appToast.js'

/**
 * Unterreiter „Freigabe & Bestätigung“: Freigabe-Workflow mit freigabeberechtigten Personen,
 * Schichtbestätigung durch Mitarbeitende und Kennzeichnung kurzfristiger Änderungen.
 */
defineOptions({name: 'ShiftSettingsReleaseSection'})

const props = defineProps({
    shiftSettings: {type: Object, required: true},
    /** Schalter des Freigabe-Workflows (GeneralSettings) */
    workflowActive: {type: Boolean, default: false},
    /** [{id, user: {id, full_name, profile_photo_url}}] */
    shiftCommitWorkflowUsers: {type: Array, default: () => []},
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

// --- Freigabe-Workflow -------------------------------------------------------------------------
const workflowEnabled = ref(Boolean(props.workflowActive))
const workflowUsers = computed(() => props.shiftCommitWorkflowUsers ?? [])
const hasWorkflowUsers = computed(() => workflowUsers.value.length > 0)

// Einschalten nur mit freigabeberechtigter Person (der Server lehnt sonst mit 422 ab),
// Ausschalten bleibt immer möglich
const workflowSwitchDisabled = computed(() => !props.canEdit
    || savingField.value === 'shift_commit_workflow'
    || (!workflowEnabled.value && !hasWorkflowUsers.value))

const workflowHint = computed(() => {
    if (!workflowEnabled.value && !hasWorkflowUsers.value) {
        return t('Add at least one approver before enabling the workflow.')
    }
    if (workflowEnabled.value && !hasWorkflowUsers.value) {
        return t('The workflow is active. Without an approver, requests will go nowhere.')
    }

    return ''
})

function saveWorkflow(value) {
    savingField.value = 'shift_commit_workflow'
    saveInstantly({
        state: workflowEnabled,
        value,
        url: route('shift.settings.update.shift-commit-workflow'),
        payload: {shift_commit_workflow: value},
        saving,
    })
}

const addingUser = ref(false)

function addWorkflowUser(user) {
    if (addingUser.value || workflowUsers.value.some((workflowUser) => workflowUser.user?.id === user.id)) {
        return
    }
    // Der Server hängt die übergebenen Personen an: immer nur diese eine senden
    router.patch(route('shift.settings.update.shift-commit-workflow-users'), {users: [user.id]}, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            addingUser.value = true
        },
        onSuccess: () => showAppToast('success', t('Approver added')),
        onError: () => showAppToast('error', t('Failed to save')),
        onFinish: () => {
            addingUser.value = false
        },
    })
}

const removing = ref(null)
const removingInProgress = ref(false)

const removeDescription = computed(() => {
    if (!removing.value) return ''
    const text = t('“{name}” can no longer approve shift plans.', {name: removing.value.user?.full_name ?? ''})
    if (workflowEnabled.value && workflowUsers.value.length === 1) {
        return text + ' ' + t('The workflow is active. Without an approver, requests will go nowhere.')
    }

    return text
})

function removeWorkflowUser() {
    if (!removing.value || removingInProgress.value) return
    router.delete(route('shift.settings.remove.shift-commit-workflow-user', removing.value.id), {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            removingInProgress.value = true
        },
        onSuccess: () => showAppToast('success', t('Approver removed')),
        onFinish: () => {
            removingInProgress.value = false
            removing.value = null
        },
    })
}

// --- Schichtbestätigung ------------------------------------------------------------------------
const confirmationEnabled = ref(Boolean(props.shiftSettings.shift_confirmation_enabled))
const confirmationInHistory = ref(Boolean(props.shiftSettings.shift_confirmation_in_history))

// Die Route erwartet immer beide Werte
function saveConfirmation(field, value) {
    const state = field === 'shift_confirmation_enabled' ? confirmationEnabled : confirmationInHistory
    savingField.value = field
    saveInstantly({
        state,
        value,
        url: route('shift.settings.update.shift-confirmation'),
        payload: {
            shift_confirmation_enabled: confirmationEnabled.value,
            shift_confirmation_in_history: confirmationInHistory.value,
            [field]: value,
        },
        saving,
    })
}

// --- Kurzfristige Änderungen: Schalter sofort, Stichzeit mit Speichern-Knopf -------------------
const DEFAULT_CUTOFF = '14:00'
const savedCutoff = () => String(props.shiftSettings.short_notice_cutoff_time ?? DEFAULT_CUTOFF).substring(0, 5)

const shortNoticeEnabled = ref(Boolean(props.shiftSettings.short_notice_marking_enabled))
const cutoffForm = useForm({short_notice_cutoff_time: savedCutoff()})

useUnsavedChangesGuard(() => cutoffForm.isDirty)

function saveShortNoticeEnabled(value) {
    savingField.value = 'short_notice_marking_enabled'
    saveInstantly({
        state: shortNoticeEnabled,
        value,
        url: route('shift.settings.update.short-notice-marking'),
        // Der Schalter speichert die zuletzt gespeicherte Stichzeit mit, nicht eine ungespeicherte Eingabe
        payload: {short_notice_marking_enabled: value, short_notice_cutoff_time: savedCutoff() || DEFAULT_CUTOFF},
        saving,
    })
}

function saveCutoff() {
    if (!cutoffForm.isDirty || cutoffForm.processing || !cutoffForm.short_notice_cutoff_time) return
    cutoffForm
        .transform((data) => ({...data, short_notice_marking_enabled: shortNoticeEnabled.value}))
        .patch(route('shift.settings.update.short-notice-marking'), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                cutoffForm.defaults()
                showAppToast('success', t('Setting saved'))
            },
        })
}
</script>
