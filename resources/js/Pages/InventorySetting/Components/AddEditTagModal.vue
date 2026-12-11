<template>
    <ArtworkBaseModal
        :title="tag?.id ? 'Edit tag' : 'Add tag'"
        :description="tag?.id ? 'Edit the tag and its settings.' : 'Create a new tag and assign it to a group.'"
        modal-size="sm:max-w-2xl"
        @close="$emit('close')"
    >
        <form :id="formId" class="space-y-5" @submit.prevent="submit">
            <div>
                <div class="flex items-end gap-3">
                    <ColorPickerComponent :color="form.color" @update-color="onColorChange" />
                    <BaseInput
                        :id="formId + '-name'"
                        v-model="form.name"
                        label="Tag name"
                        required
                        :error="nameError"
                    />
                </div>
                <p v-if="form.errors.color" class="mt-1 text-xs text-danger">{{ form.errors.color }}</p>
            </div>

            <div>
                <ArtworkBaseListbox
                    v-model="selectedGroup"
                    :items="groupOptions"
                    label="Tag group"
                    option-label="name"
                    option-key="key"
                    by="key"
                    :search-keys="['name']"
                />
                <p v-if="form.errors.inventory_tag_group_id" class="mt-1 text-xs text-danger">
                    {{ form.errors.inventory_tag_group_id }}
                </p>
                <p v-else class="mt-1 text-xs text-text-subtle">
                    {{ $t('Groups help to structure tags in the filter sidebar.') }}
                </p>
            </div>

            <div class="space-y-4 rounded-md border border-border-subtle p-4">
                <ArtworkBaseToggle
                    :id="formId + '-restricted'"
                    v-model="form.has_restricted_permissions"
                    :label="$t('Restrict editing of this tag')"
                    :description="$t('Only the selected users and departments may edit articles with this tag. Without restriction every user with access to the inventory can use this tag.')"
                />

                <template v-if="form.has_restricted_permissions">
                    <div class="relative">
                        <BaseInput
                            :id="formId + '-permitted-search'"
                            v-model="searchQuery"
                            label="Search for teams and/or users"
                            :placeholder="$t('Type to search for users or departments...')"
                        />
                        <div
                            v-if="searchQuery.trim() !== '' && searched"
                            class="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-lg border border-border-subtle bg-surface py-1 text-sm shadow-overlay"
                        >
                            <template v-if="searchResult.users.length > 0">
                                <p class="px-3 py-1 text-[11px] font-semibold uppercase tracking-wide text-text-subtle">
                                    {{ $t('Users') }}
                                </p>
                                <button
                                    v-for="user in searchResult.users"
                                    :key="'user-' + user.id"
                                    type="button"
                                    class="flex w-full items-center gap-2 px-3 py-1.5 text-left hover:bg-surface-sunken"
                                    @click="addUser(user)"
                                >
                                    <img
                                        :src="user.profile_photo_url"
                                        alt=""
                                        class="size-7 rounded-full object-cover ring-1 ring-border-subtle"
                                    />
                                    <span class="min-w-0 truncate text-sm text-text">{{ user.first_name }} {{ user.last_name }}</span>
                                </button>
                            </template>
                            <template v-if="searchResult.departments.length > 0">
                                <p class="px-3 py-1 text-[11px] font-semibold uppercase tracking-wide text-text-subtle">
                                    {{ $t('Departments') }}
                                </p>
                                <button
                                    v-for="department in searchResult.departments"
                                    :key="'department-' + department.id"
                                    type="button"
                                    class="flex w-full items-center gap-2 px-3 py-1.5 text-left hover:bg-surface-sunken"
                                    @click="addDepartment(department)"
                                >
                                    <TeamIconCollection :icon-name="department.svg_name" :alt="department.name" class="size-7" />
                                    <span class="min-w-0 truncate text-sm text-text">{{ department.name }}</span>
                                </button>
                            </template>
                            <p
                                v-if="searchResult.users.length === 0 && searchResult.departments.length === 0"
                                class="px-3 py-2 text-xs text-text-subtle"
                            >
                                {{ $t('No results found for your search.') }}
                            </p>
                        </div>
                    </div>

                    <div>
                        <p class="mb-1 font-lexend text-xs font-medium text-text">
                            {{ $t('Permitted users and departments') }}
                            <span class="font-normal tabular-nums text-text-subtle">{{ selectedUsers.length + selectedDepartments.length }}</span>
                        </p>
                        <div class="flex min-h-9 flex-wrap items-center gap-1.5 rounded-md border border-dashed border-border px-2 py-1.5">
                            <BaseChip v-for="user in selectedUsers" :key="'selected-user-' + user.id" variant="accent">
                                <span class="max-w-40 truncate">{{ user.first_name }} {{ user.last_name }}</span>
                                <button
                                    type="button"
                                    class="rounded-full hover:text-danger"
                                    :aria-label="$t('Remove') + ': ' + user.first_name + ' ' + user.last_name"
                                    @click="removeUser(user.id)"
                                >
                                    <PropertyIcon name="IconX" class="size-3.5" aria-hidden="true" />
                                </button>
                            </BaseChip>
                            <BaseChip v-for="department in selectedDepartments" :key="'selected-department-' + department.id" variant="success">
                                <span class="max-w-40 truncate">{{ department.name }}</span>
                                <button
                                    type="button"
                                    class="rounded-full hover:text-danger"
                                    :aria-label="$t('Remove') + ': ' + department.name"
                                    @click="removeDepartment(department.id)"
                                >
                                    <PropertyIcon name="IconX" class="size-3.5" aria-hidden="true" />
                                </button>
                            </BaseChip>
                            <span v-if="incomplete" class="text-xs text-text-subtle">
                                {{ $t('Nobody selected yet.') }}
                            </span>
                        </div>
                        <p v-if="permittedError" class="mt-1 text-xs text-danger" data-tag-permitted-error>
                            {{ permittedError }}
                        </p>
                    </div>
                </template>
            </div>
        </form>
        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="form.processing" @click="$emit('close')" />
            <BaseUIButton
                variant="primary"
                type="submit"
                :form="formId"
                label="Save"
                icon="IconCheck"
                :disabled="!canSave"
                :processing="form.processing"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch} from 'vue'
