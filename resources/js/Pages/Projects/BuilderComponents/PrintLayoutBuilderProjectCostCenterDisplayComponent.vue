<template>
    <div class="pl-field">
        <div class="pl-label">{{ $t('cost unit') }}</div>
        <div class="pl-value">{{ project.cost_center?.name || '–' }}</div>
    </div>
</template>

<script setup>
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
</script>

<style scoped>
</style>
