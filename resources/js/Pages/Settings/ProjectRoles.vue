<template>
    <ProjectSettingsHeader
        title="Project roles"
        description="Define the roles that people and contacts can take on in a project team, and their order."
    >
        <template #actions>
            <BaseUIButton
                v-if="canEdit"
                variant="primary"
                icon="IconCirclePlus"
                label="Add Project Role"
                @click="openCreate"
            />
        </template>

        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.project.roles"
            title="What are project roles?"
            :paragraphs="[
                'Project roles are plain labels such as project management, technology or dramaturgy — they are independent of system permissions and do not grant any rights.',
                'You assign them per person in the project team. They are visible in the user profile and in the project role matrix export.',
                'If the option “CRM contacts in project team” is enabled, roles can also be assigned to CRM contacts in the team.',
            ]"
        />

        <ReadOnlyNotice v-if="!canEdit" class="mb-4" permission="Project settings" />

        <SettingsCard
            :title="$t('Project roles')"
            :description="$t('The order of this list is the order in which the roles are offered in the project team. Drag a role to move it.')"
            :count="localRoles.length"
        >
            <div v-if="needsSearch(localRoles)" class="max-w-md">
                <BaseInput
                    id="project-role-search"
                    v-model="query"
                    label="Search project roles"
                    :show-label="false"
                    :placeholder="$t('Search project roles')"
                    is-small
                />
            </div>

            <draggable
                v-if="visibleRoles.length > 0"
                v-model="draggableRoles"
                item-key="id"
                handle=".drag-handle"
                ghost-class="opacity-50"
                tag="ul"
                class="divide-y divide-border-subtle border-y border-border-subtle"
                :class="needsSearch(localRoles) ? 'mt-4' : ''"
                :disabled="!canEdit || filtered || reordering"
                @end="persistOrder"
            >
                <template #item="{ element: projectRole }">
                    <SettingsRow
                        :name="projectRole.name"
                        icon="IconUserStar"
                        :sortable="canEdit ? !filtered : null"
                        :clickable="canEdit"
                        :data-project-role-row="projectRole.id"
                        @open="openEdit(projectRole)"
                    >
                        <template #meta>
                            <span>{{ usageText(projectRole) }}</span>
                        </template>
                        <template v-if="canEdit" #actions>
                            <SettingsRowAction
                                icon="IconEdit"
                                :label="$t('Rename')"
                                :subject="projectRole.name"
                                @click="openEdit(projectRole)"
                            />
                            <SettingsRowAction
                                icon="IconTrash"
                                :label="$t('Delete')"
                                :subject="projectRole.name"
                                danger
                                @click="deleting = projectRole"
                            />
                        </template>
                    </SettingsRow>
                </template>
            </draggable>

            <SettingsListEmpty
                v-else
                :class="needsSearch(localRoles) ? 'mt-4' : ''"
                :text="$t('No project roles yet.')"
                :filtered-text="$t('No project role matches your search.')"
                :filtered="filtered"
                :action-label="canEdit ? 'Add Project Role' : ''"
                @reset="query = ''"
                @action="openCreate"
            />

            <p v-if="filtered && visibleRoles.length > 0" class="mt-3 text-xs text-text-subtle">
                {{ $t('{shown} of {total} entries', {shown: visibleRoles.length, total: localRoles.length}) }}
                · {{ $t('The order can only be changed without search and filter.') }}
            </p>
        </SettingsCard>

        <SettingsCard
            class="mt-4"
            :title="$t('Assign document requests automatically')"
            :description="$t('If exactly one person in the project team holds this role, a new document request for the project suggests that person under &quot;Assign to user&quot;. The suggestion can be changed or removed there. With no or several such persons the field stays empty.')"
        >
            <div class="max-w-md">
                <BaseCombobox
                    :model-value="autoAssignRoleId ?? NO_AUTO_ASSIGN_ROLE"
                    :items="autoAssignRoleOptions"
                    option-key="id"
                    option-label="name"
                    :label="$t('Project role')"
                    :disabled="!canEdit || savingAutoAssignRole"
                    @update:model-value="saveAutoAssignRole"
                />
            </div>
        </SettingsCard>

        <SettingsNameModal
            v-if="editing"
            :key="editing.projectRole?.id ?? 'new'"
            :title="editing.projectRole ? 'Edit project role' : 'Add Project Role'"
            :initial-name="editing.projectRole?.name ?? ''"
            :other-names="namesExcept(localRoles, editing.projectRole?.id ?? null)"
            :error="form.errors.name ?? ''"
            :processing="form.processing"
            @save="save"
            @close="closeEditing"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete project role')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteRole"
            @closed="closeDeleting"
        />
    </ProjectSettingsHeader>
</template>

