<template>
    <div>
        <div v-if="component.data?.label" class="pl-label">{{ component.data.label }}</div>
        <ul v-if="links.length > 0" class="pl-list">
            <li v-for="(link, index) in links" :key="index">
                <a v-if="link.url" :href="safeLinkTarget(link.url)" target="_blank" rel="noopener noreferrer" class="pl-link">{{ link.label || link.url }}</a>
                <span v-if="link.label && link.url" class="pl-muted"> · {{ link.url }}</span>
            </li>
        </ul>
        <div v-else class="pl-empty">–</div>
    </div>
</template>
<script setup>
import { computed } from 'vue'
import { safeLinkTarget } from '@/Helper/SafeUrl.js'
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
const componentData = computed(() => props.project['LinkList']?.[props.component.id]?.data || {})
const links = computed(() => componentData.value?.links || [])
</script>
<style scoped>
</style>
