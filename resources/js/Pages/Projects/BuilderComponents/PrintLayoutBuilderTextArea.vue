<template>
    <div class="pl-field">
        <div v-if="component.data?.label" class="pl-label">{{ component.data.label }}</div>
        <div class="pl-value">{{ project['TextArea']?.[component.id]?.data?.text }}</div>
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
