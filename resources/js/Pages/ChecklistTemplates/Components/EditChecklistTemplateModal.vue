<template>
    <ArtworkBaseModal
        :title="checklistTemplate ? 'Edit checklist template' : 'New checklist template'"
        :description="checklistTemplate
            ? 'Change the name and the user assignment of this checklist template.'
            : 'Give the template a name and assign users. You add the tasks afterwards in the list.'"
        modal-size="sm:max-w-xl"
        @close="$emit('closed', true)"
    >
        <form id="checklist-template-form" class="space-y-4" @submit.prevent="submit">
            <BaseInput
                id="checklistTemplateName"
                v-model="form.name"
                label="Name of the checklist template"
                required
                :error="nameError"
            />

            <div>
                <h3 class="font-lexend text-xs font-medium text-text">{{ $t('Checklist users') }}</h3>
                <p class="mt-0.5 text-xs text-text-subtle">
                    {{ $t('The tasks in this checklist are automatically assigned to all users. Users who are not in the project are added automatically.') }}
                </p>
                <div class="mt-2">
                    <UserSearch @user-selected="addUser" />
                </div>
                <p v-if="form.users.length === 0" class="mt-3 text-xs text-text-subtle">
                    {{ $t('No users added yet') }}
                </p>
                <ul v-else class="mt-3 divide-y divide-border-subtle rounded-md border border-border-subtle">
                    <li v-for="user in form.users" :key="user.id" class="flex items-center justify-between gap-3 px-3 py-2">
                        <span class="flex min-w-0 items-center gap-x-3">
                            <img class="size-7 rounded-full object-cover" :src="user.profile_photo_url" alt="" />
                            <span class="truncate text-sm text-text">{{ user.first_name }} {{ user.last_name }}</span>
                        </span>
                        <SettingsRowAction
                            icon="IconX"
                            :label="$t('Remove user from checklist template')"
                            :subject="user.first_name + ' ' + user.last_name"
                            @click="removeUser(user)"
                        />
                    </li>
                </ul>
                <p v-if="usersError" class="mt-1 text-xs text-danger" role="alert">{{ usersError }}</p>
            </div>
        </form>
        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="form.processing" @click="$emit('closed', true)" />
            <BaseUIButton
                variant="primary"
                type="submit"
                form="checklist-template-form"
                :label="checklistTemplate ? 'Save' : 'Create template'"
                icon="IconCheck"
                :disabled="!canSave"
                :processing="form.processing"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed} from 'vue'
import {useForm} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import UserSearch from '@/Components/SearchBars/UserSearch.vue'
import {isDuplicateName} from '@/Artwork/Settings/settingsList.js'

const props = defineProps({
    /** Vorlage zum Bearbeiten, null beim Anlegen */
    checklistTemplate: {type: Object, default: null},
    /** Namen der übrigen Vorlagen für die Dublettenprüfung */
    otherNames: {type: Array, default: () => []},
})

const emits = defineEmits(['closed', 'created'])

const {t} = useI18n()

const form = useForm({
    name: props.checklistTemplate?.name ?? '',
    users: [...(props.checklistTemplate?.users ?? [])],
})

// Ein unveränderter Name blockiert nicht: Duplikate tragen zunächst den Namen der Vorlage
const duplicate = computed(() => form.name.trim() !== (props.checklistTemplate?.name ?? '').trim()
    && isDuplicateName(props.otherNames, form.name))
const nameError = computed(() => duplicate.value
    ? t('A checklist template with this name already exists.')
    : (form.errors.name ?? ''))
const usersError = computed(() => Object.entries(form.errors).find(([key]) => key.startsWith('users'))?.[1] ?? '')
const canSave = computed(() => form.name.trim() !== '' && !duplicate.value)

const addUser = (user) => {
    if (!form.users.some((u) => u.id === user.id)) {
        form.users.push(user)
    }
}

const removeUser = (user) => {
    form.users = form.users.filter((u) => u.id !== user.id)
}

const submit = () => {
    if (!canSave.value || form.processing) return

    if (props.checklistTemplate) {
        form.patch(route('checklist_templates.update', {checklist_template: props.checklistTemplate.id}), {
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => emits('closed'),
        })
        return
    }

    form.post(route('checklist_templates.store'), {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => {
            emits('created', form.name.trim())
            emits('closed')
        },
    })
}
</script>
