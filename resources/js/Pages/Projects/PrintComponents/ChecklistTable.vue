<template>
    <div>
        <div class="pl-label">{{ $t('All Checklists') }}</div>
        <div v-for="checklist in [...(project.public_all_checklists ?? []), ...(project.private_all_checklists ?? [])]" :key="checklist.id" class="pl-block" style="margin-bottom: 2.5mm">
            <div class="pl-subheading">{{ checklist.name }}</div>
        <table class="pl-table">
            <thead>
                <tr>
                    <th scope="col">{{ $t('Task') }}</th>
                    <th scope="col">{{ $t('Done at') }}</th>
                    <th scope="col">{{ $t('Completed by') }}</th>
                    <th scope="col">{{ $t('Deadline') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="task in checklist.tasks" :key="task.id">
                    <td>{{ task.done ? '☑' : '☐' }} {{ task.name }}</td>
                    <td class="pl-nowrap">{{ task.done ? task?.done_at : '–' }}</td>
                    <td>{{ task.done_by_user?.full_name }}</td>
                    <td class="pl-nowrap">{{ task.deadline }}</td>
                </tr>
            </tbody>
        </table>
        </div>
    </div>
</template>

<script setup>

const props = defineProps({
    project: {
        type: Object,
        required: true
    }
})

</script>

<style scoped>

</style>