<template>
    <div class="pl-field">
        <div class="pl-label">{{ $t('General shift information') }}</div>
        <div v-if="project.shift_description" class="pl-value">{{ project.shift_description }}</div>
        <div v-else class="pl-empty">{{ $t('No shift information has been entered yet') }}</div>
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
        required: false,
    },
})
</script>
<style scoped>
</style>
