<template>
    <ArtworkBaseModal
        :title="taskToEdit ? 'Edit task' : 'New task'"
        :description="taskToEdit ? '' : 'Create a new task for this checklist template.'"
        modal-size="sm:max-w-lg"
        @close="$emit('closed', true)"
    >
        <form id="task-template-form" class="space-y-4" @submit.prevent="submit">
            <BaseInput
                id="taskTemplateName"
                v-model="form.name"
                label="Task"
                required
                :error="form.errors.name ?? ''"
            />
            <BaseTextarea
                id="taskTemplateDescription"
                v-model="form.description"
                label="Comment"
                :rows="3"
            />
            <p v-if="form.errors.description" class="text-xs text-danger" role="alert">{{ form.errors.description }}</p>
            <div>
                <BaseInput
                    id="taskTemplateDeadlineDays"
                    v-model="form.deadline_days_after_creation"
                    type="number"
                    min="0"
                    label="Deadline: days after checklist creation"
                    :error="form.errors.deadline_days_after_creation ?? ''"
                />
                <p class="mt-1 text-xs text-text-subtle">
                    {{ $t('Leave empty for no deadline. The deadline is set automatically when a checklist is created from this template.') }}
                </p>
            </div>
        </form>
        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="form.processing" @click="$emit('closed', true)" />
            <BaseUIButton
                variant="primary"
                type="submit"
                form="task-template-form"
                :label="taskToEdit ? 'Save' : 'Add'"
                icon="IconCheck"
                :disabled="form.name.trim() === ''"
                :processing="form.processing"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { useForm } from '@inertiajs/vue3'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseTextarea from '@/Artwork/Inputs/BaseTextarea.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'

const props = defineProps({
    checklistTemplateId: {
        type: Number,
        required: true
    },
    taskToEdit: {
        type: Object,
        required: false
    },
})

const emits = defineEmits(['closed'])

const form = useForm({
    name: props.taskToEdit ? props.taskToEdit.name : '',
    description: props.taskToEdit ? props.taskToEdit.description : '',
    deadline_days_after_creation: props.taskToEdit && props.taskToEdit.deadline_days_after_creation !== undefined
        ? props.taskToEdit.deadline_days_after_creation
        : null,
    checklist_template_id: props.checklistTemplateId,
})

const normalizedDays = () => {
    const value = form.deadline_days_after_creation
    if (value === '' || value === null || value === undefined) {
        return null
    }
    const parsed = parseInt(value, 10)
    return Number.isNaN(parsed) ? null : parsed
}

const submit = () => {
    if (form.name.trim() === '' || form.processing) return

    form.deadline_days_after_creation = normalizedDays()

    const options = {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => emits('closed'),
    }

    if (props.taskToEdit) {
        form.patch(route('task_templates.update', { task_template: props.taskToEdit.id }), options)
        return
    }
    form.post(route('task_templates.store'), options)
}
</script>
