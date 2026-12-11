<template>
    <article
        class="group my-3 rounded-md border border-border-subtle bg-surface p-3 transition hover:shadow-xs focus-within:ring-2 focus-within:ring-accent-600 print:border print:shadow-none"
    >
        <div class="flex items-start justify-between gap-4">
            <!-- Left: drag handle + title/desc -->
            <div class="flex min-w-0 flex-1 items-start gap-3">
                <div class="drag-handle cursor-grab pt-0.5 text-text-subtle transition hover:text-text" v-tooltip.top="{ value: $t('Drag to reorder'), class: 'aw-tooltip' }">
                    <IconGripVertical class="h-5 w-5" />
                </div>
                <div class="min-w-0">
                    <h3 class="mb-0.5 break-words text-sm/5 font-semibold text-text">
                        {{ task.name }}
                    </h3>
                    <p v-if="task.description" class="break-words text-xs/[18px] text-text-muted">
                        {{ task.description }}
                    </p>
                </div>
            </div>

            <!-- Right: deadline info + actions -->
            <div class="flex shrink-0 items-center gap-3">
                <span
                    v-if="hasDeadlineDays"
                    class="flex items-center gap-x-1 rounded-md bg-surface-sunken px-1.5 py-0.5 text-[12px] text-text-muted"
                    :title="$t('Deadline: days after checklist creation')"
                >
                    <IconCalendarClock class="h-4 w-4 text-text-subtle" />
                    {{ $t('in {0} days', [task.deadline_days_after_creation]) }}
                </span>
                <div class="flex items-center gap-0.5">
                    <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="task.name" @click="openEditTaskModal = true" />
                    <SettingsRowAction icon="IconTrash" :label="$t('Delete')" :subject="task.name" danger @click="openDeleteTaskModal = true" />
                </div>
            </div>
        </div>

        <!-- Modals -->
        <AddEditTaskTemplateModal
            v-if="openEditTaskModal"
            :checklist-template-id="checklistTemplateId"
            :task-to-edit="task"
            @closed="openEditTaskModal = false"
        />

        <ConfirmDeleteModal
            v-if="openDeleteTaskModal"
            :title="$t('Delete task')"
            :description="$t('The task “{name}” is removed from this template.', {name: task.name})"
            :loading="deleting"
            @closed="openDeleteTaskModal = false"
            @delete="deleteTask"
        />
    </article>
</template>

<script setup>
import { IconGripVertical, IconCalendarClock } from '@tabler/icons-vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import AddEditTaskTemplateModal from '@/Pages/ChecklistTemplates/Components/AddEditTaskTemplateModal.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'

const props = defineProps({
    task: {
        type: Object,
        required: true
    },
    checklistTemplateId: {
        type: Number,
        required: true
    },
})

const openEditTaskModal = ref(false)
const openDeleteTaskModal = ref(false)

const hasDeadlineDays = computed(() =>
    props.task.deadline_days_after_creation !== null && props.task.deadline_days_after_creation !== undefined
)

const deleting = ref(false)

const deleteTask = () => {
    deleting.value = true
    router.delete(route('task_templates.destroy', { task_template: props.task.id }), {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            deleting.value = false
            openDeleteTaskModal.value = false
        },
    })
}
</script>
