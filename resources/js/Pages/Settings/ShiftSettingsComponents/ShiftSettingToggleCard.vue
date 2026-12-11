<template>
    <SettingsCard :title="title" :description="description">
        <ArtworkBaseToggle
            :id="id"
            :model-value="modelValue"
            :label="toggleLabel"
            :description="toggleDescription"
            :disabled="readOnly || disabled"
            @update:model-value="$emit('update:modelValue', $event)"
        />
        <p v-if="readOnly" class="mt-2 text-xs text-text-subtle">{{ $t('You have read access only') }}</p>
        <slot />
    </SettingsCard>
</template>

<script setup>
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'

/**
 * Karte mit einem Schalter, der sofort speichert. Alle Texte kommen bereits übersetzt.
 * `readOnly` sperrt den Schalter für Personen ohne Bearbeitungsrecht, `disabled` während des Speicherns
 * oder aus fachlichen Gründen.
 */
defineOptions({name: 'ShiftSettingToggleCard'})

defineProps({
    id: {type: String, required: true},
    title: {type: String, required: true},
    description: {type: String, default: ''},
    toggleLabel: {type: String, required: true},
    toggleDescription: {type: String, default: ''},
    modelValue: {type: Boolean, default: false},
    readOnly: {type: Boolean, default: false},
    disabled: {type: Boolean, default: false},
})

defineEmits(['update:modelValue'])
</script>
