<template>
    <div class="pl-field">
        <div v-if="component.data?.label" class="pl-label">{{ component.data.label }}</div>
        <div class="pl-value">{{ project['Checkbox'][component.id]?.data?.checked ? '☑ ' + $t('Yes') : '☐ ' + $t('No') }}</div>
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
