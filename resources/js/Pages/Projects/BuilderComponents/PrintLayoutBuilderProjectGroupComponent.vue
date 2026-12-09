<template>
    <!-- Ohne Gruppe nichts drucken; vorher stand hier jedes Projekt mit „gehört zur Gruppe“ samt ALLER Gruppen -->
    <div v-if="project?.is_group ? project?.projectsOfGroup?.length > 0 : project?.group?.length > 0" class="pl-field">
        <div class="pl-label">{{ project?.is_group ? $t('Projects of this group') : $t('This Project is part of the group') }}</div>
        <div class="pl-chips">
            <span v-for="groupProject in (project?.is_group ? project?.projectsOfGroup : project?.group)" :key="groupProject.id" class="pl-chip">
                {{ groupProject?.name }}
            </span>
        </div>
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
