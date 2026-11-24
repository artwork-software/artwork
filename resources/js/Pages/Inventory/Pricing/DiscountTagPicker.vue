<template>
    <div v-if="templates.length || modelValue" class="flex flex-wrap items-center gap-1.5">
        <span v-if="label" class="text-xs text-text-subtle">{{ label }}</span>
        <button
            v-for="template in templates"
            :key="template.id"
            type="button"
            class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset transition-colors duration-150 motion-reduce:transition-none"
            :class="isActive(template)
                ? 'bg-accent-600 text-white ring-accent-600'
                : 'bg-surface text-text-muted ring-border hover:bg-surface-sunken'"
            :aria-pressed="isActive(template)"
            @click="toggle(template)"
        >
            {{ template.name }} · {{ formatValue(template) }}
        </button>
        <!-- Rabatt aus einer inzwischen geänderten oder gelöschten Vorlage: bleibt sichtbar und entfernbar -->
        <button
            v-if="modelValue && !matchesAnyTemplate"
            type="button"
            class="inline-flex items-center gap-1 rounded-full bg-accent-600 px-2.5 py-0.5 text-xs font-medium text-white ring-1 ring-inset ring-accent-600"
            :aria-label="$t('Remove discount')"
            @click="$emit('update:modelValue', null)"
        >
            {{ modelValue.name || $t('Discount') }} · {{ formatValue(modelValue) }}
            <IconX class="size-3" aria-hidden="true" />
        </button>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { IconX } from '@tabler/icons-vue'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { discountFromTemplate, isSameDiscount } from './inventoryPricing.js'

defineOptions({ name: 'DiscountTagPicker' })

const props = defineProps({
    /** { name, type, value } oder null */
    modelValue: { type: Object, default: null },
    templates: { type: Array, default: () => [] },
    label: { type: String, default: '' },
})

const emit = defineEmits(['update:modelValue'])
const { formatCurrency, formatNumber } = useInstanceFormat()

const isActive = (template) => isSameDiscount(props.modelValue, template)
const matchesAnyTemplate = computed(() => props.templates.some(isActive))

const formatValue = (discount) => discount.type === 'amount'
    ? formatCurrency(discount.value)
    : formatNumber(discount.value, Number.isInteger(Number(discount.value)) ? 0 : 2) + ' %'

const toggle = (template) => emit('update:modelValue', isActive(template) ? null : discountFromTemplate(template))
</script>
