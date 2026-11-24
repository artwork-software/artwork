<template>
    <div class="w-full rounded-lg bg-surface-sunken/60 px-3 py-2">
        <div class="flex flex-wrap items-end gap-x-4 gap-y-2">
            <div class="w-32">
                <BaseInput
                    :id="'article-unit-price-' + index"
                    :model-value="article.unit_price"
                    type="number"
                    step="0.01"
                    min="0"
                    is-small
                    :label="priceMode === 'per_day' ? $t('Price per day') : $t('Unit price')"
                    without-translation
                    :error="error"
                    @update:model-value="article.unit_price = $event"
                />
            </div>
            <div v-if="line?.priced" class="pb-1 text-sm tabular-nums text-text">
                <span v-if="line.discount > 0" class="mr-1 text-text-subtle line-through">{{ formatCurrency(line.gross) }}</span>
                <span class="font-semibold">{{ formatCurrency(line.total) }}</span>
            </div>
            <DiscountTagPicker
                class="pb-1"
                :model-value="article.discount"
                :templates="discountTemplates"
                @update:model-value="article.discount = $event"
            />
        </div>
        <!-- Position ohne Preis (z. B. Ausgabe aus der Zeit vor den Verleihpreisen): Vorschlag anbieten -->
        <p v-if="isEmpty && suggestedPrice !== null" class="mt-1.5 text-xs text-text-muted">
            {{ $t('Price of the properties: {price}.', { price: formatCurrency(suggestedPrice) }) }}
            <button type="button" class="font-medium underline" @click="article.unit_price = suggestedPrice">
                {{ $t('Apply') }}
            </button>
        </p>
        <p v-if="deviates" class="mt-1.5 flex flex-wrap items-center gap-x-2 text-xs text-warning">
            <IconAlertTriangle class="size-3.5 shrink-0" aria-hidden="true" />
            {{ $t('The price differs from the price of the properties ({price}).', { price: formatCurrency(suggestedPrice) }) }}
            <button type="button" class="font-medium underline" @click="article.unit_price = suggestedPrice">
                {{ $t('Use price of the properties') }}
            </button>
        </p>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { IconAlertTriangle } from '@tabler/icons-vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import DiscountTagPicker from './DiscountTagPicker.vue'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { useInventoryPricing } from './useInventoryPricing.js'
import { deviatesFromSuggestion } from './inventoryPricing.js'

defineOptions({ name: 'IssuePositionPricing' })

const props = defineProps({
    /** Position des Formulars; unit_price und discount werden direkt daran geändert */
    article: { type: Object, required: true },
    index: { type: Number, required: true },
    priceMode: { type: String, default: 'flat' },
    /** berechnete Zeile aus issueTotals() */
    line: { type: Object, default: null },
    error: { type: String, default: '' },
})

const { formatCurrency } = useInstanceFormat()
const { discountTemplates } = useInventoryPricing()

// aktueller Preis des Artikels (Eigenschaften oder von Hand gesetzter Artikelpreis)
const suggestedPrice = computed(() => (props.article.pricing?.has_price ? props.article.pricing.effective : null))
const isEmpty = computed(() => props.article.unit_price === null || props.article.unit_price === undefined || props.article.unit_price === '')
const deviates = computed(() => deviatesFromSuggestion(props.article.unit_price, suggestedPrice.value))
</script>
