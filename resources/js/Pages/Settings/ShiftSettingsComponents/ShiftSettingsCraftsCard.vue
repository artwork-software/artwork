<template>
    <SettingsCard
        :title="$t('Crafts')"
        :description="$t('Define crafts to which you can later assign employees and shifts. For each craft, you can also set the craft management and which users may plan its shifts.')"
        :count="localCrafts.length"
    >
        <template v-if="canEdit" #actions>
            <BaseUIButton variant="primary" icon="IconCirclePlus" label="New Craft" @click="editing = {craft: null}" />
        </template>

        <draggable
            v-if="localCrafts.length > 0"
            v-model="localCrafts"
            item-key="id"
            handle=".drag-handle"
            ghost-class="opacity-50"
            tag="ul"
            class="divide-y divide-border-subtle border-y border-border-subtle"
            :disabled="!canEdit || reordering"
            @end="persistOrder"
        >
            <template #item="{ element: craft }">
                <SettingsRow
                    :name="craftLabel(craft)"
                    :color="craft.color ?? ''"
                    :sortable="canEdit ? true : null"
                    :clickable="canEdit"
                    @open="editing = {craft}"
                >
                    <template #chips>
                        <BaseChip v-if="craft.universally_applicable">{{ $t('Universally applicable') }}</BaseChip>
                        <BaseChip v-if="!craft.assignable_by_all">{{ $t('Restricted assignment') }}</BaseChip>
                    </template>
                    <template #meta>
                        <span>{{ usageText(craft) }}</span>
                        <span aria-hidden="true">·</span>
                        <span v-if="craft.assignable_by_all">{{ $t('Assignable by all schedulers') }}</span>
                        <span v-else>{{ $t('Can only be assigned by:') }} {{ planerNames(craft) }}</span>
                        <template v-if="(craft.qualifications ?? []).length > 0">
                            <span aria-hidden="true">·</span>
                            <span>{{ craft.qualifications.map((qualification) => qualification.name).join(', ') }}</span>
                        </template>
                    </template>
                    <template v-if="canEdit" #actions>
                        <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="craft.name" @click="editing = {craft}" />
                        <SettingsRowAction
                            icon="IconTrash"
                            :label="$t('Delete')"
                            :subject="craft.name"
                            danger
                            @click="deleting = craft"
                        />
                    </template>
                </SettingsRow>
            </template>
        </draggable>

        <SettingsListEmpty
            v-else
            :text="$t('No crafts yet.')"
            :action-label="canEdit ? 'New Craft' : ''"
            @action="editing = {craft: null}"
        />

        <AddCraftsModal
            v-if="editing"
            :key="editing.craft?.id ?? 'new'"
            :craft-to-edit="editing.craft"
            :users-with-permission="usersWithPermission"
            :prop-qualifications="shiftQualifications"
            @closed="editing = null"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete craft')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteCraft"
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
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import AddCraftsModal from '@/Layouts/Components/AddCraftsModal.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {showAppToast} from '@/Helper/appToast.js'
import {orderChanged, positionPayload} from '@/Pages/Settings/ShiftSettingsComponents/shiftSettingsLists.js'

/**
 * Gewerke der Schicht-Einstellungen: sortierbare Zeilenliste mit Anlegen, Bearbeiten und Löschen.
 */
defineOptions({name: 'ShiftSettingsCraftsCard'})

const props = defineProps({
    /** Gewerke in ihrer Reihenfolge, je Gewerk mit shifts_count */
    crafts: {type: Array, default: () => []},
    usersWithPermission: {type: Array, default: () => []},
    shiftQualifications: {type: Array, default: () => []},
    canEdit: {type: Boolean, default: false},
})

const {t} = useI18n()

// Lokale Kopie für das Sortieren per Ziehen, nach jeder Server-Antwort neu aufgebaut
const localCrafts = ref([...props.crafts])
watch(() => props.crafts, (value) => {
    localCrafts.value = [...(value ?? [])]
})

function craftLabel(craft) {
    return craft.abbreviation ? `${craft.name} (${craft.abbreviation})` : craft.name
}

function planerNames(craft) {
    return (craft.craft_shift_planer ?? []).map((user) => user.full_name).join(', ') || t('nobody')
}

function usageText(craft) {
    const count = craft.shifts_count ?? 0

    return count > 0 ? t('Used in {count} shifts', {count}, count) : t('Not used in any shift yet')
}

// --- Reihenfolge ------------------------------------------------------------------------------
const reordering = ref(false)

function persistOrder() {
    if (!orderChanged(props.crafts, localCrafts.value)) return
    router.post(route('craft.reorder'), {crafts: positionPayload(localCrafts.value)}, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            reordering.value = true
        },
        // Abgelehnt oder nicht angekommen: die Liste zeigt wieder die Reihenfolge des Servers
        onError: () => {
            localCrafts.value = [...props.crafts]
            showAppToast('error', t('The order could not be saved.'))
        },
        onFinish: (visit) => {
            reordering.value = false
            if (!visit.completed) localCrafts.value = [...props.crafts]
        },
    })
}

// --- Anlegen, Bearbeiten, Löschen -------------------------------------------------------------
const editing = ref(null)
const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const count = deleting.value.shifts_count ?? 0
    const text = t('The craft “{name}” is deleted permanently.', {name: deleting.value.name})
    if (count === 0) {
        return text + ' ' + t('No shift uses it.')
    }

    return text + ' ' + t(
        '{count} shifts of this craft are deleted as well; assigned people of committed shifts are notified.',
        {count},
        count
    )
})

function deleteCraft() {
    if (!deleting.value || deletingInProgress.value) return
    const name = deleting.value.name
    router.delete(route('craft.delete', deleting.value.id), {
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
