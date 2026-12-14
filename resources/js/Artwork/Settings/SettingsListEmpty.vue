<template>
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-dashed border-border px-3 py-4 text-sm text-text-subtle">
        <span>{{ filtered ? filteredText : text }}</span>
        <BaseUIButton
            v-if="filtered"
            variant="ghost"
            size="sm"
            icon="IconX"
            label="Reset search and filter"
            @click="$emit('reset')"
        />
        <BaseUIButton
            v-else-if="actionLabel"
            variant="secondary"
            size="sm"
            icon="IconCirclePlus"
            :label="actionLabel"
            @click="$emit('action')"
        />
    </div>
</template>

<script setup>
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'

/**
 * Leerzustand einer Einstellungsliste: ohne Einträge mit Einstiegsknopf, bei Suche ohne Treffer
 * mit Zurücksetzen. Texte kommen bereits übersetzt, `actionLabel` ist ein Übersetzungsschlüssel.
 */
defineOptions({name: 'SettingsListEmpty'})

defineProps({
    text: {type: String, required: true},
    filteredText: {type: String, default: ''},
    filtered: {type: Boolean, default: false},
    actionLabel: {type: String, default: ''},
})

defineEmits(['reset', 'action'])
</script>
