<template>
    <app-layout :title="$t('Event Settings')">
        <EventSettingHeader>
            <template #actions>
                <BaseUIButton
                    v-if="canEdit"
                    variant="primary"
                    icon="IconCirclePlus"
                    label="New Event Type"
                    @click="editing = {eventType: null}"
                />
            </template>

            <SettingsGuideBanner
                class="mb-4"
                storage-key="settings-guide.event.types"
                title="How does this area work?"
                :paragraphs="[
                    'Event types categorise your events: each type has a colour and an abbreviation that identify its events in the calendar.',
                    'A type also controls what is required when creating an event — for example a mandatory project assignment or an individual event name.',
                    'Whether events of a type define the project period and who has to verify them in the planning calendar is set per type in the edit dialog.',
                ]"
            />

            <SettingsCard
                :title="$t('Event Types')"
                :description="$t('Drag the event types into the order in which they should appear in selection lists. The first type is preselected for new events.')"
                :count="localEventTypes.length"
            >
                <div v-if="needsSearch(localEventTypes)" class="max-w-md">
                    <BaseInput
                        id="event-type-search"
                        v-model="query"
                        label="Search event types"
                        :show-label="false"
                        :placeholder="$t('Search event types')"
                        is-small
                    />
                </div>

                <draggable
                    v-if="visibleEventTypes.length > 0"
                    v-model="draggableEventTypes"
                    item-key="id"
                    handle=".drag-handle"
                    ghost-class="opacity-50"
                    tag="ul"
                    class="divide-y divide-border-subtle border-y border-border-subtle"
                    :class="needsSearch(localEventTypes) ? 'mt-4' : ''"
                    :disabled="!canEdit || filtered || reordering"
                    @end="persistOrder"
                >
                    <template #item="{ element: eventType }">
                        <SettingsRow
                            :name="eventType.name"
                            :color="eventType.hex_code"
                            :sortable="canEdit ? !filtered : null"
                            :clickable="canEdit"
                            :data-event-type-row="eventType.id"
                            @open="editing = {eventType}"
                        >
                            <template #chips>
                                <BaseChip v-if="eventType.abbreviation">{{ eventType.abbreviation }}</BaseChip>
                                <BaseChip v-if="eventType.is_standard" variant="accent">{{ $t('Standard') }}</BaseChip>
                                <BaseChip v-if="eventType.project_mandatory">{{ $t('Project required') }}</BaseChip>
                                <BaseChip v-if="eventType.individual_name">{{ $t('Event name required') }}</BaseChip>
                                <BaseChip v-if="eventType.relevant_for_project_period">{{ $t('Relevant for project period') }}</BaseChip>
                                <BaseChip v-if="ticketingActive && eventType.relevant_for_ticketing">{{ $t('Can sell tickets') }}</BaseChip>
                            </template>
                            <template #meta>
                                <span>{{ usageText(eventType) }}</span>
                                <template v-if="verificationText(eventType)">
                                    <span aria-hidden="true">·</span>
                                    <span>{{ verificationText(eventType) }}</span>
                                </template>
                            </template>
                            <template v-if="canEdit" #actions>
                                <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="eventType.name" @click="editing = {eventType}" />
                                <SettingsRowAction
                                    icon="IconTrash"
                                    :label="$t('Delete')"
                                    :subject="eventType.name"
                                    danger
                                    :disabled="eventType.is_standard"
                                    :disabled-hint="$t('The standard event type cannot be deleted. Events of deleted types are moved to it.')"
                                    @click="deleting = eventType"
                                />
                            </template>
                        </SettingsRow>
                    </template>
                </draggable>

                <SettingsListEmpty
                    v-else
                    :class="needsSearch(localEventTypes) ? 'mt-4' : ''"
                    :text="$t('No event types yet.')"
                    :filtered-text="$t('No event type matches your search.')"
                    :filtered="filtered"
                    :action-label="canEdit ? 'New Event Type' : ''"
                    @reset="query = ''"
                    @action="editing = {eventType: null}"
                />

                <p v-if="filtered && visibleEventTypes.length > 0" class="mt-3 text-xs text-text-subtle">
                    {{ $t('{shown} of {total} event types', {shown: visibleEventTypes.length, total: localEventTypes.length}) }}
                    · {{ $t('The order can only be changed without search and filter.') }}
                </p>
            </SettingsCard>

            <AddEditEventTypeModal
                v-if="editing"
                :key="editing.eventType?.id ?? 'new'"
                :event-type="editing.eventType"
                :other-names="namesExcept(localEventTypes, editing.eventType?.id ?? null)"
                @close="editing = null"
            />

            <ConfirmDeleteModal
                v-if="deleting"
                :title="$t('Delete event type')"
                :description="deleteDescription"
                :loading="deletingInProgress"
                @delete="deleteEventType"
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
import AddEditEventTypeModal from '@/Pages/Settings/EventType/Components/Modals/AddEditEventTypModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {usePermission} from '@/Composeables/Permission.js'
import {showAppToast} from '@/Helper/appToast.js'
import {matchesQuery, namesExcept} from '@/Artwork/Settings/settingsList.js'
import {idsInOrder, needsSearch, orderChanged} from '@/Pages/Settings/EventType/eventSettingsLists.js'