<script setup>
import {computed, ref, watch} from 'vue'
import {router, useForm, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import draggable from 'vuedraggable'
import ProjectSettingsHeader from '@/Pages/Settings/Components/ProjectSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import ReadOnlyNotice from '@/Artwork/Feedback/ReadOnlyNotice.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import SettingsNameModal from '@/Artwork/Settings/SettingsNameModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCombobox from '@/Artwork/Inputs/BaseCombobox.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {usePermission} from '@/Composeables/Permission.js'
import {showAppToast, toastValidationErrors} from '@/Helper/appToast.js'
import {matchesQuery, namesExcept} from '@/Artwork/Settings/settingsList.js'
import {idsInOrder, needsSearch, orderChanged} from '@/Pages/Settings/ProjectSettingComponents/masterDataLists.js'

/**
 * Projekt-Einstellungen, Reiter „Projektrollen“: sortierbare Zeilenliste mit Verwendungszahl.
 */
defineOptions({name: 'ProjectRoles'})

const props = defineProps({
    /** Rollen in ihrer Reihenfolge, je Rolle mit usage_count (Zahl der Teamzuordnungen) */
    projectRoles: {type: Array, required: true},
    /** Rolle, deren einzige Inhaber*in neue Dokumentenanfragen automatisch erhält (null = aus) */
    documentRequestAutoAssignRoleId: {type: Number, default: null},
})

// --- Dokumentenanfragen automatisch zuweisen: speichert sofort ---------------------------------
const NO_AUTO_ASSIGN_ROLE = 'none'
const {t: translateOption} = useI18n()
const autoAssignRoleId = ref(props.documentRequestAutoAssignRoleId)
const savingAutoAssignRole = ref(false)
const autoAssignRoleOptions = computed(() => [
    {id: NO_AUTO_ASSIGN_ROLE, name: translateOption('No automatic assignment')},
    ...props.projectRoles.map((projectRole) => ({id: projectRole.id, name: projectRole.name})),
])

function saveAutoAssignRole(value) {
    const previous = autoAssignRoleId.value
    autoAssignRoleId.value = value === NO_AUTO_ASSIGN_ROLE ? null : Number(value)
    savingAutoAssignRole.value = true
    router.patch(
        route('project-roles.document-request-auto-assign'),
        {project_role_id: autoAssignRoleId.value},
        {
            preserveScroll: true,
            onError: () => { autoAssignRoleId.value = previous },
            onFinish: () => { savingAutoAssignRole.value = false },
        }
    )
}

watch(() => props.documentRequestAutoAssignRoleId, (value) => { autoAssignRoleId.value = value })

const {t} = useI18n()
const {can, hasAdminRole} = usePermission(usePage().props)
const canEdit = computed(() => hasAdminRole() || can('change project settings'))

// --- Liste ----------------------------------------------------------------------------------
// Lokale Kopie für das Sortieren per Ziehen, nach jeder Server-Antwort neu aufgebaut
const localRoles = ref([...props.projectRoles])
watch(() => props.projectRoles, (value) => {
    localRoles.value = [...(value ?? [])]
})

const query = ref('')
const filtered = computed(() => query.value.trim() !== '')
const visibleRoles = computed(() => matchesQuery(localRoles.value, query.value))

/** Die Liste für vuedraggable. Geschrieben wird nur ungefiltert: dann ist sie die ganze Reihenfolge. */
const draggableRoles = computed({
    get: () => visibleRoles.value,
    set: (value) => {
        if (!filtered.value) {
            localRoles.value = value
        }
    },
})

function usageText(projectRole) {
    const count = projectRole.usage_count ?? 0
    return count > 0
        ? t('Assigned in {count} project teams', {count}, count)
        : t('Not assigned in any project team yet')
}

// --- Reihenfolge ----------------------------------------------------------------------------
const reordering = ref(false)

function restoreServerOrder() {
    localRoles.value = [...props.projectRoles]
}

function persistOrder() {
    if (filtered.value || !orderChanged(props.projectRoles, localRoles.value)) {
        return
    }
    let saved = false
    router.patch(route('project-roles.reorder'), {ids: idsInOrder(localRoles.value)}, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            reordering.value = true
        },
        onSuccess: () => {
            saved = true
        },
        onError: () => showAppToast('error', t('The order could not be saved.')),
        // Abgelehnt oder nicht angekommen: die Liste zeigt wieder die Reihenfolge des Servers
        onFinish: () => {
            reordering.value = false
            if (!saved) {
                restoreServerOrder()
            }
        },
    })
}

// --- Anlegen und Umbenennen -----------------------------------------------------------------
const editing = ref(null)
const form = useForm({name: ''})

function openCreate() {
    form.clearErrors()
    editing.value = {projectRole: null}
}

function openEdit(projectRole) {
    form.clearErrors()
    editing.value = {projectRole}
}

function closeEditing() {
    editing.value = null
    form.clearErrors()
}

function save({name}) {
    if (form.processing || !editing.value) return
    form.name = name
    const options = {
        preserveScroll: true,
        onSuccess: closeEditing,
        onError: (errors) => {
            if (!errors?.name) {
                toastValidationErrors(errors)
            }
        },
    }
    if (editing.value.projectRole) {
        form.patch(route('project-roles.update', {project_role: editing.value.projectRole.id}), options)
        return
    }
    form.post(route('project-roles.store'), options)
}

// --- Löschen --------------------------------------------------------------------------------
const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const count = deleting.value.usage_count ?? 0
    const text = t('The project role “{name}” is deleted permanently.', {name: deleting.value.name})
    return count > 0
        ? text + ' ' + t('It is removed from {count} project team assignments.', {count}, count)
        : text + ' ' + t('It is not assigned in any project team.')
})

function closeDeleting() {
    if (!deletingInProgress.value) {
        deleting.value = null
    }
}

function deleteRole() {
    if (!deleting.value || deletingInProgress.value) return
    let deleted = false
    router.delete(route('project-roles.destroy', {project_role: deleting.value.id}), {
        preserveScroll: true,
        onStart: () => {
            deletingInProgress.value = true
        },
        onSuccess: () => {
            deleted = true
        },
        onError: (errors) => toastValidationErrors(errors, 'The entry could not be deleted.'),
        onFinish: () => {
            deletingInProgress.value = false
            // Bei einem Fehler bleibt der Dialog offen: erneut versuchen oder abbrechen
            if (deleted) {
                deleting.value = null
            }
        },
    })
}
</script>
