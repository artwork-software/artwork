<template>
    <div class="space-y-8">
        <p v-if="error" class="rounded-md border border-danger-border bg-danger-surface px-4 py-2 text-sm text-danger">{{ error }}</p>

        <section v-for="section in sections" :key="section.key">
            <div class="mb-3">
                <h2 class="text-base font-semibold text-text">{{ $t(section.title) }}</h2>
                <p class="text-sm text-text-subtle">{{ $t(section.description) }}</p>
            </div>

            <div class="overflow-hidden rounded-lg border border-border-subtle bg-white">
                <p v-if="section.links.length === 0" class="px-5 py-4 text-sm text-text-subtle">
                    {{ $t(section.empty) }}
                </p>
                <ul v-else class="divide-y divide-border-subtle">
                    <li v-for="link in section.links" :key="link.id" class="flex flex-wrap items-center gap-3 px-5 py-3">
                        <img :src="link.contact.profile_photo_url" alt="" class="size-9 shrink-0 rounded-full object-cover" />
                        <div class="min-w-0 grow">
                            <Link :href="route('crm.contacts.show', link.contact.id)" class="text-sm font-medium text-text hover:text-accent-600">
                                {{ link.contact.display_name }}
                            </Link>
                            <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-text-subtle">
                                <span
                                    v-if="link.contact.contact_type"
                                    class="inline-flex items-center rounded-full px-2 py-0.5 font-medium"
                                    :style="typeStyle(link.contact.contact_type)"
                                >
                                    {{ $t(link.contact.contact_type.name) }}
                                </span>
                                <span v-if="!link.contact.is_active">{{ $t('Inactive') }}</span>
                            </div>
                        </div>

                        <!-- Bezeichnung der Verknüpfung, z. B. "Schulrektorin" -->
                        <div v-if="editingId === link.id" class="flex items-center gap-2">
                            <BaseInput
                                :id="`link_label_${link.id}`"
                                v-model="editingLabel"
                                label="Designation"
                                :show-label="false"
                                :placeholder="$t('Designation')"
                                :list="suggestionListId"
                                class="w-56"
                                @keyup.enter="saveLabel(link)"
                            />
                            <BaseUIButton variant="primary" hide-icon :disabled="busy" @click="saveLabel(link)">{{ $t('Save') }}</BaseUIButton>
                            <BaseUIButton variant="secondary" hide-icon @click="editingId = null">{{ $t('Cancel') }}</BaseUIButton>
                        </div>
                        <template v-else>
                            <span
                                class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                                :class="link.label ? 'bg-accent-50 text-accent-700' : 'bg-surface-sunken text-text-subtle'"
                            >
                                {{ link.label || $t('No designation') }}
                            </span>
                            <button type="button" class="text-text-subtle hover:text-accent-600" :title="$t('Edit designation')" :aria-label="$t('Edit designation')" @click="startEditing(link)">
                                <component :is="IconEdit" class="size-4.5" stroke-width="1.5" />
                            </button>
                            <button type="button" class="text-text-subtle hover:text-danger" :title="$t('Remove link')" :aria-label="$t('Remove link')" @click="linkToRemove = link">
                                <component :is="IconTrash" class="size-4.5" stroke-width="1.5" />
                            </button>
                        </template>
                    </li>
                </ul>

                <!-- Neue Verknüpfung -->
                <div class="border-t border-border-subtle bg-surface-sunken/60 px-5 py-4">
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="relative w-72">
                            <BaseInput
                                :id="`link_search_${section.key}`"
                                v-model="section.form.search"
                                :label="section.searchLabel"
                                @focus="section.form.open = true"
                            />
                            <ul
                                v-if="section.form.open && !section.form.selected && section.form.results.length"
                                class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-md border border-border-subtle bg-white shadow-lg"
                            >
                                <li v-for="result in section.form.results" :key="result.id">
                                    <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-surface-sunken" @click="select(section, result)">
                                        <img :src="result.profile_photo_url" alt="" class="size-6 rounded-full object-cover" />
                                        <span class="truncate text-text">{{ result.display_name }}</span>
                                        <span v-if="result.contact_type" class="ml-auto shrink-0 text-xs text-text-subtle">{{ $t(result.contact_type.name) }}</span>
                                    </button>
                                </li>
                            </ul>
                            <p
                                v-else-if="section.form.open && !section.form.selected && section.form.searched && section.form.search"
                                class="absolute z-20 mt-1 w-full rounded-md border border-border-subtle bg-white px-3 py-2 text-sm text-text-subtle shadow-lg"
                            >
                                {{ $t(section.noResults) }}
                            </p>
                        </div>
                        <BaseInput
                            :id="`link_new_label_${section.key}`"
                            v-model="section.form.label"
                            label="Designation"
                            :placeholder="$t('e.g. conductor')"
                            :list="suggestionListId"
                            class="w-56"
                            @keyup.enter="add(section)"
                        />
                        <BaseUIButton variant="primary" hide-icon :disabled="!section.form.selected || busy" @click="add(section)">
                            <component :is="IconCirclePlus" stroke-width="1" class="size-5" />
                            {{ $t('Link contact') }}
                        </BaseUIButton>
                    </div>
                </div>
            </div>
        </section>

        <datalist :id="suggestionListId">
            <option v-for="suggestion in overview.label_suggestions" :key="suggestion" :value="suggestion" />
        </datalist>

        <ConfirmDeleteModal
            v-if="linkToRemove"
            :title="$t('Remove link')"
            :description="$t('The link to {name} is removed. Both contacts stay in the CRM.', { name: linkToRemove.contact.display_name })"
            @close="linkToRemove = null"
            @delete="remove"
        />
    </div>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { Link } from '@inertiajs/vue3'
