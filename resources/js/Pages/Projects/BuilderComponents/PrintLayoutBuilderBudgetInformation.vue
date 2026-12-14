<template>
    <div>
        <div class="pl-label">{{ $t('Budget Informations') }}</div>
        <dl class="pl-kv">
            <div>
                <dt>{{ $t('cost unit') }}</dt>
                <dd>{{ project?.cost_center?.name || '–' }}</dd>
            </div>
            <div>
                <dt>{{ $t('GEMA') }}</dt>
                <dd>{{ project.gema ? $t('Yes') : $t('No') }}</dd>
            </div>
        </dl>
        <div v-if="project.cost_center_description" class="pl-value pl-muted" style="margin-top: 1.5mm">{{ project.cost_center_description }}</div>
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
