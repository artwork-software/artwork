<template>
    <section v-if="pricing?.has_price" class="mt-6 rounded-lg border border-border-subtle bg-surface p-4">
        <div class="flex items-baseline justify-between gap-4">
            <h3 class="font-lexend text-sm font-bold text-text">{{ $t('Rental price') }}</h3>
            <span class="font-lexend text-base font-semibold tabular-nums text-accent-600">
                {{ formatCurrency(pricing.effective) }}
                <span class="ml-1 text-xs font-normal text-text-subtle">
                    {{ defaultPriceMode === 'per_day' ? $t('per day') : $t('per rental') }}
                </span>
            </span>
        </div>
        <dl v-if="pricing.lines.length" class="mt-2 divide-y divide-border-subtle text-sm">
            <div v-for="line in pricing.lines" :key="line.property_id" class="flex justify-between gap-4 py-1.5">
                <dt class="text-text-muted">
                    {{ line.property }}<template v-if="line.type === 'percent' || line.value !== '1'">: {{ line.type === 'percent' ? percentLabel(line) : line.value }}</template>
                </dt>
                <dd class="tabular-nums text-text">{{ signed(line.result) }}</dd>
            </div>
        </dl>
        <p v-if="pricing.deviates" class="mt-2 flex items-start gap-1.5 text-xs text-warning">
            <IconAlertTriangle class="mt-px size-3.5 shrink-0" aria-hidden="true" />
            {{ $t('The price was set manually and differs from the price of the properties ({price}).', { price: formatCurrency(pricing.calculated) }) }}
        </p>
    </section>
</template>

<script setup>
import { IconAlertTriangle } from '@tabler/icons-vue'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { useInventoryPricing } from './useInventoryPricing.js'

defineOptions({ name: 'ArticlePriceBlock' })

defineProps({
    /** article.pricing: { calculated, override, effective, deviates, has_price, lines } */
    pricing: { type: Object, default: null },
})

const { formatCurrency, formatNumber } = useInstanceFormat()
const { defaultPriceMode } = useInventoryPricing()

const signed = (value) => (value > 0 ? '+' : '') + formatCurrency(value)
const percentLabel = (line) => `${line.value === '1' ? '' : line.value + ' · '}${line.amount > 0 ? '+' : ''}${formatNumber(line.amount, Number.isInteger(Number(line.amount)) ? 0 : 2)} %`
</script>
