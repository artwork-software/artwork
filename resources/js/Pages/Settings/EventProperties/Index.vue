<template>
    <app-layout :title="$t('Event properties')">
        <EventSettingHeader>
            <template #actions>
                <BaseUIButton
                    v-if="canEdit"
                    variant="primary"
                    icon="IconCirclePlus"
                    label="New Event Property"
                    @click="editing = {eventProperty: null}"
                />
            </template>

            <SettingsGuideBanner
                class="mb-4"
                storage-key="settings-guide.event.properties"
                title="How does this area work?"
                :paragraphs="[
                    'Event properties are freely definable characteristics you can tick on an event — several at once, for example With audience or Hybrid.',
                    'They appear as icons on the event in the calendar, can be used as filters there and are included in the Excel export.',
                ]"
            />

            <SettingsCard
                :title="$t('Event properties')"
                :description="$t('Drag the event properties into the order in which they should appear in the event form and in the filter.')"
                :count="localProperties.length"
            >
                <div v-if="needsSearch(localProperties)" class="max-w-md">
                    <BaseInput
                        id="event-property-search"
                        v-model="query"
                        label="Search event properties"
                        :show-label="false"
                        :placeholder="$t('Search event properties')"
                        is-small
                    />
                </div>

                <draggable
                    v-if="visibleProperties.length > 0"
                    v-model="draggableProperties"
                    item-key="id"
                    handle=".drag-handle"
                    ghost-class="opacity-50"
                    tag="ul"
                    class="divide-y divide-border-subtle border-y border-border-subtle"
                    :class="needsSearch(localProperties) ? 'mt-4' : ''"
                    :disabled="!canEdit || filtered || reordering"
                    @end="persistOrder"
                >
                    <template #item="{ element: eventProperty }">
                        <SettingsRow
                            :name="eventProperty.name"
                            :icon="eventProperty.icon"
                            :sortable="canEdit ? !filtered : null"
                            :clickable="canEdit"
                            :data-event-property-row="eventProperty.id"
                            @open="editing = {eventProperty}"
                        >
                            <template #meta>
                                <span>{{ usageText(eventProperty) }}</span>
                            </template>
                            <template v-if="canEdit" #actions>
                                <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="eventProperty.name" @click="editing = {eventProperty}" />
                                <SettingsRowAction icon="IconTrash" :label="$t('Delete')" :subject="eventProperty.name" danger @click="deleting = eventProperty" />
                            </template>
                        </SettingsRow>
                    </template>
                </draggable>

                <SettingsListEmpty
                    v-else
                    :class="needsSearch(localProperties) ? 'mt-4' : ''"
                    :text="$t('No event properties yet.')"
                    :filtered-text="$t('No event property matches your search.')"
                    :filtered="filtered"
                    :action-label="canEdit ? 'New Event Property' : ''"
                    @reset="query = ''"
                    @action="editing = {eventProperty: null}"
                />

                <p v-if="filtered && visibleProperties.length > 0" class="mt-3 text-xs text-text-subtle">
                    {{ $t('{shown} of {total} event properties', {shown: visibleProperties.length, total: localProperties.length}) }}
                    · {{ $t('The order can only be changed without search and filter.') }}
                </p>
            </SettingsCard>

            <EventPropertyModal
                v-if="editing"
                :key="editing.eventProperty?.id ?? 'new'"
                :event-property-to-edit="editing.eventProperty"
                :other-names="namesExcept(localProperties, editing.eventProperty?.id ?? null)"
                @close-modal="editing = null"
            />

            <ConfirmDeleteModal
                v-if="deleting"
                :title="$t('Delete event property')"
                :description="deleteDescription"
                :loading="deletingInProgress"
                @delete="deleteEventProperty"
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
import EventPropertyModal from '@/Pages/Settings/EventProperties/EventPropertyModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {usePermission} from '@/Composeables/Permission.js'
import {showAppToast} from '@/Helper/appToast.js'
import {matchesQuery, namesExcept} from '@/Artwork/Settings/settingsList.js'
import {idsInOrder, needsSearch, orderChanged} from '@/Pages/Settings/EventType/eventSettingsLists.js'

const props = defineProps({
    /** Termineigenschaften in ihrer Reihenfolge, je Eigenschaft mit events_count */
    event_properties: {type: Array, default: () => []},
})

const {t} = useI18n()
const {can, hasAdminRole} = usePermission(usePage().props)

const canEdit = computed(() => hasAdminRole() || can('change event settings'))

// Lokale Kopie für das Sortieren per Ziehen, nach jeder Server-Antwort neu aufgebaut
const localProperties = ref([...props.event_properties])
watch(() => props.event_properties, (value) => {
    localProperties.value = [...(value ?? [])]
})

const query = ref('')
const filtered = computed(() => query.value.trim() !== '')
const visibleProperties = computed(() => matchesQuery(localProperties.value, query.value))

/** Die Liste für vuedraggable. Geschrieben wird nur ungefiltert: dann ist sie die ganze Reihenfolge. */
const draggableProperties = computed({
    get: () => visibleProperties.value,
    set: (value) => {
        if (!filtered.value) {
            localProperties.value = value
        }
    },
})

function usageText(eventProperty) {
    const count = eventProperty.events_count ?? 0
    return count > 0 ? t('Used in {count} events', {count}, count) : t('Not used in any event yet')
}

// --- Reihenfolge ----------------------------------------------------------------------------
const reordering = ref(false)

function restoreServerOrder() {
    localProperties.value = [...props.event_properties]
}

function persistOrder() {
    if (filtered.value || !orderChanged(props.event_properties, localProperties.value)) {
        return
    }
    router.patch(route('event_settings.event_properties.reorder'), {ids: idsInOrder(localProperties.value)}, {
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

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const count = deleting.value.events_count ?? 0
    const text = t('The event property “{name}” is deleted permanently.', {name: deleting.value.name})
    return count > 0
        ? text + ' ' + t('{count} events lose this property.', {count}, count)
        : text + ' ' + t('No event has this property.')
})

function deleteEventProperty() {
    if (!deleting.value || deletingInProgress.value) {
        return
    }
    router.delete(route('event_settings.event_properties.delete', {eventProperty: deleting.value.id}), {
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
