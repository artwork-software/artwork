<template>
    <div>
        <div class="pl-label">{{ $t('Project team') }}</div>
        <div v-if="project.team?.length > 0 || project.teamCrmContacts?.length > 0" class="pl-people">
            <div v-for="(user, index) in project.team" :key="index" class="pl-person">
                <img class="pl-person__avatar" :src="user.profile_photo_url" alt="" />
                <span class="pl-strong">{{ user.full_name }}</span>
            </div>
            <!-- CRM-Kontakte im Team: Farbpunkt und Typ kennzeichnen die Herkunft aus dem CRM -->
            <div v-for="contact in (project.teamCrmContacts ?? [])" :key="`crm-${contact.id}`" class="pl-person">
                <img class="pl-person__avatar" :style="{ boxShadow: `0 0 0 1.5px ${contact.contact_type?.color || '#6b7280'}` }" :src="contact.profile_photo_url" alt="" />
                <span>
                    <span class="pl-strong">{{ contact.display_name }}</span>
                    <span v-if="contact.contact_type" class="pl-muted"> · {{ $t(contact.contact_type.name) }}</span>
                </span>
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