import {useForm} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import axios from 'axios'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import ColorPickerComponent from '@/Components/Globale/ColorPickerComponent.vue'
import TeamIconCollection from '@/Layouts/Components/TeamIconCollection.vue'
import {isDuplicateName} from '@/Artwork/Settings/settingsList.js'
import {restrictionIsIncomplete} from '@/Pages/InventorySetting/Components/Tags/tagList.js'

const props = defineProps({
    /** Tag zum Bearbeiten, null beim Anlegen */
    tag: {type: Object, default: null},
    tagGroups: {type: Array, default: () => []},
    /** Vorbelegte Gruppe beim Anlegen aus einer Gruppe heraus */
    initialGroupId: {type: Number, default: null},
    /** Namen der übrigen Tags für die Dublettenprüfung */
    otherNames: {type: Array, default: () => []},
})

const emit = defineEmits(['close'])

const {t} = useI18n()
const formId = `inventory-tag-${Math.random().toString(36).slice(2, 9)}`

const form = useForm({
    id: props.tag?.id ?? null,
    name: props.tag?.name ?? '',
    color: props.tag?.color || '#3073AE',
    has_restricted_permissions: Boolean(props.tag?.has_restricted_permissions),
    permission_mode: props.tag?.permission_mode || 'restricted_edit',
    inventory_tag_group_id: null,
    user_ids: [],
    department_ids: [],
})

// Die Auswahl der Gruppe lebt außerhalb des Formulars: so bleibt sie nach einem abgelehnten
// Speichern stehen, an den Server geht nur die ID.
const NO_GROUP = {key: 'none', id: null, name: t('No group')}
const groupOptions = computed(() => [
    NO_GROUP,
    ...props.tagGroups.map((group) => ({key: 'group-' + group.id, id: group.id, name: group.name})),
])
const startGroupId = props.tag?.id ? (props.tag.inventory_tag_group_id ?? null) : props.initialGroupId
const selectedGroup = ref(groupOptions.value.find((option) => option.id === startGroupId) ?? NO_GROUP)

