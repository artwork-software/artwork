<template>
    <div class="flex items-end gap-1.5">
        <div class="w-28">
            <BaseInput
                :id="id"
                :model-value="modelValue.amount"
                type="number"
                step="0.01"
                :label="label || $t('Price')"
                without-translation
                @update:model-value="update({ amount: $event })"
            />
        </div>
        <div class="inline-flex h-8 overflow-hidden rounded-md border border-border" role="group">
            <button
                v-for="option in TYPE_OPTIONS"
                :key="option.type"
                type="button"
                class="px-2.5 text-sm font-medium transition-colors duration-150 motion-reduce:transition-none"
                :class="modelValue.type === option.type ? 'bg-accent-600 text-white' : 'bg-surface text-text hover:bg-surface-sunken'"
                :aria-pressed="modelValue.type === option.type"
                :aria-label="$t(option.label)"
                v-tooltip.bottom="{ value: $t(option.label), class: 'aw-tooltip', appendTo: 'body' }"
                @click="update({ type: option.type })"
            >
                {{ option.type === 'percent' ? '%' : currencySymbol }}
            </button>
        </div>
    </div>
</template>

<script setup>
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'

defineOptions({ name: 'PropertyValuePriceInput' })

const props = defineProps({
    id: { type: String, required: true },
    /** { type: 'amount' | 'percent', amount: number | '' } */
    modelValue: { type: Object, required: true },
    label: { type: String, default: '' },
})

const emit = defineEmits(['update:modelValue'])

const TYPE_OPTIONS = [
    { type: 'amount', label: 'Fixed amount' },
    { type: 'percent', label: 'Percentage' },
]

const { currencySymbol } = useInstanceFormat()

const update = (changes) => emit('update:modelValue', { ...props.modelValue, ...changes })
</script>
