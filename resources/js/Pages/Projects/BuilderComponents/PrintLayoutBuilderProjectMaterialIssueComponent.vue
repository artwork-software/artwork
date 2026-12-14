<template>
    <div>
        <div class="pl-label">{{ $t('Material Issue') }}</div>
        <ul v-if="issues.length > 0" class="pl-list">
            <li v-for="issue in issues" :key="issue.id">{{ issue.name || issue.title || '–' }}</li>
        </ul>
        <div v-else class="pl-empty">{{ $t('No entries') }}</div>
    </div>
</template>

<script setup>
import { computed } from 'vue'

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

const issues = computed(() => props.project.material_issues?.internal || [])
</script>

<style scoped>
</style>
