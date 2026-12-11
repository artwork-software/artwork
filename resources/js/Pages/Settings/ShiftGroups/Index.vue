<template>
    <ShiftSettingsHeader title="shift groups" description="Manage shift groups used to categorize shifts.">
        <template #actions>
            <BaseUIButton
                v-if="canEditGroups"
                variant="primary"
                icon="IconCirclePlus"
                label="New shift group"
                @click="editing = {shiftGroup: null}"
            />
        </template>

        <SettingsGuideBanner
            storage-key="settings-guide.shift.shift-groups"
            title="How shift groups work"
            class="mb-4"
            :paragraphs="[
                'Shift groups categorize shifts and are the prerequisite for the rule type \'Rest time between shift groups\' in the \'Shift warnings – rules\' tab — without maintained groups this rule cannot take effect.',
                'The warning switch additionally reports when a person is assigned to shifts of more than one group on the same day.'
            ]"
        />

        <div class="space-y-4">
            <SettingsCard
                :title="$t('Waring on multiple shift assignments')"
                :description="$t('This switch applies to the whole instance and is saved immediately.')"
            >
                <ArtworkBaseToggle
                    id="warn_multiple_assignments"
                    :model-value="warnMultipleAssignments"
                    :label="$t('Warning if person is assigned to more than one shift group on one day')"
                    :disabled="!canEditGroups || savingWarning"
                    @update:model-value="saveWarning"
                />
                <p v-if="!canEditGroups" class="mt-2 text-xs text-text-subtle">{{ $t('You have read access only') }}</p>
            </SettingsCard>

            <SettingsCard
                :title="$t('shift groups')"
                :description="$t('Shift groups categorise shifts, e.g. for filtering and evaluations.')"
                :count="sortedGroups.length"
            >
                <ul
                    v-if="sortedGroups.length > 0"
                    class="divide-y divide-border-subtle border-y border-border-subtle"
                >
                    <SettingsRow
                        v-for="shiftGroup in sortedGroups"
                        :key="shiftGroup.id"
                        :name="shiftGroup.name"
                        :clickable="canEditGroups"
                        @open="editing = {shiftGroup}"
                    >
                        <template #leading>
                            <span
                                class="flex size-8 shrink-0 items-center justify-center rounded-md border"
                                :style="iconStyle(shiftGroup)"
                            >
                                <PropertyIcon :name="shiftGroup.icon ?? 'IconStack2'" class="size-4.5" aria-hidden="true" />
                            </span>
                        </template>
                        <template #meta>
                            <span>{{ usageText(shiftGroup) }}</span>
                        </template>
                        <template v-if="canEditGroups" #actions>
                            <SettingsRowAction
                                icon="IconEdit"
                                :label="$t('Edit')"
                                :subject="shiftGroup.name"
                                @click="editing = {shiftGroup}"
                            />
                            <SettingsRowAction
                                icon="IconTrash"
                                :label="$t('Delete')"
                                :subject="shiftGroup.name"
                                danger
                                @click="deleting = shiftGroup"
                            />
                        </template>
                    </SettingsRow>
                </ul>

                <SettingsListEmpty
                    v-else
                    :text="$t('No shift groups found.')"
                    :action-label="canEditGroups ? 'New shift group' : ''"
                    @action="editing = {shiftGroup: null}"
                />
            </SettingsCard>
        </div>

        <CreateOrUpdateShiftGroupModal
            v-if="editing"
            :key="editing.shiftGroup?.id ?? 'new'"
            v-bind="editing.shiftGroup ? {shiftGroup: editing.shiftGroup} : {}"
            :other-names="namesExcept(shiftGroups, editing.shiftGroup?.id ?? null)"
            @close="editing = null"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete Shift Group')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteShiftGroup"
            @closed="deleting = null"
        />
    </ShiftSettingsHeader>
</template>

<script setup>
import {computed, ref, watch} from 'vue'
import {router, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ShiftSettingsHeader from '@/Pages/Settings/Components/ShiftSettingsHeader.vue'
import CreateOrUpdateShiftGroupModal from '@/Pages/Settings/ShiftGroups/Components/CreateOrUpdateShiftGroupModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {useShiftSettingsAccess} from '@/Composeables/useShiftSettingsAccess.js'
import {useInstantSave} from '@/Composeables/useShiftSettingsFeedback.js'
import {showAppToast} from '@/Helper/appToast.js'
import {namesExcept, sortByName} from '@/Artwork/Settings/settingsList.js'

defineOptions({name: 'ShiftGroupsIndex'})

const props = defineProps({
    /** Schichtgruppen, je Gruppe mit shifts_count */
    shiftGroups: {type: Array, default: () => []},
})

const {t} = useI18n()
const page = usePage()
const {canEdit} = useShiftSettingsAccess()
const {saveInstantly} = useInstantSave()

// Anlegen, Bearbeiten, Löschen und der Warnschalter hängen am selben Bereichsrecht wie die Routen
const canEditGroups = computed(() => canEdit('shift_groups'))

const sortedGroups = computed(() => sortByName(props.shiftGroups ?? []))

const FALLBACK_COLOR = '#9E1C60'

function iconStyle(shiftGroup) {
    const color = shiftGroup.color ?? FALLBACK_COLOR

    return {backgroundColor: color + '20', borderColor: color + '70', color}
}

function usageText(shiftGroup) {
    const count = shiftGroup.shifts_count ?? 0

    return count > 0 ? t('Used in {count} shifts', {count}, count) : t('Not used in any shift yet')
}

// --- Warnschalter: speichert sofort, bei Fehler zurück auf den vorherigen Stand ----------------
const warnMultipleAssignments = ref(Boolean(page.props.warn_multiple_assignments))
const savingWarning = ref(false)
watch(() => page.props.warn_multiple_assignments, (value) => {
    if (!savingWarning.value) warnMultipleAssignments.value = Boolean(value)
})

function saveWarning(value) {
    saveInstantly({
        state: warnMultipleAssignments,
        value,
        url: route('shift-settings.update-warn-multiple-assignments'),
        payload: {warn_multiple_assignments: value},
        saving: savingWarning,
        successMessage: value ? 'Warning switched on' : 'Warning switched off',
    })
}

// --- Anlegen, Bearbeiten, Löschen ------------------------------------------------------------
const editing = ref(null)
const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const count = deleting.value.shifts_count ?? 0
    const text = t('The shift group “{name}” is deleted permanently.', {name: deleting.value.name})
    if (count === 0) {
        return text + ' ' + t('No shift uses it.')
    }

    return text + ' ' + t('{count} shifts lose their group; the shifts themselves are kept.', {count}, count)
})

function deleteShiftGroup() {
    if (!deleting.value || deletingInProgress.value) return
    const name = deleting.value.name
    router.delete(route('shift-groups.destroy', {shiftGroup: deleting.value.id}), {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            deletingInProgress.value = true
        },
        onSuccess: () => showAppToast('success', t('“{name}” has been deleted.', {name})),
        onFinish: () => {
            deletingInProgress.value = false
            deleting.value = null
        },
    })
}
</script>
