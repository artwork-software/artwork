<template>
    <button
        type="button"
        class="rounded p-1.5 text-text-subtle transition-colors disabled:cursor-not-allowed disabled:opacity-40"
        :class="danger ? 'hover:bg-danger-surface hover:text-danger' : 'hover:bg-surface-sunken hover:text-text'"
        :aria-label="subject ? label + ': ' + subject : label"
        :disabled="disabled"
        v-tooltip.top="{ value: disabled && disabledHint ? disabledHint : label, class: 'aw-tooltip' }"
        @click="$emit('click', $event)"
    >
        <PropertyIcon :name="icon" class="size-5" aria-hidden="true" />
    </button>
</template>

<script setup>
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'

/**
 * Symbol-Aktion einer Einstellungszeile: Tooltip und Name für Screenreader gehören immer dazu.
 * `label` kommt bereits übersetzt, `subject` ist der Name des Eintrags.
 */
defineOptions({name: 'SettingsRowAction'})

defineProps({
    icon: {type: String, required: true},
    label: {type: String, required: true},
    subject: {type: String, default: ''},
    danger: {type: Boolean, default: false},
    disabled: {type: Boolean, default: false},
    /** Begründung, warum die Aktion gesperrt ist */
    disabledHint: {type: String, default: ''},
})

defineEmits(['click'])
</script>
