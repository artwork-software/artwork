<template>
    <ArtworkBaseModal
        :title="$t('Delete individual time')"
        modal-size="sm:max-w-lg"
        z-index="999999999999999999999"
        @close="$emit('close')"
    >
        <div class="space-y-4">
            <template v-if="seriesUuid">
                <p class="text-sm text-text">
                    {{ $t('This time belongs to a series. What do you want to delete?') }}
                </p>
                <div class="space-y-2" role="radiogroup">
                    <button
                        v-for="option in options"
                        :key="option.value"
                        type="button"
                        role="radio"
                        :aria-checked="scope === option.value"
                        class="w-full rounded-lg border px-3 py-2 text-left transition"
                        :class="scope === option.value
                            ? 'border-accent-600 bg-accent-50'
                            : 'border-border-subtle bg-white hover:bg-surface-sunken'"
                        @click="scope = option.value"
                    >
                        <span class="block text-sm font-medium text-text">{{ $t(option.label) }}</span>
                        <span class="block text-xs text-text-muted">{{ $t(option.hint) }}</span>
                    </button>
                </div>
            </template>
            <p v-else class="text-sm text-text">
                {{ $t('Do you really want to delete this individual time?') }}
            </p>
            <BaseAlertComponent
                v-if="errorMessage"
                :message="errorMessage"
                use-translation
                type="error"
                class="!mb-0"
            />
            <BaseAlertComponent
                v-else
                message="This action cannot be undone."
                use-translation
                type="error"
                class="!mb-0"
            />
        </div>
        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon @click="$emit('close')" />
            <BaseUIButton
                label="Delete"
                variant="danger"
                icon="IconTrash"
                :disabled="deleting"
                @click="confirmDelete"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed, ref } from 'vue'
import axios from 'axios'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseAlertComponent from '@/Components/Alerts/BaseAlertComponent.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'

const props = defineProps({
    individualTimeId: { type: Number, required: true },
    // Gesetzt, wenn die Zeit zu einer Serie gehört: dann steht "nur dieser Tag" oder "Serie" zur Wahl
    seriesUuid: { type: String, default: null },
    // Person, deren Serienzeiten gelöscht werden: { type: 'user'|'freelancer'|'service_provider', id }
    subject: { type: Object, default: null },
    // Eigener Einsatzplan (Formulierung ohne "für diese Person")
    ownPlan: { type: Boolean, default: false },
    // Eigene Zeiten nur ab heute pflegbar: die Serie wird erst ab heute gelöscht (das Backend erzwingt das ebenfalls)
    fromToday: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'deleted'])

const scope = ref('single')
const deleting = ref(false)
const errorMessage = ref(null)

const options = computed(() => {
    let seriesOption = {
        value: 'series',
        label: 'Entire series for this person',
        hint: 'All times of this series for this person are deleted. Other people in the series are not affected.',
    }
    if (props.fromToday) {
        seriesOption = {
            value: 'series',
            label: 'Series from today on',
            hint: 'All times of this series from today on are deleted. Past days remain.',
        }
    } else if (props.ownPlan) {
        seriesOption = {
            value: 'series',
            label: 'Entire series',
            hint: 'All of your times in this series are deleted.',
        }
    }

    return [
        {
            value: 'single',
            label: 'Only this day',
            hint: 'Only the time on this day is deleted. The rest of the series remains.',
        },
        seriesOption,
    ]
})

async function confirmDelete() {
    if (deleting.value) return
    deleting.value = true
    errorMessage.value = null

    const deleteSeries = Boolean(props.seriesUuid) && scope.value === 'series'
    try {
        if (deleteSeries) {
            await axios.delete(route('individual-time-series.destroy-for-subject', { series: props.seriesUuid }), {
                data: { subject_type: props.subject?.type, subject_id: props.subject?.id },
            })
        } else {
            await axios.delete(route('delete.individualTimes', { individualTime: props.individualTimeId }))
        }
        emit('deleted', deleteSeries ? 'series' : 'single')
    } catch {
        errorMessage.value = deleteSeries
            ? 'The series could not be deleted. Please try again or check your permissions.'
            : 'The individual time could not be deleted. Please try again or check your permissions.'
    } finally {
        deleting.value = false
    }
}
</script>
