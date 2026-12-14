<template>
    <div class="pl-field">
        <div v-if="component.data?.label" class="pl-label">{{ component.data.label }}</div>
        <a v-if="linkText" :href="safeLinkTarget(linkText)" target="_blank" rel="noopener noreferrer" class="pl-link">{{ linkText }}</a>
    </div>
</template>
<script setup>
import { computed } from 'vue';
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
});
const linkText = computed(() => {
    return props.project['Link']?.[props.component.id]?.data?.text || '';
});
</script>
<style scoped>
</style>
