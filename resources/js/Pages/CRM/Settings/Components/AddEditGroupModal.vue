<template>
    <ArtworkBaseModal
        :title="propertyGroup ? 'Edit property group' : 'New property group'"
        description="Organize properties into groups."
        @close="$emit('close')"
    >
        <div class="space-y-4">
            <div class="flex items-center gap-x-3">
                <IconSelector
                    :current-icon="form.icon"
                    @update:modelValue="(icon) => form.icon = icon"
                />
                <div class="w-full">
                    <BaseInput id="group_name" v-model="form.name" label="Name" required :error="nameError" />
                </div>
            </div>
            <BaseCheckbox id="group_confidential" v-model="form.is_confidential" :label="$t('Confidential')" />
            <p v-if="form.errors.is_confidential" class="text-xs text-danger" role="alert">{{ form.errors.is_confidential }}</p>

            <!-- Effect of confidentiality -->
            <SettingsGuideBanner
                v-if="form.is_confidential"
                variant="static"
                title="Confidential group"
                :paragraphs="confidentialInfoParagraphs"
            />

            <!-- Permissions section when confidential -->
            <div v-if="form.is_confidential" class="rounded-xl border border-border-subtle bg-white p-4">
                <div class="mb-3 text-sm font-bold text-text">
                    {{ $t('Manage access') }}
                </div>

                <div class="relative">
                    <BaseInput
                        :label="$t('Search for teams and/or users')"
                        v-model="searchQuery"
                        id="searchUsersAndDepartments"
                        @input="searchUsersAndDepartments"
                    />

                    <div
                        v-if="hasSearchResults"
                        class="absolute z-10 mt-1 w-full max-h-60 overflow-auto rounded-lg border border-border-subtle bg-white text-sm shadow-lg"
                    >
                        <div class="divide-y divide-border-subtle">
                            <div
                                v-for="(user, idx) in searchResults.users"
                                :key="'u_' + idx"
                                class="px-4 py-2 hover:bg-surface-sunken cursor-pointer flex items-center gap-2"
                                @click="addUser(user)"
                            >
                                <img :src="user.profile_photo_url" :alt="user.first_name" class="h-8 w-8 rounded-full object-cover" />
                                <span class="truncate">{{ user.first_name }} {{ user.last_name }}</span>
                            </div>
                            <div
                                v-for="(department, idx) in searchResults.departments"
                                :key="'d_' + idx"
                                class="px-4 py-2 hover:bg-surface-sunken cursor-pointer flex items-center gap-2"
                                @click="addDepartment(department)"
                            >
                                <TeamIconCollection :iconName="department.svg_name" :alt="department.name" class="h-8 w-8" />
                                <span class="truncate">{{ department.name }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Assigned users/departments list -->
                <div v-if="permissions.length > 0" class="mt-4 space-y-2">
                    <div
                        v-for="(perm, idx) in permissions"
                        :key="perm.permissionable_type + '_' + perm.permissionable_id"
                        class="flex items-center justify-between rounded-lg border-b border-border-subtle pb-2"
                    >
                        <div class="flex items-center gap-3 min-w-0">
                            <img
                                v-if="perm._display.type === 'user'"
                                class="h-10 w-10 rounded-full object-cover flex-shrink-0"
                                :src="perm._display.photo"
                                alt=""
                            />
                            <TeamIconCollection
                                v-else
                                :iconName="perm._display.svg_name"
                                :alt="perm._display.name"
                                class="h-10 w-10 flex-shrink-0"
                            />
                            <span class="text-sm font-medium text-text truncate">{{ perm._display.name }}</span>
                        </div>
                        <div class="flex items-center gap-4 flex-shrink-0">
                            <BaseCheckbox :id="`group_perm_view_${idx}`" v-model="permissions[idx].can_view" :label="$t('Can view')" />
                            <BaseCheckbox :id="`group_perm_edit_${idx}`" v-model="permissions[idx].can_edit" :label="$t('Can edit')" />
                            <SettingsRowAction icon="IconX" :label="$t('Remove')" :subject="perm._display.name" danger @click="removePermission(idx)" />
                        </div>
                    </div>
                </div>
                <p v-if="permissionsError" class="mt-3 text-xs text-danger" role="alert">{{ permissionsError }}</p>
            </div>
        </div>
        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="form.processing" @click="$emit('close')" />
            <BaseUIButton
                variant="primary"
                :label="propertyGroup ? 'Save' : 'Create'"
                icon="IconCheck"
                :disabled="!canSave"
                :processing="form.processing"
                @click="submit"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { useForm } from '@inertiajs/vue3'
import axios from 'axios'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import IconSelector from '@/Components/Icon/IconSelector.vue'
import TeamIconCollection from '@/Layouts/Components/TeamIconCollection.vue'
import { useTranslation } from '@/Composeables/Translation.js'
import { isNameTaken, succeededWithoutError } from '@/Pages/CRM/Settings/crmSettingsTools.js'

const $t = useTranslation()

const props = defineProps({
    propertyGroup: { type: Object, default: null },
    /** Namen der übrigen Gruppen für die Dublettenprüfung */
    otherNames: { type: Array, default: () => [] },
})

const emit = defineEmits(['close'])

const confidentialInfoParagraphs = [
    'Confidential groups are only visible to CRM managers and to the people and teams you authorize below.',
    'Can view shows the group, Can edit also unlocks its fields for editing.',
    'External accesses never see confidential groups.',
]

const USER_TYPE = 'Artwork\\Modules\\User\\Models\\User'
const DEPARTMENT_TYPE = 'Artwork\\Modules\\Department\\Models\\Department'

const form = useForm({
    name: props.propertyGroup?.name ?? '',
    icon: props.propertyGroup?.icon ?? '',
    is_confidential: props.propertyGroup?.is_confidential ?? false,
})

const nameError = computed(() => (
    isNameTaken(props.otherNames, form.name, props.propertyGroup?.name ?? '')
        ? $t('An entry with this name already exists.')
        : form.errors.name
))
const canSave = computed(() => form.name.trim() !== ''
    && !isNameTaken(props.otherNames, form.name, props.propertyGroup?.name ?? '')
    && !form.processing)

// Fehler zu einzelnen Freigaben (permissions.0.permissionable_id …) gesammelt unter der Liste
const permissionsError = computed(() => Object.entries(form.errors)
    .find(([field]) => field === 'permissions' || field.startsWith('permissions.'))?.[1] ?? '')

// Initialize permissions from existing data
const permissions = ref(buildInitialPermissions())

function buildInitialPermissions() {
    if (!props.propertyGroup?.permissions) return []
    return props.propertyGroup.permissions.map((p) => ({
        permissionable_type: p.permissionable_type,
        permissionable_id: p.permissionable_id,
        can_view: p.can_view ?? false,
        can_edit: p.can_edit ?? false,
        _display: buildDisplayFromPermission(p),
    }))
}

function buildDisplayFromPermission(p) {
    const entity = p.permissionable
    if (p.permissionable_type === USER_TYPE) {
        return {
            type: 'user',
            name: entity ? `${entity.first_name} ${entity.last_name}` : `User #${p.permissionable_id}`,
            photo: entity?.profile_photo_url ?? '',
        }
    }
    return {
        type: 'department',
        name: entity?.name ?? `Department #${p.permissionable_id}`,
        svg_name: entity?.svg_name ?? '',
    }
}

// Search
const searchQuery = ref('')
const searchResults = reactive({ users: [], departments: [] })

const hasSearchResults = computed(() => searchResults.users.length > 0 || searchResults.departments.length > 0)

async function searchUsersAndDepartments() {
    const q = searchQuery.value?.trim()
    if (!q) {
        searchResults.users = []
        searchResults.departments = []
        return
    }
    try {
        const { data } = await axios.get(route('users_departments.search'), { params: { query: q } })
        searchResults.users = data.users ?? []
        searchResults.departments = data.departments ?? []
    } catch {
        searchResults.users = []
        searchResults.departments = []
    }
}

function addUser(user) {
    if (permissions.value.some((p) => p.permissionable_type === USER_TYPE && p.permissionable_id === user.id)) return
    permissions.value.push({
        permissionable_type: USER_TYPE,
        permissionable_id: user.id,
        can_view: true,
        can_edit: false,
        _display: {
            type: 'user',
            name: `${user.first_name} ${user.last_name}`,
            photo: user.profile_photo_url,
        },
    })
    resetSearch()
}

function addDepartment(department) {
    if (permissions.value.some((p) => p.permissionable_type === DEPARTMENT_TYPE && p.permissionable_id === department.id)) return
    permissions.value.push({
        permissionable_type: DEPARTMENT_TYPE,
        permissionable_id: department.id,
        can_view: true,
        can_edit: false,
        _display: {
            type: 'department',
            name: department.name,
            svg_name: department.svg_name,
        },
    })
    resetSearch()
}

function removePermission(idx) {
    permissions.value.splice(idx, 1)
}

function resetSearch() {
    searchQuery.value = ''
    searchResults.users = []
    searchResults.departments = []
}

const submit = () => {
    if (!canSave.value) {
        return
    }
    const permissionsData = form.is_confidential
        ? permissions.value.map(({ _display, ...rest }) => rest)
        : []

    const payload = {
        ...form.data(),
        name: form.name.trim(),
        permissions: permissionsData,
    }
    // Abgelehnt mit Fehler-Flash (z. B. Systemgruppe): Dialog bleibt offen, die Meldung kommt als Toast
    const options = {
        preserveScroll: true,
        onSuccess: (page) => {
            if (succeededWithoutError(page)) {
                emit('close')
            }
        },
    }

    if (props.propertyGroup) {
        form.transform(() => payload).patch(route('crm.groups.update', props.propertyGroup.id), options)
    } else {
        form.transform(() => payload).post(route('crm.groups.store'), options)
    }
}
</script>
