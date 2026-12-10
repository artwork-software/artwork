<template>
    <ArtworkBaseModal
        :title="$t('Create event chain')"
        :description="$t('The follow-up events are calculated from this row. Choose which ones should be created. Nothing is created before you confirm.')"
        modal-size="max-w-3xl"
        @close="$emit('close')"
    >
        <div class="space-y-4">
            <ArtworkBaseListbox
                v-if="chains.length > 1"
                v-model="selectedChain"
                :items="chains"
                by="id"
                option-label="name"
                :label="$t('Event chain')"
                :enable-search="false"
            />
            <p v-else class="text-sm font-medium text-text">{{ selectedChain?.name }}</p>

            <p v-if="state === 'loading'" class="text-sm text-text-muted">{{ $t('Loading event chain …') }}</p>
            <p v-else-if="state === 'error'" class="text-sm text-danger">{{ errorMessage }}</p>
            <template v-else>
                <EventChainStepList
                    :steps="steps"
                    :entities="{ room: rooms }"
                    selectable
                    :selected="selected"
                    :class="state === 'refreshing' ? 'opacity-60' : ''"
                    @toggle="toggle"
                />
                <p v-if="selectedChain?.reference === 'previous'" class="text-xs text-text-muted">
                    {{ $t('This chain calculates each follow-up event from the previous one. If you deselect a follow-up event, the following ones are calculated from the last selected one.') }}
                </p>
            </template>
        </div>

        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon @click="$emit('close')" />
            <BaseUIButton
                variant="primary"
                hide-icon
                :use-translation="false"
                :label="$t('Create {count} follow-up event(s)', { count: selectedCount })"
                :disabled="state !== 'ready' || selectedCount === 0"
                @click="confirm"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import EventChainStepList from '@/Pages/Settings/ProcessBuilder/EventChainStepList.vue'
import { previewEventChain, previewEventChainForEvent } from '@/Composeables/useEventChain.js'
import { draftMatchesBulkRow } from '@/Helper/processChain.js'

/**
 * Terminkette in den Massen-Terminen: zeigt die berechneten Folgetermine einer Zeile mit Herleitung und
 * Raumkonflikten. Angelegt wird erst nach Bestätigung, und nur was ausgewählt ist.
 */
defineOptions({ name: 'BulkEventChainModal' })

const props = defineProps({
    // Bulk-Zeile, aus der die Kette berechnet wird
    row: { type: Object, required: true },
    chains: { type: Array, required: true },
    rooms: { type: Array, default: () => [] },
    project: { type: Object, default: null },
    // Alle Zeilen der Massen-Termine, auch noch nicht gespeicherte: für "gibt es schon"
    rows: { type: Array, default: () => [] },
})
const emit = defineEmits(['close', 'confirm'])

const { t } = useI18n()
const $t = t

const selectedChain = ref(props.chains[0] ?? null)
const steps = ref([])
const selected = ref([])
const state = ref('loading')
const errorMessage = ref('')
const selectedCount = computed(() => selected.value.filter(Boolean).length)

function triggerPayload() {
    const row = props.row
    const allDay = !(row.start_time && row.end_time)
    return {
        event_type_id: row.type?.id ?? null,
        event_status_id: row.status?.id ?? null,
        room_id: row.room?.id ?? null,
        project_id: props.project?.id ?? null,
        project_name: props.project?.name ?? null,
        event_name: row.name ?? '',
        description: row.description ?? '',
        start: `${row.day} ${allDay ? '00:00' : row.start_time}`,
        end: `${row.end_day || row.day} ${allDay ? '23:59' : row.end_time}`,
        all_day: allDay,
        is_planning: !!row.is_planning,
        event_property_ids: (row.event_property_ids ?? []).map(Number).filter(Boolean),
    }
}

/** Vorschau holen. Gespeicherte Zeilen rechnen am Termin selbst, damit schon vorhandene Folgetermine zählen. */
async function fetchSteps(skip) {
    const loaded = props.row.id
        ? await previewEventChainForEvent(selectedChain.value.id, props.row.id, skip)
        : await previewEventChain(selectedChain.value.id, triggerPayload(), skip)
    return loaded.map((step) => ({
        ...step,
        already_exists: step.already_exists
            || props.rows.some((row) => row !== props.row && draftMatchesBulkRow(step, row)),
    }))
}

function skipped() {
    return selected.value.map((on, index) => (on ? null : index + 1)).filter(Boolean)
}

async function load() {
    if (!selectedChain.value) return
    state.value = 'loading'
    try {
        steps.value = await fetchSteps([])
        // Bereits vorhandene Folgetermine sind abgewählt, damit nichts doppelt entsteht
        selected.value = steps.value.map((step) => !step.already_exists)
        if (selectedChain.value.reference === 'previous' && skipped().length) steps.value = await fetchSteps(skipped())
        state.value = 'ready'
    } catch (error) {
        errorMessage.value = error?.response?.data?.message ?? t('The event chain could not be calculated.')
        state.value = 'error'
    }
}

watch(selectedChain, load, { immediate: true })

/** Abwählen ändert bei Bezug "vorheriger Termin" die folgenden Termine: Vorschau neu rechnen. */
async function toggle(index, value) {
    selected.value[index] = value
    if (selectedChain.value?.reference !== 'previous') return
    state.value = 'refreshing'
    try {
        steps.value = await fetchSteps(skipped())
    } catch (error) {
        // Vorschau bleibt auf dem letzten Stand
    }
    state.value = 'ready'
}

function confirm() {
    emit('confirm', {
        rule: selectedChain.value,
        steps: steps.value
            .map((draft, index) => ({ draft, position: index + 1 }))
            .filter((entry, index) => selected.value[index]),
    })
}
</script>
