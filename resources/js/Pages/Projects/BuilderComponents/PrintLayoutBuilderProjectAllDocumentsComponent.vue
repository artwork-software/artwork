<template>
    <div>
        <div class="pl-label">{{ $t('Documents') }}</div>
        <ul v-if="project.project_files_all?.length > 0" class="pl-list">
            <li v-for="file in project.project_files_all" :key="file.id">{{ file.name || '–' }}</li>
        </ul>
        <div v-else class="pl-empty">{{ $t('No entries') }}</div>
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
