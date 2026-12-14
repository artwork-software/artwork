<template>
    <div
        class="pl-section-title"
        :class="{'pl-section-title--bar': barColor}"
        :style="barColor ? { backgroundColor: barColor, color: barTextColor } : null"
    >
        <h2 class="pl-title-text">{{ titleData?.title }}</h2>
        <div v-if="titleData?.subtitle" class="pl-muted pl-value">{{ titleData.subtitle }}</div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useColorHelper } from '@/Composeables/UseColorHelper.js'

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

const { getTextColorBasedOnBackground } = useColorHelper()

const titleData = computed(() => props.project['Title']?.[props.component.id])
const barColor = computed(() => titleData.value?.bar_color || '')
const barTextColor = computed(() => getTextColorBasedOnBackground(barColor.value))
</script>
