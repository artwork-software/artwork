<template>
    <section class="rounded-2xl border border-border-subtle bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle px-6 py-4">
            <div>
                <h3 class="flex items-center gap-2 text-base font-semibold text-text">
                    <span class="inline-block size-2 rounded-full bg-accent-600"></span>
                    {{ $t('Rental price') }}
                </h3>
                <p class="text-xs text-text-subtle">
                    {{ $t('Prices are pre-filled from the properties of the articles and can be changed per item.') }}
                </p>
            </div>
            <div class="inline-flex h-8 overflow-hidden rounded-md border border-border" role="group">
                <button
                    v-for="option in MODE_OPTIONS"
                    :key="option.id"
                    type="button"
                    class="px-3 text-sm font-medium transition-colors duration-150 motion-reduce:transition-none"
                    :class="priceMode === option.id ? 'bg-accent-600 text-white' : 'bg-surface text-text hover:bg-surface-sunken'"
                    :aria-pressed="priceMode === option.id"
                    @click="$emit('update:priceMode', option.id)"
                >
                    {{ $t(option.label) }}
                </button>
            </div>
        </div>
        <div class="flex flex-wrap items-start justify-between gap-6 px-6 py-4">
            <DiscountTagPicker
                :model-value="discount"
                :templates="discountTemplates"
                :label="$t('Discount on the whole issue')"
                @update:model-value="$emit('update:discount', $event)"
            />
            <dl class="ml-auto min-w-56 space-y-1 text-sm tabular-nums">
                <div v-if="priceMode === 'per_day'" class="flex justify-between gap-6 text-text-muted">
                    <dt>{{ $t('Rental days') }}</dt>
                    <dd>{{ totals.days }}</dd>
                </div>
                <template v-if="totals.discount > 0">
                    <div class="flex justify-between gap-6 text-text-muted">
                        <dt>{{ $t('Subtotal') }}</dt>
                        <dd>{{ formatCurrency(totals.subtotal) }}</dd>
                    </div>
                    <div class="flex justify-between gap-6 text-text-muted">
                        <dt>{{ $t('Discount') }}</dt>
                        <dd>−{{ formatCurrency(totals.discount) }}</dd>
                    </div>
                </template>
                <div class="flex justify-between gap-6 border-t border-border-subtle pt-1 font-semibold text-text">
                    <dt>{{ $t('Total') }}</dt>
                    <dd>{{ formatCurrency(totals.total) }}</dd>
                </div>
            </dl>
        </div>
    </section>
</template>

<script setup>
import DiscountTagPicker from './DiscountTagPicker.vue'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { useInventoryPricing } from './useInventoryPricing.js'

defineOptions({ name: 'IssuePricingSummary' })

defineProps({
    priceMode: { type: String, required: true },
    discount: { type: Object, default: null },
    /** Ergebnis von issueTotals() */
    totals: { type: Object, required: true },
})

defineEmits(['update:priceMode', 'update:discount'])

const MODE_OPTIONS = [
    { id: 'flat', label: 'Flat per rental' },
    { id: 'per_day', label: 'Per day' },
]

const { formatCurrency } = useInstanceFormat()
const { discountTemplates } = useInventoryPricing()
</script>