const selectedUsers = ref([...(props.tag?.allowed_users ?? [])])
const selectedDepartments = ref([...(props.tag?.allowed_departments ?? [])])

const duplicate = computed(() => isDuplicateName(props.otherNames, form.name))
const nameError = computed(() => {
    if (duplicate.value) return t('A tag with this name already exists.')
    if (form.name.length > 255) return t('The name is too long.')
    return form.errors.name ?? ''
})

const incomplete = computed(() => restrictionIsIncomplete(
    form.has_restricted_permissions,
    selectedUsers.value,
    selectedDepartments.value,
))
const permittedError = computed(() => {
    if (incomplete.value) {
        return t('A restricted tag needs at least one user or department that may use it.')
    }
    return form.errors.user_ids ?? form.errors.department_ids ?? ''
})

const canSave = computed(() => form.name.trim() !== ''
    && form.name.length <= 255
    && !duplicate.value
    && !incomplete.value)

onMounted(() => nextTick(() => document.getElementById(formId + '-name')?.focus()))

// --- Suche nach Berechtigten -------------------------------------------------------------
const searchQuery = ref('')
const searched = ref(false)
const searchResult = reactive({users: [], departments: []})
let searchTimer = null
let searchRun = 0

function resetSearch() {
    searchQuery.value = ''
    searched.value = false
    searchResult.users = []
    searchResult.departments = []
}

watch(searchQuery, (value) => {
    clearTimeout(searchTimer)
    const query = value.trim()
    if (query === '') {
        searched.value = false
        return
    }
    searchTimer = setTimeout(async () => {
        const run = ++searchRun
        try {
            const {data} = await axios.get(route('users_departments.search'), {params: {query}})
            if (run !== searchRun) return
            const userIds = new Set(selectedUsers.value.map((user) => user.id))
            const departmentIds = new Set(selectedDepartments.value.map((department) => department.id))
            searchResult.users = (data.users ?? []).filter((user) => !userIds.has(user.id))
            searchResult.departments = (data.departments ?? []).filter((department) => !departmentIds.has(department.id))
        } catch (e) {
            if (run !== searchRun) return
            searchResult.users = []
            searchResult.departments = []
        }
        searched.value = true
    }, 250)
})

onBeforeUnmount(() => clearTimeout(searchTimer))

function addUser(user) {
    if (!selectedUsers.value.some((entry) => entry.id === user.id)) {
        selectedUsers.value.push(user)
    }
    form.clearErrors('user_ids')
    resetSearch()
}

function addDepartment(department) {
    if (!selectedDepartments.value.some((entry) => entry.id === department.id)) {
        selectedDepartments.value.push(department)
    }
    form.clearErrors('user_ids', 'department_ids')
    resetSearch()
}

function removeUser(id) {
    selectedUsers.value = selectedUsers.value.filter((user) => user.id !== id)
}

function removeDepartment(id) {
    selectedDepartments.value = selectedDepartments.value.filter((department) => department.id !== id)
}

function onColorChange(color) {
    const value = typeof color === 'string' ? color : (color?.pureColor || color?.hex || null)
    if (value) {
        form.color = value
    }
}

function submit() {
    if (!canSave.value || form.processing) return

    const restricted = form.has_restricted_permissions
    form.transform((data) => ({
        ...data,
        name: data.name.trim(),
        inventory_tag_group_id: selectedGroup.value?.id ?? null,
        user_ids: restricted ? selectedUsers.value.map((user) => user.id) : [],
        department_ids: restricted ? selectedDepartments.value.map((department) => department.id) : [],
    }))

    const options = {preserveScroll: true, onSuccess: () => emit('close')}
    if (props.tag?.id) {
        form.patch(route('settings.inventory-tags.update', {inventoryTag: props.tag.id}), options)
        return
    }
    form.post(route('settings.inventory-tags.store'), options)
}
</script>