import axios from 'axios'
import debounce from 'lodash.debounce'
import { IconCirclePlus, IconEdit, IconTrash } from '@tabler/icons-vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import { useTranslation } from '@/Composeables/Translation.js'

const props = defineProps({
    contactId: { type: Number, required: true },
    /** { is_organization, organizations[], members[], label_suggestions[] } */
    links: { type: Object, required: true },
})

const emit = defineEmits(['changed'])

const $t = useTranslation()

const overview = ref(props.links)
watch(() => props.links, (value) => { overview.value = value })

const suggestionListId = `crm-link-labels-${props.contactId}`
const error = ref('')
const busy = ref(false)

const newForm = () => reactive({ search: '', results: [], selected: null, label: '', open: false, searched: false })
const organizationForm = newForm()
const memberForm = newForm()

// Jeder Kontakt kann Organisationen angehören; nur Organisationen haben zugehörige Kontakte
const sections = computed(() => {
    const list = [{
        key: 'organizations',
        title: 'Belongs to organizations',
        description: 'Organizations this contact is linked to, each with a designation such as the function held there.',
        empty: 'This contact is not linked to an organization yet.',
        searchLabel: 'Search organization',
        noResults: 'No organization found. Organizations are contacts of a contact type marked as organization.',
        links: overview.value.organizations ?? [],
        form: organizationForm,
        payloadKey: 'organization_id',
        searchParams: { organizations: 1 },
    }]
    if (overview.value.is_organization) {
        list.unshift({
            key: 'members',
            title: 'Contacts of this organization',
            description: 'People and other contacts that belong to this organization, each with a designation.',
            empty: 'No contacts are linked to this organization yet.',
            searchLabel: 'Search contact',
            noResults: 'No contacts found.',
            links: overview.value.members ?? [],
            form: memberForm,
            payloadKey: 'contact_id',
            searchParams: {},
        })
    }
    return list
})

const typeStyle = (type) => (type.color
    ? { backgroundColor: type.color + '15', color: type.color }
    : { backgroundColor: '#eef2ff', color: '#3730a3' })

const firstError = (exception) => {
    const errors = exception?.response?.data?.errors
    if (errors) {
        return Object.values(errors).flat()[0]
    }
    return exception?.response?.data?.message || $t('Could not save. Try again.')
}

const apply = (data) => {
    overview.value = data
    emit('changed', data)
}

const search = debounce(async (form, params) => {
    if (form.selected) return
    try {
        const response = await axios.get(route('crm.contacts.search'), {
            params: { search: form.search || undefined, ...params },
        })
        form.results = response.data.filter((contact) => contact.id !== props.contactId)
    } catch (exception) {
        form.results = []
    }
    form.searched = true
}, 250)

watch(() => organizationForm.search, () => {
    if (organizationForm.selected?.display_name !== organizationForm.search) organizationForm.selected = null
    search(organizationForm, { organizations: 1 })
})
watch(() => memberForm.search, () => {
    if (memberForm.selected?.display_name !== memberForm.search) memberForm.selected = null
    search(memberForm, {})
})

const select = (section, contact) => {
    section.form.selected = contact
    section.form.search = contact.display_name
    section.form.open = false
}

const add = async (section) => {
    if (!section.form.selected || busy.value) return
    busy.value = true
    error.value = ''
    try {
        const response = await axios.post(route('crm.contacts.links.store', props.contactId), {
            [section.payloadKey]: section.form.selected.id,
            label: section.form.label,
        })
        apply(response.data)
        Object.assign(section.form, { search: '', results: [], selected: null, label: '', open: false, searched: false })
    } catch (exception) {
        error.value = firstError(exception)
    } finally {
        busy.value = false
    }
}

const editingId = ref(null)
const editingLabel = ref('')
const startEditing = (link) => {
    editingId.value = link.id
    editingLabel.value = link.label ?? ''
}

const saveLabel = async (link) => {
    busy.value = true
    error.value = ''
    try {
        const response = await axios.patch(
            route('crm.contacts.links.update', { crmContact: props.contactId, crmContactLink: link.id }),
            { label: editingLabel.value }
        )
        apply(response.data)
        editingId.value = null
    } catch (exception) {
        error.value = firstError(exception)
    } finally {
        busy.value = false
    }
}

const linkToRemove = ref(null)
const remove = async () => {
    const link = linkToRemove.value
    linkToRemove.value = null
    error.value = ''
    try {
        const response = await axios.delete(
            route('crm.contacts.links.destroy', { crmContact: props.contactId, crmContactLink: link.id })
        )
        apply(response.data)
    } catch (exception) {
        error.value = firstError(exception)
    }
}
</script>
