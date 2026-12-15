<template>
    <ArtworkBaseModal
        title="Collective Booking"
        :description="descriptionText"
        modal-size="sm:max-w-5xl"
        z-index="200"
        @close="$emit('close')"
    >
        <div v-if="isLoading" class="space-y-3" aria-busy="true">
            <BaseSkeleton v-for="n in 3" :key="n" variant="line" width="w-full" height="h-8"/>
        </div>
        <div v-else-if="loadError" class="text-sm text-danger">
            {{ loadError }}
        </div>
        <div v-else-if="data">
            <!-- Einzelbuchungen auf einem anderen Kostenträger gehören zur selben Rechnung, aber nicht zu diesem Projekt -->
            <div
                v-if="data.has_foreign_kst_traeger"
                class="mb-4 flex items-start gap-2 rounded-lg border border-special-orange bg-special-orange-surface px-3 py-2 text-sm text-special-orange"
                role="alert"
            >
                <PropertyIcon name="IconAlertTriangle" class="mt-0.5 size-4 shrink-0" stroke-width="1.5" aria-hidden="true"/>
                <span>{{ $t('This collective booking contains single bookings on a different cost bearer. They are marked in the list.') }}</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full">
                    <thead>
                        <tr class="border-b border-border text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">
                            <th class="py-2 pr-3">{{ $t('KTO') }}</th>
                            <th class="px-3 py-2">{{ $t('KST') }}</th>
                            <th class="px-3 py-2">{{ $t('Cost bearer') }}</th>
                            <th class="px-3 py-2">{{ $t('Booking text') }}</th>
                            <th class="px-3 py-2 text-right">{{ $t('Amount') }}</th>
                            <th class="py-2 pl-3">{{ $t('Budget assignment') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border-hairline">
                        <tr
                            v-for="part in data.parts"
                            :key="part.key"
                            class="align-top text-[13px] text-text"
                            :class="part.key === highlightKey ? 'bg-accent-50' : ''"
                        >
                            <td class="py-2 pr-3 whitespace-nowrap">
                                <div class="tabular-nums">{{ part.kto || '–' }}</div>
                                <div v-if="part.kto_title" class="text-[11px] text-text-subtle">{{ part.kto_title }}</div>
                            </td>
                            <td class="px-3 py-2 tabular-nums whitespace-nowrap">{{ part.kst_stelle || '–' }}</td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <span
                                    v-if="part.foreign_kst_traeger"
                                    class="inline-flex items-center gap-1 rounded-full bg-special-orange-surface px-2 py-0.5 text-[11px] font-semibold text-special-orange"
                                    v-tooltip.top="{ value: $t('Different cost bearer'), class: 'aw-tooltip' }"
                                >
                                    <PropertyIcon name="IconAlertTriangle" class="size-3.5" stroke-width="1.5" aria-hidden="true"/>
                                    {{ part.kst_traeger || '–' }}
                                </span>
                                <span v-else class="tabular-nums">{{ part.kst_traeger || '–' }}</span>
                            </td>
                            <td class="max-w-[16rem] truncate px-3 py-2" :title="part.buchungstext">{{ part.buchungstext }}</td>
                            <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap">
                                {{ formatAmount(part.signed_amount) }}
                                <div class="text-[11px] text-text-subtle">
                                    {{ part.booking_type === 'credit' ? $t('Credit booking') : $t('Debit booking') }}
                                </div>
                            </td>
                            <td class="py-2 pl-3">
                                <template v-if="part.status === 'assigned'">
                                    <div class="font-medium">{{ assignmentLabel(part) }}</div>
                                    <div v-if="positionLabel(part)" class="text-[11px] text-text-subtle">{{ positionLabel(part) }}</div>
                                </template>
                                <span v-else-if="part.status === 'trashed'" class="text-text-muted">{{ $t('In the trash') }}</span>
                                <template v-else>
                                    <span class="inline-flex items-center rounded-full bg-special-orange-surface px-2 py-0.5 text-[11px] font-medium text-special-orange">
                                        {{ $t('Not assigned') }}
                                    </span>
                                    <div v-if="!part.in_context_project" class="text-[11px] text-text-subtle">
                                        {{ part.project_id ? (part.project_name || $t('Other project')) : $t('Without project') }}
                                    </div>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="border-t border-border text-[13px] font-semibold text-text">
                            <td colspan="4" class="py-2 pr-3">{{ $t('Total amount') }}</td>
                            <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap">{{ formatAmount(data.total) }}</td>
                            <td/>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        <template #footer>
            <BaseUIButton label="Close" is-cancel-button hide-icon @click="$emit('close')"/>
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { usePage } from '@inertiajs/vue3'
import axios from 'axios'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseSkeleton from '@/Artwork/Feedback/BaseSkeleton.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import { createInstanceFormatter } from '@/Helper/instanceFormat.js'
import { useTranslation } from '@/Composeables/Translation.js'

defineOptions({ name: 'SageCollectiveBookingModal' })

const props = defineProps({
    sageId: { type: [Number, String], required: true },
    // Ohne Angabe gilt das Projekt der aktuellen Seite
    projectId: { type: [Number, String], default: null },
    // Schon geladene Sammelbuchung (Sage-Rechnungsübersicht); sonst lädt das Fenster selbst
    overview: { type: Object, default: null },
    // Schlüssel der Einzelbuchung, von der aus das Fenster geöffnet wurde ("assigned-12")
    highlightKey: { type: String, default: null },
})

defineEmits(['close'])

const $t = useTranslation()
const data = ref(props.overview)
const isLoading = ref(false)
const loadError = ref('')

const descriptionText = computed(() => (data.value
    ? `${data.value.parts?.length ?? 0} ${$t('Single bookings')} · ${$t('Total amount')} ${formatAmount(data.value.total)}`
    : ''))

function formatAmount(value) {
    const number = Number(value ?? 0)
    return createInstanceFormatter(usePage().props.instanceFormat).formatCurrency(Number.isNaN(number) ? 0 : number)
}

function assignmentLabel(part) {
    if (part.in_context_project) {
        return part.main_position || $t('Assigned')
    }
    return part.project_name || $t('Other project')
}

function positionLabel(part) {
    const labels = part.in_context_project
        ? [part.sub_position]
        : [part.main_position, part.sub_position]
    return labels.filter(Boolean).join(' · ')
}

onMounted(async () => {
    if (data.value) {
        return
    }
    isLoading.value = true
    try {
        const response = await axios.get(route('projects.tabs.sage-collective-booking', {
            project: props.projectId ?? route().params.project,
            sageId: props.sageId,
        }))
        data.value = response.data
    } catch (error) {
        loadError.value = error?.response?.status === 403
            ? $t('You do not have permission to view this collective booking.')
            : $t('Data could not be loaded.')
    } finally {
        isLoading.value = false
    }
})
</script>
