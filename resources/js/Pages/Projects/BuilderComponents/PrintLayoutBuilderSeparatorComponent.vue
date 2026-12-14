<template>
    <div :style="{ paddingTop: calculateHeight + 'px', paddingBottom: calculateHeight + 'px' }">
        <div v-if="component.data?.showLine" :style="{ height: '1px', background: 'var(--pl-accent-line)' }"></div>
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

const calculateHeight = computed(() => parseInt(props.component.data?.height || 0) / 2)
</script>

<style scoped>
</style>
