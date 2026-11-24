<template>
    <div class="inline-flex items-stretch overflow-hidden rounded-md border border-border bg-surface" role="group" :aria-label="label">
        <button
            type="button"
            class="inline-flex w-11 items-center justify-center text-text-muted hover:bg-surface-sunken disabled:text-border sm:w-8"
            :aria-label="$t('Decrease quantity')"
            :disabled="modelValue <= min"
            @click="set(modelValue - 1)"
        >
            <IconMinus class="size-4" stroke-width="1.75" aria-hidden="true" />
        </button>
        <input
            :id="id"
            type="number"
            inputmode="numeric"
            class="h-11 w-12 border-x border-y-0 border-border bg-surface p-0 text-center text-base font-medium tabular-nums text-text [appearance:textfield] focus:ring-0 sm:h-8 sm:w-11 sm:text-[13px] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
            :value="modelValue"
            :min="min"
            :max="max"
            :aria-label="label"
            @change="set($event.target.value, $event.target)"
        />
        <button
            type="button"
            class="inline-flex w-11 items-center justify-center text-text-muted hover:bg-surface-sunken disabled:text-border sm:w-8"
            :aria-label="$t('Increase quantity')"
            :disabled="modelValue >= max"
            @click="set(modelValue + 1)"
        >
            <IconPlus class="size-4" stroke-width="1.75" aria-hidden="true" />
        </button>
    </div>
</template>

<script setup>
import { IconMinus, IconPlus } from '@tabler/icons-vue'

defineOptions({ name: 'ShopQuantityStepper' })

const props = defineProps({
    id: { type: String, required: true },
    modelValue: { type: Number, required: true },
    label: { type: String, required: true },
    min: { type: Number, default: 1 },
    max: { type: Number, default: 999 },
})

const emit = defineEmits(['update:modelValue'])

// Getippte Werte werden auf den erlaubten Bereich gebracht; Unsinn fällt auf den bisherigen Wert zurück
const set = (value, input = null) => {
    const number = Math.floor(Number(value))
    const next = Number.isFinite(number) ? Math.min(props.max, Math.max(props.min, number)) : props.modelValue
    if (input) {
        input.value = next
    }
    if (next !== props.modelValue) {
        emit('update:modelValue', next)
    }
}
</script>
