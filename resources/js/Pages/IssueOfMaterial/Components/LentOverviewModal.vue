<template>
    <ArtworkBaseModal
        :title="$t('Lent items')"
        :description="$t('Everything that is currently out: who has it, when it is due back and what it costs.')"
        modal-size="sm:max-w-5xl"
        @close="$emit('close')"
    >
        <div v-if="loading" class="space-y-2 animate-pulse" aria-hidden="true">
            <div class="h-10 rounded-lg bg-surface-sunken"></div>
            <div class="h-10 rounded-lg bg-surface-sunken"></div>
            <div class="h-10 rounded-lg bg-surface-sunken"></div>
        </div>

        <BaseAlertComponent v-else-if="!rows.length" type="info" message="Nothing is lent at the moment." use-translation />

        <template v-else>
            <div class="mb-3 flex flex-wrap items-end gap-3">
                <div class="w-full sm:w-72">
                    <BaseInput
                        id="lent-overview-search"
                        v-model="search"
                        type="search"
                        :label="$t('Search')"
                        :show-label="false"
                        without-translation
                        :placeholder="$t('Article, inventory number or recipient')"
                    />
                </div>
                <BaseCheckbox id="lent-overview-overdue" v-model="overdueOnly" :label="$t('Overdue only')" />
                <p class="ml-auto text-sm text-text-muted tabular-nums">
                    {{ $t('{positions} positions, {pieces} pieces', { positions: visibleRows.length, pieces: totals.pieces }) }}
                    <template v-if="totals.overdue > 0"> · <span class="text-danger">{{ $t('{count} overdue', { count: totals.overdue }) }}</span></template>
                </p>
            </div>

            <div class="max-h-[60vh] overflow-auto rounded-lg border border-border-subtle">
                <table class="w-full text-left text-sm">
                    <thead class="sticky top-0 bg-surface-header text-xs text-text-muted">
                        <tr>
                            <th scope="col" class="px-3 py-2 font-medium">{{ $t('Article') }}</th>
                            <th scope="col" class="px-3 py-2 text-right font-medium">{{ $t('Quantity') }}</th>
                            <th scope="col" class="px-3 py-2 font-medium">{{ $t('Lent to') }}</th>
                            <th scope="col" class="px-3 py-2 font-medium">{{ $t('Issue date') }}</th>
                            <th scope="col" class="px-3 py-2 font-medium">{{ $t('Return date') }}</th>
                            <th v-if="pricingEnabled" scope="col" class="px-3 py-2 text-right font-medium">{{ $t('Rental price') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border-subtle">
                        <tr v-for="row in visibleRows" :key="row.issue_id + '-' + row.article_id">
                            <td class="px-3 py-2">
                                <span class="font-medium text-text">{{ row.article_name }}</span>
                                <span v-if="row.inventory_number" class="ml-1.5 font-mono text-xs text-text-subtle">{{ row.inventory_number }}</span>
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ row.quantity }}</td>
                            <td class="px-3 py-2">
                                <a :href="route('extern-issue-of-material.index', { issue: row.issue_id })" class="text-accent-600 underline">{{ row.external_name }}</a>
                                <span v-if="row.external_phone" class="block text-xs text-text-subtle">{{ row.external_phone }}</span>
                            </td>
                            <td class="px-3 py-2 tabular-nums text-text-muted">{{ formatDate(row.issue_date) }}</td>
                            <td class="px-3 py-2 tabular-nums" :class="row.overdue ? 'font-semibold text-danger' : 'text-text'">
                                {{ formatDate(row.return_date) }}
                                <span v-if="row.overdue" class="block text-xs font-normal">{{ $t('Overdue') }}</span>
                            </td>
                            <td v-if="pricingEnabled" class="px-3 py-2 text-right tabular-nums">{{ row.price !== null ? formatCurrency(row.price) : '' }}</td>
                        </tr>
                        <tr v-if="!visibleRows.length">
                            <td :colspan="pricingEnabled ? 6 : 5" class="px-3 py-6 text-center text-text-muted">{{ $t('No position matches the search.') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p v-if="pricingEnabled" class="mt-3 text-right text-sm text-text">
                <template v-if="isFiltered">{{ $t('Sum of the shown positions') }}: <span class="font-semibold tabular-nums">{{ formatCurrency(totals.price) }}</span></template>
                <template v-else>
                    {{ $t('Rental price of all open issues') }}: <span class="font-semibold tabular-nums">{{ formatCurrency(total) }}</span>
                    <span class="block text-xs text-text-muted">{{ $t('Discounts on whole issues are included in this sum, not in the positions.') }}</span>
                </template>
            </p>
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import axios from 'axios'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseAlertComponent from '@/Components/Alerts/BaseAlertComponent.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { failedRequestMessage, showAppToast } from '@/Helper/appToast'
import { filterLentRows, lentTotals } from './lentOverviewTools.js'

defineOptions({ name: 'LentOverviewModal' })
defineEmits(['close'])

const { formatCurrency, formatDate } = useInstanceFormat()

const loading = ref(true)
const rows = ref([])
const total = ref(0)
const pricingEnabled = ref(false)
const search = ref('')
const overdueOnly = ref(false)

const visibleRows = computed(() => filterLentRows(rows.value, search.value, overdueOnly.value))
const totals = computed(() => lentTotals(visibleRows.value))
const isFiltered = computed(() => visibleRows.value.length !== rows.value.length)

onMounted(async () => {
    try {
        const { data } = await axios.get(route('extern-issue-of-material.lent-overview'))
        rows.value = data.rows
        total.value = data.total ?? 0
        pricingEnabled.value = data.pricing_enabled
    } catch (error) {
        showAppToast('error', failedRequestMessage(error, 'The overview could not be loaded.'))
    } finally {
        loading.value = false
    }
})
</script>