const props = defineProps({
    /** Termintypen in ihrer Reihenfolge, je Typ mit events_count und is_standard */
    event_types: {type: Array, default: () => []},
})

const {t} = useI18n()
const page = usePage()
const {can, hasAdminRole} = usePermission(page.props)

const canEdit = computed(() => hasAdminRole() || can('change event settings'))
const ticketingActive = computed(() => Boolean(page.props.ticketing?.active))
const directBookingOnly = computed(() => Boolean(page.props.event_direct_booking_only))

const VERIFICATION_MODE_LABELS = {
    all: 'All assigned users must verify',
    any: 'At least one assigned user must verify',
    specific: 'A specific user must verify',
}

// Lokale Kopie für das Sortieren per Ziehen, nach jeder Server-Antwort neu aufgebaut
const localEventTypes = ref([...props.event_types])
watch(() => props.event_types, (value) => {
    localEventTypes.value = [...(value ?? [])]
})

const query = ref('')
const filtered = computed(() => query.value.trim() !== '')
const visibleEventTypes = computed(() => matchesQuery(localEventTypes.value, query.value, ['name', 'abbreviation']))

/** Die Liste für vuedraggable. Geschrieben wird nur ungefiltert: dann ist sie die ganze Reihenfolge. */
const draggableEventTypes = computed({
    get: () => visibleEventTypes.value,
    set: (value) => {
        if (!filtered.value) {
            localEventTypes.value = value
        }
    },
})

function usageText(eventType) {
    const count = eventType.events_count ?? 0
    return count > 0 ? t('Used in {count} events', {count}, count) : t('Not used in any event yet')
}

/** Verifizierung nur nennen, wenn der Typ eine verlangt */
function verificationText(eventType) {
    const label = VERIFICATION_MODE_LABELS[eventType.verification_mode]
    if (!label) {
        return ''
    }
    if (directBookingOnly.value) {
        return t('Verification mode') + ': ' + t('switched off by setting "Events always bookable directly"')
    }
    const users = (eventType.users ?? []).map((user) => user.name).join(', ')
    return t(label) + (users ? ' (' + users + ')' : '')
}

// --- Reihenfolge ----------------------------------------------------------------------------
const reordering = ref(false)

function restoreServerOrder() {
    localEventTypes.value = [...props.event_types]
}

function persistOrder() {
    if (filtered.value || !orderChanged(props.event_types, localEventTypes.value)) {
        return
    }
    router.patch(route('event_types.reorder'), {ids: idsInOrder(localEventTypes.value)}, {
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

// --- Anlegen und Bearbeiten -----------------------------------------------------------------
const editing = ref(null)

// --- Löschen --------------------------------------------------------------------------------
const deleting = ref(null)
const deletingInProgress = ref(false)

const standardEventType = computed(() => localEventTypes.value.find((eventType) => eventType.is_standard) ?? null)

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const count = deleting.value.events_count ?? 0
    const text = t('The event type “{name}” is deleted permanently.', {name: deleting.value.name})
    if (count === 0) {
        return text + ' ' + t('No event uses it.')
    }
    return text + ' ' + t(
        '{count} events are moved to the standard event type “{standard}”.',
        {count, standard: standardEventType.value?.name ?? ''},
        count
    )
})

function deleteEventType() {
    if (!deleting.value || deletingInProgress.value) {
        return
    }
    router.delete(route('event_types.destroy', {event_type: deleting.value.id}), {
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
