<template>
    <span v-if="price" class="font-lexend tabular-nums text-text">
        <span class="font-semibold">{{ formatCurrency(price.amount) }}</span>
        <span class="ml-1 font-sans text-xs font-normal text-text-muted">{{ price.mode === 'per_day' ? $t('per day') : $t('per rental') }}</span>
    </span>
</template>

<script setup>
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'

defineOptions({ name: 'ShopPrice' })

defineProps({
    /** { amount, mode } oder null */
    price: { type: Object, default: null },
})

const { formatCurrency } = useInstanceFormat()
</script>
