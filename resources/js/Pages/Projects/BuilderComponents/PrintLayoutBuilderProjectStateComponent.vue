<template>
    <div v-if="project.state" class="pl-field">
        <div class="pl-label">{{ $t('Status') }}</div>
        <div>
            <span class="pl-chip">
                <span class="pl-chip__dot" :style="{ backgroundColor: project.state.color }"></span>
                {{ project.state.name }}
            </span>
        </div>
    </div>
</template>

<script setup>
defineProps({
    project: {
        type: Object,
        required: true,
    },
})
</script>
