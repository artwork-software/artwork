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
                <div v-if="totals.chargesTotal > 0" class="flex justify-between gap-6 text-text-muted">
                    <dt>{{ $t('Additional positions') }}</dt>
                    <dd>{{ formatCurrency(totals.chargesTotal) }}</dd>
                </div>
                <div class="flex justify-between gap-6 border-t border-border-subtle pt-1 font-semibold text-text">
                    <dt>{{ $t('Total') }}</dt>
                    <dd>{{ formatCurrency(totals.total) }}</dd>
                </div>
            </dl>
        </div>
        <!-- Freie Positionen: Reinigung, Verspätungsgebühr, Schadenersatz. Sie kommen ohne Rabatt zum Leihpreis. -->
        <div class="border-t border-border-subtle px-6 py-4">
            <h4 class="text-sm font-semibold text-text">{{ $t('Additional positions') }}</h4>
            <p class="mb-3 text-xs text-text-subtle">{{ $t('For example cleaning, a late fee or damage. They are added to the rental price without discount.') }}</p>
            <div v-for="(charge, index) in charges" :key="index" class="mb-2 flex flex-wrap items-end gap-2">
                <div class="min-w-48 grow">
                    <BaseInput
                        :id="'issue-charge-name-' + index"
                        v-model="charge.name"
                        :label="$t('Description')"
                        :show-label="index === 0"
                        without-translation
                        @change="$emit('update:charges', charges)"
                    />
                </div>
                <div class="w-32">
                    <BaseInput
                        :id="'issue-charge-amount-' + index"
                        v-model="charge.amount"
                        type="number"
                        step="0.01"
                        min="0"
                        :label="$t('Amount')"
                        :show-label="index === 0"
                        without-translation
                        @change="$emit('update:charges', charges)"
                    />
                </div>
                <BaseUIButton type="button" variant="ghost" size="sm" icon="IconX" label="Remove" class="shrink-0" @click="$emit('update:charges', charges.filter((_, position) => position !== index))" />
            </div>
            <BaseUIButton type="button" variant="ghost" size="sm" icon="IconCirclePlus" label="Add position" use-translation @click="$emit('update:charges', [...charges, { name: '', amount: '' }])" />
        </div>
    </section>
</template>

<script setup>
import DiscountTagPicker from './DiscountTagPicker.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { useInventoryPricing } from './useInventoryPricing.js'

defineOptions({ name: 'IssuePricingSummary' })

defineProps({
    priceMode: { type: String, required: true },
    discount: { type: Object, default: null },
    /** freie Positionen [{ name, amount }] */
    charges: { type: Array, default: () => [] },
    /** Ergebnis von issueTotals() */
    totals: { type: Object, required: true },
})

defineEmits(['update:priceMode', 'update:discount', 'update:charges'])

const MODE_OPTIONS = [
    { id: 'flat', label: 'Flat per rental' },
    { id: 'per_day', label: 'Per day' },
]

const { formatCurrency } = useInstanceFormat()
const { discountTemplates } = useInventoryPricing()
</script>
