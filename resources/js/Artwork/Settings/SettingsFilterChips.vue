<template>
    <div class="flex flex-wrap items-center gap-1.5" role="group" :aria-label="label">
        <button
            v-for="option in options"
            :key="String(option.value)"
            type="button"
            class="rounded-full border px-3 py-1 text-xs font-medium transition-colors"
            :class="modelValue === option.value
                ? 'border-accent-200 bg-accent-50 text-accent-700'
                : 'border-border text-text-subtle hover:bg-surface-sunken hover:text-text'"
            :aria-pressed="modelValue === option.value"
            @click="$emit('update:modelValue', option.value)"
        >
            {{ option.label }}
            <span v-if="option.count !== undefined" class="tabular-nums">{{ option.count }}</span>
        </button>
    </div>
</template>

<script setup>
/**
 * Filter-Knöpfe mit Trefferzahl über einer Einstellungsliste; Optionen [{value, label, count?}],
 * Texte bereits übersetzt.
 */
defineOptions({name: 'SettingsFilterChips'})

defineProps({
    modelValue: {type: [String, Boolean, Number], required: true},
    options: {type: Array, required: true},
    /** Name der Gruppe für Screenreader */
    label: {type: String, default: ''},
})

defineEmits(['update:modelValue'])
</script>
