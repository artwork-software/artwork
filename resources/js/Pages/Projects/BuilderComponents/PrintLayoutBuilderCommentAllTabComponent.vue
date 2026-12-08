<template>
    <div>
        <div class="pl-label">{{ $t('Comments') }}</div>
        <ul v-if="project.comments_all?.length > 0" class="pl-list">
            <li v-for="comment in project.comments_all" :key="comment.id">
                <div>
                    <span class="pl-strong">{{ comment.user?.full_name || comment.user?.name || '–' }}</span>
                    <span class="pl-muted"> · {{ formatDate(comment.created_at) }}</span>
                </div>
                <div class="pl-value">{{ comment.text }}</div>
            </li>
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

const formatDate = (dateString) => {
    if (!dateString) return '';
    const date = new Date(dateString);
    return date.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}
</script>
<style scoped>
</style>
