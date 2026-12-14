<template>
    <div>
        <span v-if="label" :id="labelId" class="mb-1 block font-lexend text-xs font-medium text-text">{{ label }}</span>
        <div
            class="inline-flex h-8 rounded-md border border-border-subtle bg-surface-sunken p-0.5"
            role="radiogroup"
            :aria-labelledby="label ? labelId : undefined"
        >
            <button
                v-for="option in options"
                :key="String(option.value)"
                type="button"
                role="radio"
                class="flex items-center rounded px-2.5 text-xs font-medium transition-colors disabled:cursor-not-allowed"
                :class="modelValue === option.value ? 'bg-surface text-text shadow-raised' : 'text-text-subtle hover:text-text'"
                :aria-checked="modelValue === option.value"
                :disabled="disabled"
                @click="$emit('update:modelValue', option.value)"
            >
                {{ option.label }}
            </button>
        </div>
    </div>
</template>

<script setup>
/**
 * Entweder-oder-Auswahl in Segmenten; Optionen [{value, label}], Texte bereits übersetzt.
 */
defineOptions({name: 'SettingsSegmented'})

defineProps({
    modelValue: {type: [String, Boolean, Number], required: true},
    options: {type: Array, required: true},
    label: {type: String, default: ''},
    disabled: {type: Boolean, default: false},
})

defineEmits(['update:modelValue'])

const labelId = `segmented-${Math.random().toString(36).slice(2, 9)}`
</script>
