<template>
    <div class="pl-field">
        <div v-if="component.data?.label" class="pl-label">{{ component.data.label }}</div>
        <div class="pl-value">{{ displayText }}</div>
    </div>
</template>
<script setup>
import { computed } from 'vue'
import { selectedDisplayText } from '@/Helper/ComponentSelection.js'

const props = defineProps({
    project: {
        type: Object,
        required: true,
    },
    component: {
        type: Object,
        required: true,
    },
})

// Auch für die Mehrfachauswahl (CheckboxList) genutzt: Werte liegen unter dem eigenen Typ, Listen kommagetrennt
const displayText = computed(() => {
    const entry = props.project?.[props.component.type]?.[props.component.id]
    return selectedDisplayText(entry?.data?.selected ?? entry?.selected)
})
</script>
<style scoped>
</style>
