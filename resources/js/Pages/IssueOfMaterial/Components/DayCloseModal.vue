<template>
    <ArtworkBaseModal
        :title="$t('Day close')"
        :description="$t('Rentals marked as paid on one day, summed by payment method. For comparing with your till.')"
        modal-size="sm:max-w-2xl"
        @close="$emit('close')"
    >
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <div class="w-48">
                <BaseInput id="day-close-date" v-model="date" type="date" :label="$t('Day')" without-translation />
            </div>
            <div v-if="date && !loading && rows.length" class="flex gap-2">
                <BaseUIButton is-small icon="IconFileTypePdf" @click="download('pdf')">PDF</BaseUIButton>
                <BaseUIButton is-small icon="IconFileSpreadsheet" @click="download('csv')">CSV</BaseUIButton>
            </div>
        </div>

        <div v-if="loading" class="space-y-2 animate-pulse" aria-hidden="true">
            <div class="h-16 rounded-lg bg-surface-sunken"></div>
            <div class="h-10 rounded-lg bg-surface-sunken"></div>
        </div>
        <BaseAlertComponent v-else-if="!rows.length" type="info" message="No rental was marked as paid on this day." use-translation />
        <template v-else>
            <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div v-for="group in byMethod" :key="group.payment_method ?? 'none'" class="rounded-lg border border-border-subtle bg-surface p-3">
                    <dt class="text-xs text-text-muted">{{ $t(paymentMethodLabel(group.payment_method) || 'Without method') }} · {{ group.count }}</dt>
                    <dd class="font-lexend text-lg font-semibold tabular-nums text-text">{{ formatCurrency(group.total) }}</dd>
                </div>
                <div class="rounded-lg border border-accent-200 bg-accent-50 p-3">
                    <dt class="text-xs text-accent-700">{{ $t('Total') }} · {{ rows.length }}</dt>
                    <dd class="font-lexend text-lg font-semibold tabular-nums text-accent-700">{{ formatCurrency(total) }}</dd>
                </div>
            </dl>
            <ul class="mt-4 divide-y divide-border-subtle rounded-lg border border-border-subtle text-sm">
                <li v-for="row in rows" :key="row.id" class="flex items-center justify-between gap-3 px-3 py-2">
                    <span class="min-w-0 truncate">
                        <a :href="route('extern-issue-of-material.index', { issue: row.id })" class="text-accent-600 underline">{{ row.external_name }}</a>
                        <span class="ml-1.5 text-xs text-text-muted">{{ row.name }}</span>
                    </span>
                    <span class="shrink-0 tabular-nums text-text">
                        <span class="mr-2 text-xs text-text-muted">{{ $t(paymentMethodLabel(row.payment_method)) }}</span>
                        {{ formatCurrency(row.total) }}
                    </span>
                </li>
            </ul>
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { onMounted, ref, watch } from 'vue'
import axios from 'axios'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseAlertComponent from '@/Components/Alerts/BaseAlertComponent.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { failedRequestMessage, showAppToast } from '@/Helper/appToast'
import { paymentMethodLabel } from './rentalDeskTools.js'

defineOptions({ name: 'DayCloseModal' })
defineEmits(['close'])

const { formatCurrency } = useInstanceFormat()

// heutiges Datum in der Zeitzone des Rechners
const today = () => {
    const now = new Date()
    const pad = (value) => String(value).padStart(2, '0')
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`
}

const date = ref(today())
const loading = ref(true)
const rows = ref([])
const byMethod = ref([])
const total = ref(0)

const load = async () => {
    if (!date.value) {
        return
    }
    loading.value = true
    try {
        const { data } = await axios.get(route('extern-issue-of-material.payments', { date: date.value }))
        rows.value = data.rows
        byMethod.value = data.by_method
        total.value = data.total
    } catch (error) {
        showAppToast('error', failedRequestMessage(error))
    } finally {
        loading.value = false
    }
}

const download = (format) => {
    window.open(route('extern-issue-of-material.payments.export', { date: date.value, format }), '_blank', 'noopener')
}

watch(date, load)
onMounted(load)
</script>
