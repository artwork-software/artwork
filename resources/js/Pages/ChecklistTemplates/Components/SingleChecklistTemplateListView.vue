<template>
    <div class="rounded-lg border border-border-subtle bg-surface">
        <!-- Kopf -->
        <div class="flex items-center gap-2 px-3 py-2.5">
            <button
                type="button"
                class="flex min-w-0 flex-1 items-center gap-3 text-left"
                :aria-expanded="expanded"
                @click="expanded = !expanded"
            >
                <PropertyIcon
                    :name="expanded ? 'IconChevronDown' : 'IconChevronRight'"
                    class="size-4 shrink-0 text-text-subtle"
                    aria-hidden="true"
                />
                <span class="min-w-0">
                    <span class="block truncate text-sm font-medium text-text">{{ checklist_template.name }}</span>
                    <span class="mt-0.5 block truncate text-xs text-text-subtle">
                        {{ $t('{count} tasks', {count: tasks.length}, tasks.length) }}
                        · {{ assignedUsersLabel }}
                        · {{ $t('Created on {date}', {date: checklist_template.created_at}) }}
                    </span>
                </span>
            </button>
            <div class="flex shrink-0 items-center gap-0.5 print:hidden">
                <UserPopoverTooltip lazy-load v-if="checklist_template.user" :user="checklist_template.user" height="6" width="6" class="mr-1 hidden sm:block" />
                <SettingsRowAction icon="IconCirclePlus" :label="$t('New task')" :subject="checklist_template.name" @click="openAddTaskModal = true" />
                <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="checklist_template.name" @click="showEditModal = true" />
                <SettingsRowAction icon="IconCopy" :label="$t('Duplicate')" :subject="checklist_template.name" :disabled="duplicating" @click="duplicateTemplate" />
                <SettingsRowAction icon="IconTrash" :label="$t('Delete')" :subject="checklist_template.name" danger @click="showDeleteModal = true" />
            </div>
        </div>

        <!-- Aufgaben -->
        <div v-if="expanded" class="border-t border-border-subtle px-3 pb-3">
            <draggable
                v-if="tasks.length > 0"
                v-model="tasks"
                item-key="id"
                handle=".drag-handle"
                ghost-class="opacity-50"
                @end="persistOrder"
            >
                <template #item="{ element }">
                    <SingleTaskTemplateInListView
                        :task="element"
                        :checklist-template-id="checklist_template.id"
                    />
                </template>
            </draggable>
            <SettingsListEmpty
                v-else
                class="mt-3"
                :text="$t('No tasks added yet')"
                action-label="New task"
                @action="openAddTaskModal = true"
            />
            <BaseUIButton
                v-if="tasks.length > 0"
                variant="ghost"
                size="sm"
                icon="IconCirclePlus"
                label="New task"
                @click="openAddTaskModal = true"
            />
        </div>
    </div>

    <EditChecklistTemplateModal
        v-if="showEditModal"
        :checklist-template="checklist_template"
        :other-names="otherNames"
        @closed="showEditModal = false"
    />

    <ConfirmDeleteModal
        v-if="showDeleteModal"
        :title="$t('Delete checklist template')"
        :description="$t('The checklist template “{name}” with {count} tasks is deleted permanently. This cannot be undone. Checklists already created from it stay unchanged.', {name: checklist_template.name, count: tasks.length}, tasks.length)"
        :loading="deleting"
        @closed="showDeleteModal = false"
        @delete="deleteTemplate"
    />

    <AddEditTaskTemplateModal
        v-if="openAddTaskModal"
        :checklist-template-id="checklist_template.id"
        @closed="onTaskModalClosed"
    />
</template>

<script setup>
import { router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import draggable from 'vuedraggable'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import UserPopoverTooltip from '@/Layouts/Components/UserPopoverTooltip.vue'
import SingleTaskTemplateInListView from '@/Pages/ChecklistTemplates/Components/SingleTaskTemplateInListView.vue'
import EditChecklistTemplateModal from '@/Pages/ChecklistTemplates/Components/EditChecklistTemplateModal.vue'
import AddEditTaskTemplateModal from '@/Pages/ChecklistTemplates/Components/AddEditTaskTemplateModal.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'

const props = defineProps({
    checklist_template: {
        type: Object,
        required: true
    },
    /** Namen der übrigen Vorlagen für die Dublettenprüfung beim Umbenennen */
    otherNames: {type: Array, default: () => []},
    initiallyExpanded: {type: Boolean, default: false},
})

const {t} = useI18n()

const expanded = ref(props.initiallyExpanded)
const showEditModal = ref(false)
const showDeleteModal = ref(false)
const openAddTaskModal = ref(false)
const deleting = ref(false)
const duplicating = ref(false)

watch(() => props.initiallyExpanded, (value) => {
    if (value) expanded.value = true
})

const assignedUsersLabel = computed(() => {
    const users = props.checklist_template.users ?? []
    if (users.length === 0) return t('No users assigned')
    const names = users.slice(0, 2).map((user) => `${user.first_name} ${user.last_name}`).join(', ')
    return users.length > 2 ? `${names} +${users.length - 2}` : names
})

// Nach dem Anlegen einer Aufgabe bleibt die Vorlage offen, damit die Aufgabe sichtbar ist
const onTaskModalClosed = () => {
    openAddTaskModal.value = false
    expanded.value = true
}

const tasks = ref([...(props.checklist_template.task_templates ?? [])])

watch(
    () => props.checklist_template.task_templates,
    (newTasks) => {
        tasks.value = [...(newTasks ?? [])]
    },
    { deep: true }
)

const persistOrder = () => {
    const previous = [...(props.checklist_template.task_templates ?? [])]
    const taskTemplates = tasks.value.map((task, index) => ({
        id: task.id,
        order: index
    }))

    router.put(route('task_templates.order'), { taskTemplates }, {
        preserveState: true,
        preserveScroll: true,
        // Abgelehntes Sortieren: die Liste zeigt wieder die gespeicherte Reihenfolge
        onError: () => { tasks.value = previous },
    })
}

const duplicateTemplate = () => {
    duplicating.value = true
    router.post(route('checklist_templates.duplicate', { checklistTemplate: props.checklist_template.id }), {}, {
        preserveScroll: true,
        onFinish: () => { duplicating.value = false },
    })
}

const deleteTemplate = () => {
    deleting.value = true
    router.delete(route('checklist_templates.destroy', { checklist_template: props.checklist_template.id }), {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false
            showDeleteModal.value = false
        },
    })
}
</script>
