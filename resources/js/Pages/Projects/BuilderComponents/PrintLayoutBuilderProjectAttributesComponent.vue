<template>
    <div>
        <div class="pl-label">{{ $t('Project properties') }}</div>
        <template v-for="(category, index) in project.attributes" :key="index">
            <div v-if="category.length > 0" class="pl-stack" style="margin-bottom: 1.5mm">
                <div class="pl-muted">{{ $t(index) }}</div>
                <div class="pl-chips">
                    <span v-for="(attribute, attrIndex) in category" :key="attrIndex" class="pl-chip">
                        <span class="pl-chip__dot" :style="{ backgroundColor: attribute.color }"></span>
                        {{ attribute.name }}
                    </span>
                </div>
            </div>
        </template>
        <div v-if="!project.attributes || Object.keys(project.attributes).length === 0" class="pl-empty">{{ $t('No entries') }}</div>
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
