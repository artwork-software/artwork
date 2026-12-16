<template>
    <app-layout :title="$t('Event Settings')">
        <EventSettingHeader>
            <template #actions>
                <BaseUIButton
                    v-if="canEdit && enabled"
                    variant="primary"
                    icon="IconCirclePlus"
                    label="Add Event Status"
                    @click="editing = {eventStatus: null}"
                />
            </template>

            <SettingsGuideBanner
                class="mb-4"
                storage-key="settings-guide.event.status"
                title="How does this area work?"
                :paragraphs="[
                    'Event statuses give every event a workflow state with its own colour — for example requested, confirmed or cancelled.',
                    'Use the master switch to enable the module for your instance, then create statuses and drag them into the order you want.',
                ]"
            />

            <ReadOnlyNotice v-if="!canEdit" class="mb-4" permission="Event settings" />

            <div class="space-y-4">
                <SettingsCard
                    :title="$t('Event status module')"
                    :description="$t('When the module is active, the status appears in the event creation form, in bulk editing, in the calendar display settings and in the project print view.')"
                >
                    <ArtworkBaseToggle
                        id="event-status-enabled"
                        :model-value="enabled"
                        :label="$t('Would you like to use the ‘Event Status’ module in {0}?', [page.props.page_title])"
                        :disabled="!canEdit || savingEnabled"
                        @update:model-value="saveEnabled"
                    />
                </SettingsCard>

                <SettingsCard
                    v-if="enabled"
                    :title="$t('Event Status')"
                    :description="$t('The order of this list is the order in the status selection. New events get the default status.')"
                    :count="localStatuses.length"
                >
                    <div v-if="needsSearch(localStatuses)" class="max-w-md">
                        <BaseInput
                            id="event-status-search"
                            v-model="query"
                            label="Search event statuses"
                            :show-label="false"
                            :placeholder="$t('Search event statuses')"
                            is-small
                        />
                    </div>

                    <draggable
                        v-if="visibleStatuses.length > 0"
                        v-model="draggableStatuses"
                        item-key="id"
                        handle=".drag-handle"
                        ghost-class="opacity-50"
                        tag="ul"
                        class="divide-y divide-border-subtle border-y border-border-subtle"
                        :class="needsSearch(localStatuses) ? 'mt-4' : ''"
                        :disabled="!canEdit || filtered || reordering"
                        @end="persistOrder"
                    >
                        <template #item="{ element: eventStatus }">
                            <SettingsRow
                                :name="eventStatus.name"
                                :color="eventStatus.color"
                                :sortable="canEdit ? !filtered : null"
                                :clickable="canEdit"
                                :data-event-status-row="eventStatus.id"
                                @open="editing = {eventStatus}"
                            >
                                <template v-if="eventStatus.default" #chips>
                                    <BaseChip variant="accent">{{ $t('Default') }}</BaseChip>
                                </template>
                                <template #meta>
                                    <span>{{ usageText(eventStatus) }}</span>
                                </template>
                                <template v-if="canEdit" #actions>
                                    <SettingsRowAction
                                        v-if="!eventStatus.default"
                                        icon="IconStar"
                                        :label="$t('Set as default status')"
                                        :subject="eventStatus.name"
                                        :disabled="settingDefaultId !== null"
                                        @click="setDefault(eventStatus)"
                                    />
                                    <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="eventStatus.name" @click="editing = {eventStatus}" />
                                    <SettingsRowAction
                                        icon="IconTrash"
                                        :label="$t('Delete')"
                                        :subject="eventStatus.name"
                                        danger
                                        :disabled="Boolean(eventStatus.default)"
                                        :disabled-hint="$t('The default status cannot be deleted. Set another status as default first.')"
                                        @click="deleting = eventStatus"
                                    />
                                </template>
                            </SettingsRow>
                        </template>
                    </draggable>

                    <SettingsListEmpty
                        v-else
                        :class="needsSearch(localStatuses) ? 'mt-4' : ''"
                        :text="$t('No event statuses yet.')"
                        :filtered-text="$t('No event status matches your search.')"
                        :filtered="filtered"
                        :action-label="canEdit ? 'Add Event Status' : ''"
                        @reset="query = ''"
                        @action="editing = {eventStatus: null}"
                    />

                    <p v-if="filtered && visibleStatuses.length > 0" class="mt-3 text-xs text-text-subtle">
                        {{ $t('{shown} of {total} event statuses', {shown: visibleStatuses.length, total: localStatuses.length}) }}
                        · {{ $t('The order can only be changed without search and filter.') }}
                    </p>
                </SettingsCard>
            </div>

            <AddEditEventStatusModal
                v-if="editing"
                :key="editing.eventStatus?.id ?? 'new'"
                :event-status-to-edit="editing.eventStatus"
                :other-names="namesExcept(localStatuses, editing.eventStatus?.id ?? null)"
                :first-status="localStatuses.length === 0"
                @close-modal="editing = null"
            />

            <ConfirmDeleteModal
                v-if="deleting"
                :title="$t('Delete event status')"
                :description="deleteDescription"
                :loading="deletingInProgress"
                @delete="deleteEventStatus"
                @closed="deleting = null"
            />
        </EventSettingHeader>
    </app-layout>
