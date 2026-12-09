<template>
    <div>
        <div class="pl-label">{{ $t('Basic data') }}</div>
        <dl class="pl-kv">
            <div v-if="project.basic_data?.name"><dt>{{ $t('Project name') }}</dt><dd>{{ project.basic_data.name }}</dd></div>
            <div v-if="project.basic_data?.artists"><dt>{{ $t('Artists') }}</dt><dd>{{ project.basic_data.artists }}</dd></div>
            <div v-if="project.basic_data?.number_of_participants"><dt>{{ $t('Number of participants') }}</dt><dd>{{ project.basic_data.number_of_participants }}</dd></div>
            <div v-if="project.basic_data?.state">
                <dt>{{ $t('Status') }}</dt>
                <dd>
                    <span class="pl-chip">
                        <span class="pl-chip__dot" :style="{ backgroundColor: project.basic_data.state.color }"></span>
                        {{ project.basic_data.state.name }}
                    </span>
                </dd>
            </div>
            <div v-if="project.basic_data?.categories?.length"><dt>{{ $t('Categories') }}</dt><dd>{{ project.basic_data.categories.map(c => c.name).join(', ') }}</dd></div>
            <div v-if="project.basic_data?.genres?.length"><dt>{{ $t('Genres') }}</dt><dd>{{ project.basic_data.genres.map(g => g.name).join(', ') }}</dd></div>
            <div v-if="project.basic_data?.sectors?.length"><dt>{{ $t('Sectors') }}</dt><dd>{{ project.basic_data.sectors.map(s => s.name).join(', ') }}</dd></div>
        </dl>
        <div v-if="project.basic_data?.description" class="pl-value" style="margin-top: 2mm">{{ project.basic_data.description }}</div>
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
        required: true,
    },
})
</script>

<style scoped>
</style>
