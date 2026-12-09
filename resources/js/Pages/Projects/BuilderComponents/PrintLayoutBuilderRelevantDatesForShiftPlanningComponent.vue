<template>
    <div>
        <div class="pl-label">{{ $t('Relevant dates for shift planning') }}</div>
        <div v-if="project.shift_relevant_event_types?.length > 0" class="pl-chips">
            <span v-for="eventType in project.shift_relevant_event_types" :key="eventType.id" class="pl-chip">
                <span class="pl-chip__dot" :style="{ backgroundColor: eventType.hex_code }"></span>
                {{ eventType.name }}
            </span>
        </div>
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
