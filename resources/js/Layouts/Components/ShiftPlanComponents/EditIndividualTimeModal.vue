<template>
    <ArtworkBaseModal
        :title="$t('Edit individual time')"
        :description="$t('Edit the details of this individual time entry.')"
        @close="$emit('closed')"
    >

        <div class="p-4 space-y-4">
            <!-- Freigegebene Zeit: Änderungen erscheinen wie bei Schichten als Änderung nach Festschreibung -->
            <BaseAlertComponent
                v-if="individualTime.workflow_status === 'committed'"
                type="warning"
                use-translation
                message="This individual time has been released. Changes appear under changes after commitment and have to be confirmed."
            />
            <BaseAlertComponent
                v-else-if="individualTime.workflow_status === 'requested'"
                type="info"
                use-translation
                message="This individual time is part of an open release request. Reviewers will see your changes."
            />
            <!-- Datum (nur Anzeige) -->
            <div>
                <label class="block text-sm font-medium text-text-muted mb-1">
                    {{ $t('Date') }}
                </label>
                <div class="text-sm text-text bg-surface-sunken rounded-lg px-3 py-2">
                    {{ formatDate(individualTime._day || individualTime.start_date) }}
                </div>
            </div>

            <!-- Titel -->
            <BaseInput
                id="title"
                v-model="form.title"
                :label="$t('Title')"
            />

            <!-- Zeiten -->
            <div class="flex items-center gap-1">
                <BaseInput
                    type="time"
                    id="start_time"
                    classes="rounded-r-none"
                    v-model="form.start_time"
                    :label="$t('Start time')"
                />
                <BaseInput
                    type="time"
                    id="end_time"
                    v-model="form.end_time"
                    classes="border-l-0 rounded-l-none"
                    :label="$t('End time')"
                />
            </div>

            <!-- Pause -->
            <div>
                <BaseInput
                    type="number"
                    id="break_minutes"
                    v-model.number="form.break_minutes"
                    :label="$t('Break (minutes)')"
                    :min="0"
                    :step="1"
                    @input="autoBreak.markManual()"
                />
                <LegalBreakHint
                    :break-minutes="form.break_minutes"
                    :legal-minutes="autoBreak.legalMinutes.value"
                    :has-times="autoBreak.hasTimes.value"
                    @reset="autoBreak.resetToLegal()"
                />
            </div>
        </div>

        <div class="flex justify-end gap-3 p-4 border-t border-border-subtle">
            <button
                v-if="canDelete"
                type="button"
                @click="showDeleteModal = true"
                class="mr-auto px-4 py-2 text-sm font-medium text-danger bg-white border border-border rounded-lg hover:bg-danger-surface"
            >
                {{ $t('Delete') }}
            </button>
            <button
                type="button"
                @click="$emit('closed')"
                class="px-4 py-2 text-sm font-medium text-text-muted bg-white border border-border rounded-lg hover:bg-surface-sunken"
            >
                {{ $t('Cancel') }}
            </button>
            <button
                type="button"
                @click="save"
                :disabled="saving"
                class="px-4 py-2 text-sm font-medium text-white bg-accent-600 rounded-lg hover:bg-accent-700 disabled:bg-surface-canvas disabled:border-border-subtle disabled:text-text-subtle disabled:cursor-not-allowed"
            >
                {{ saving ? $t('Saving...') : $t('Save') }}
            </button>
        </div>
        <DeleteIndividualTimeModal
            v-if="showDeleteModal"
            :individual-time-id="individualTime.id"
            :series-uuid="subject ? seriesUuid : null"
            :subject="subject"
            :own-plan="ownPlan"
            :from-today="seriesFromToday"
            @close="showDeleteModal = false"
            @deleted="onDeleted"
        />
    </ArtworkBaseModal>
</template>

<script setup>
import { computed, ref, reactive, toRef } from 'vue'
import { router } from '@inertiajs/vue3'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseAlertComponent from '@/Components/Alerts/BaseAlertComponent.vue'
import DeleteIndividualTimeModal from '@/Pages/Shifts/Components/DeleteIndividualTimeModal.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import LegalBreakHint from '@/Components/Inputs/LegalBreakHint.vue'
import { useAutoBreak } from '@/Composeables/useAutoBreak'

const props = defineProps({
    individualTime: { type: Object, required: true },
    canDelete: { type: Boolean, default: false },
    // Person des Plans ({ type, id }): nötig, um statt des einzelnen Tages die Serie zu löschen
    subject: { type: Object, default: null },
    ownPlan: { type: Boolean, default: false },
    // Eigene Zeiten nur ab heute pflegbar: Serie wird erst ab heute gelöscht
    seriesFromToday: { type: Boolean, default: false },
})

const emit = defineEmits(['closed', 'saved', 'deleted'])

const saving = ref(false)
const showDeleteModal = ref(false)

const seriesUuid = computed(() => props.individualTime.series?.uuid ?? props.individualTime.series_uuid ?? null)

function onDeleted() {
    showDeleteModal.value = false
    emit('deleted')
    emit('closed')
}

const form = reactive({
    title: props.individualTime.title ?? '',
    start_time: props.individualTime.start_time ? String(props.individualTime.start_time).slice(0, 5) : '',
    end_time: props.individualTime.end_time ? String(props.individualTime.end_time).slice(0, 5) : '',
    break_minutes: props.individualTime.break_minutes ?? 0,
})

// Auto-Pause nach ArbZG (leeres Feld befüllen, nicht-manuelle Werte anheben,
// manuelle Werte nie still überschreiben).
const autoBreak = useAutoBreak(
    toRef(form, 'start_time'),
    toRef(form, 'end_time'),
    toRef(form, 'break_minutes')
)

function formatDate(dateStr) {
    if (!dateStr) return ''
    // Handle YYYY-MM-DD format directly to avoid timezone issues
    if (typeof dateStr === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(dateStr)) {
        const [yyyy, mm, dd] = dateStr.split('-')
        return `${dd}.${mm}.${yyyy}`
    }
    const d = new Date(dateStr)
    const dd = String(d.getDate()).padStart(2, '0')
    const mm = String(d.getMonth() + 1).padStart(2, '0')
    const yyyy = d.getFullYear()
    return `${dd}.${mm}.${yyyy}`
}

async function save() {
    saving.value = true

    const data = {
        title: form.title,
        start_time: form.start_time,
        end_time: form.end_time,
        break_minutes: form.break_minutes,
    }

    router.patch(
        route('individual-times.update-single', { individualTime: props.individualTime.id }),
        data,
        {
            preserveScroll: true,
            onSuccess: () => {
                saving.value = false
                emit('saved')
                emit('closed')
            },
            onError: () => {
                saving.value = false
            }
        }
    )
}
</script>
