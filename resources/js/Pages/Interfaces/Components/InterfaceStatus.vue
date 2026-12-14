<template>
    <p class="mb-4 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-text-subtle" role="status">
        <BaseChip :variant="VARIANTS[state] ?? 'neutral'">{{ $t(LABELS[state] ?? LABELS.not_set_up) }}</BaseChip>
        <span v-if="text">{{ text }}</span>
    </p>
</template>

<script setup>
import BaseChip from '@/Artwork/Chips/BaseChip.vue'

/**
 * Statuszeile einer Schnittstellen-Karte: aktiv, eingerichtet aber abgeschaltet, oder nicht
 * eingerichtet. `text` kommt bereits übersetzt.
 */
defineOptions({name: 'InterfaceStatus'})

defineProps({
    /** 'active' | 'inactive' | 'not_set_up' */
    state: {type: String, default: 'not_set_up'},
    text: {type: String, default: ''},
})

const LABELS = {
    active: 'Active',
    inactive: 'Inactive',
    not_set_up: 'Not set up',
}

const VARIANTS = {
    active: 'success',
    inactive: 'warning',
    not_set_up: 'neutral',
}
</script>