</template>

<script setup>
import {computed, ref, watch} from 'vue'
import {router, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import draggable from 'vuedraggable'
import AppLayout from '@/Layouts/AppLayout.vue'
import EventSettingHeader from '@/Pages/Settings/EventSettingComponents/EventSettingHeader.vue'
import AddEditEventStatusModal from '@/Pages/Settings/EventStatus/Components/AddEditEventStatusModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import ReadOnlyNotice from '@/Artwork/Feedback/ReadOnlyNotice.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {usePermission} from '@/Composeables/Permission.js'
import {showAppToast} from '@/Helper/appToast.js'
import {matchesQuery, namesExcept} from '@/Artwork/Settings/settingsList.js'
import {
    defaultStatus,
    needsSearch,
    orderChanged,
    statusOrderPayload,
} from '@/Pages/Settings/EventType/eventSettingsLists.js'

const props = defineProps({
    /** Status in ihrer Reihenfolge, je Status mit events_count */
    eventStatuses: {type: Array, default: () => []},
    enable_status: {type: Boolean, required: true},
})

const {t} = useI18n()
const page = usePage()
const {can, hasAdminRole} = usePermission(page.props)

const canEdit = computed(() => hasAdminRole() || can('change event settings'))

// --- Modul-Schalter: speichert sofort, bei Fehler zurück auf den Stand des Servers ------------
const enabled = ref(props.enable_status)
const savingEnabled = ref(false)
watch(() => props.enable_status, (value) => {
    enabled.value = value
})

function saveEnabled(value) {
    const previous = enabled.value
    enabled.value = value
    router.patch(route('event_status.update_settings'), {enable_status: value}, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            savingEnabled.value = true
        },
        onSuccess: () => {
            showAppToast('success', t(value ? 'Event status module switched on' : 'Event status module switched off'))
        },
        onError: () => {
            enabled.value = previous
            showAppToast('error', t('The setting could not be saved.'))
        },
        onFinish: (visit) => {
            savingEnabled.value = false
            if (!visit.completed) {
                enabled.value = previous
            }
        },
    })
}

// --- Liste ----------------------------------------------------------------------------------
// Lokale Kopie für das Sortieren per Ziehen, nach jeder Server-Antwort neu aufgebaut
const localStatuses = ref([...props.eventStatuses])
watch(() => props.eventStatuses, (value) => {
    localStatuses.value = [...(value ?? [])]
})

const query = ref('')
const filtered = computed(() => query.value.trim() !== '')
const visibleStatuses = computed(() => matchesQuery(localStatuses.value, query.value))

/** Die Liste für vuedraggable. Geschrieben wird nur ungefiltert: dann ist sie die ganze Reihenfolge. */
const draggableStatuses = computed({
    get: () => visibleStatuses.value,
    set: (value) => {
        if (!filtered.value) {
            localStatuses.value = value
        }
    },
})

function usageText(eventStatus) {
    const count = eventStatus.events_count ?? 0
    return count > 0 ? t('Used in {count} events', {count}, count) : t('Not used in any event yet')
}

// --- Reihenfolge ----------------------------------------------------------------------------
const reordering = ref(false)

function restoreServerOrder() {
    localStatuses.value = [...props.eventStatuses]
}

function persistOrder() {
    if (filtered.value || !orderChanged(props.eventStatuses, localStatuses.value)) {
        return
    }
    router.patch(route('event_status.reorder'), {eventStatuses: statusOrderPayload(localStatuses.value)}, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            reordering.value = true
        },
        // Abgelehnt oder nicht angekommen: die Liste zeigt wieder die Reihenfolge des Servers
        onError: () => {
            restoreServerOrder()
            showAppToast('error', t('The order could not be saved.'))
        },
        onFinish: (visit) => {
            reordering.value = false
            if (!visit.completed) {
                restoreServerOrder()
            }
        },
    })
}

// --- Standard festlegen -----------------------------------------------------------------------
const settingDefaultId = ref(null)

function setDefault(eventStatus) {
    if (settingDefaultId.value !== null) {
        return
    }
    router.patch(route('event_status.set_default', {eventStatus: eventStatus.id}), {}, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            settingDefaultId.value = eventStatus.id
        },
        onError: () => {
            showAppToast('error', t('The default status could not be changed.'))
        },
        onFinish: () => {
            settingDefaultId.value = null
        },
    })
}

// --- Anlegen und Bearbeiten -----------------------------------------------------------------
const editing = ref(null)

// --- Löschen --------------------------------------------------------------------------------
const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const count = deleting.value.events_count ?? 0
    const text = t('The event status “{name}” is deleted permanently.', {name: deleting.value.name})
    if (count === 0) {
        return text + ' ' + t('No event uses it.')
    }
    return text + ' ' + t(
        '{count} events are switched to the default status “{default}”.',
        {count, default: defaultStatus(localStatuses.value)?.name ?? ''},
        count
    )
})

function deleteEventStatus() {
    if (!deleting.value || deletingInProgress.value) {
        return
    }
    router.delete(route('event_status.delete', {eventStatus: deleting.value.id}), {
        preserveScroll: true,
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
