<template>
    <div class="pl-field">
        <div class="pl-label">{{ $t('Artists') }}</div>
        <div v-if="artistText" class="pl-value pl-strong">{{ artistText }}</div>
        <div v-else class="pl-empty">{{ $t('No entries') }}</div>
    </div>
</template>
<script setup>
import { computed } from 'vue'
const props = defineProps({
    project: {
        type: Object,
        required: true
    },
    component: {
        type: Object,
        required: false,
    },
})
const artistText = computed(() => props.project?.artists || '')
</script>
<style scoped>
</style>
