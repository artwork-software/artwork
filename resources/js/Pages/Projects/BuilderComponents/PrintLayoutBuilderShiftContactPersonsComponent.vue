<template>
    <div>
        <div class="pl-label">{{ $t('Contact persons') }}</div>
        <div v-if="project.shift_contact?.length > 0" class="pl-people">
            <div v-for="(user, index) in project.shift_contact" :key="index" class="pl-person">
                <img class="pl-person__avatar" :src="user.profile_photo_url" alt="" />
                <span class="pl-strong">{{ user.full_name }}</span>
            </div>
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
