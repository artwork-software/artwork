<template>
    <AppLayout :title="$t('CRM Settings')">
        <div class="mt-5 mx-auto container pb-20">
            <ToolbarHeader
                :icon="IconSettings"
                :title="$t('CRM Settings')"
                icon-bg-class="bg-accent-100 text-accent-700"
                :search-enabled="false"
            >
                <template #actions>
                    <Link :href="route('crm.import')" class="ui-button">
                        {{ $t('Import contacts') }}
                    </Link>
                    <Link :href="route('crm.index')" class="ui-button">
                        {{ $t('Back to CRM') }}
                    </Link>
                </template>
            </ToolbarHeader>

            <!-- Workflow explanation -->
            <SettingsGuideBanner
                variant="banner"
                storage-key="crm-settings-workflow-help-collapsed"
                title="How the CRM setup works"
                :steps="workflowSteps"
                class="mt-6"
            />

            <div class="mt-6 space-y-6">
                <!-- Property Groups -->
                <SettingsCard
                    :title="$t('Property groups')"
                    :description="$t('Organize properties into groups. Confidential groups require permissions to view.')"
                    :count="localPropertyGroups.length"
                >
                    <template #actions>
                        <BaseUIButton variant="primary" icon="IconCirclePlus" label="New group" @click="openGroupModal(null)" />
                    </template>

                    <SettingsListEmpty
                        v-if="!localPropertyGroups.length"
                        :text="$t('Start here: property groups bundle the properties your contacts share, e.g. address or conditions.')"
                        action-label="New group"
                        @action="openGroupModal(null)"
                    />

                    <draggable
                        v-else
                        :list="localPropertyGroups"
                        item-key="id"
                        ghost-class="opacity-50"
                        handle=".group-drag-handle"
                        class="space-y-4"
                        :disabled="reordering"
                        @change="onGroupDragChange"
                    >
                        <template #item="{ element: group }">
                            <div class="rounded-lg border border-border-subtle bg-surface">
                                <div class="flex items-center gap-x-3 rounded-t-lg bg-surface-sunken px-2 py-2.5">
                                    <span
                                        class="group-drag-handle inline-flex shrink-0 cursor-grab rounded p-1 text-text-subtle hover:bg-surface active:cursor-grabbing"
                                        v-tooltip.top="{ value: $t('Drag to reorder'), class: 'aw-tooltip' }"
                                    >
                                        <PropertyIcon name="IconGripVertical" class="size-4" aria-hidden="true" />
                                    </span>
                                    <span v-if="group.icon" class="flex size-8 shrink-0 items-center justify-center rounded-md bg-surface text-text-subtle">
                                        <PropertyIcon :name="group.icon" class="size-4.5" aria-hidden="true" />
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <button
                                                type="button"
                                                class="max-w-full truncate text-left text-sm font-semibold text-text hover:text-accent-700"
                                                :title="$t(group.name)"
                                                @click="openGroupModal(group)"
                                            >
                                                {{ $t(group.name) }}
                                            </button>
                                            <span v-if="group.is_confidential" class="inline-flex items-center rounded-full bg-warning-surface px-2 py-0.5 text-xs font-medium text-warning">
                                                {{ $t('Confidential') }}
                                            </span>
                                            <span v-if="group.is_system" class="inline-flex items-center rounded-full bg-surface px-2 py-0.5 text-xs text-text-subtle">
                                                {{ $t('System') }}
                                            </span>
                                        </div>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-text-subtle">
                                            <span>{{ $t('{count} properties', { count: group.properties?.length ?? 0 }, group.properties?.length ?? 0) }}</span>
                                            <span aria-hidden="true">·</span>
                                            <!-- Which contact types use this group (max. 3 Chips, Rest im Tooltip) -->
                                            <template v-if="typesUsingGroup(group).length">
                                                <span>{{ $t('Used by') }}:</span>
                                                <span
                                                    v-for="type in typesUsingGroup(group).slice(0, maxVisibleTypeChips)"
                                                    :key="type.id"
                                                    class="inline-flex max-w-40 items-center gap-1 rounded-full border border-border-subtle bg-surface px-2 py-0.5 text-text-muted"
                                                >
                                                    <PropertyIcon v-if="type.icon" :name="type.icon" class="h-3 w-3 shrink-0" :style="type.color ? { color: type.color } : {}" />
                                                    <span class="truncate">{{ $t(type.name) }}</span>
                                                </span>
                                                <span
                                                    v-if="typesUsingGroup(group).length > maxVisibleTypeChips"
                                                    class="inline-flex cursor-default items-center rounded-full border border-border-subtle bg-surface px-2 py-0.5 font-medium text-text-muted"
                                                    v-tooltip.top="{ value: typesUsingGroup(group).slice(maxVisibleTypeChips).map((type) => $t(type.name)).join(', '), class: 'aw-tooltip' }"
                                                >
                                                    +{{ typesUsingGroup(group).length - maxVisibleTypeChips }}
                                                </span>
                                            </template>
                                            <span v-else>{{ $t('Not assigned to any contact type yet') }}</span>
                                        </div>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-0.5">
                                        <SettingsRowAction icon="IconCirclePlus" :label="$t('Add property')" :subject="$t(group.name)" @click="openPropertyModal(group, null)" />
                                        <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="$t(group.name)" @click="openGroupModal(group)" />
                                        <SettingsRowAction
                                            icon="IconTrash"
                                            :label="$t('Delete')"
                                            :subject="$t(group.name)"
                                            danger
                                            :disabled="!canDelete(group)"
                                            :disabled-hint="group.delete_blocked_reason ?? ''"
                                            @click="askDelete('group', group)"
                                        />
                                    </div>
                                </div>

                                <!-- Properties in group (draggable) -->
                                <draggable
                                    v-if="group.properties?.length"
                                    tag="ul"
                                    :list="group.properties"
                                    item-key="id"
                                    ghost-class="opacity-50"
                                    handle=".drag-handle"
                                    class="divide-y divide-border-subtle"
                                    :disabled="reordering"
                                    @change="onPropertyDragChange(group)"
                                >
                                    <template #item="{ element: property }">
                                        <SettingsRow
                                            :name="property.name"
                                            :sortable="true"
                                            :clickable="!property.is_system"
                                            @open="openPropertyModal(group, property)"
                                        >
                                            <template #chips>
                                                <span class="rounded bg-surface-sunken px-2 py-0.5 text-xs text-text-subtle">{{ $t(propertyTypeLabels[property.type] ?? property.type) }}</span>
                                                <span v-if="property.is_system" class="rounded bg-surface-sunken px-2 py-0.5 text-xs text-text-subtle">{{ $t('System') }}</span>
                                                <span
                                                    v-if="!(property.contact_types?.length)"
                                                    class="inline-flex items-center rounded-full bg-warning-surface px-2 py-0.5 text-xs font-medium text-warning"
                                                    v-tooltip.top="{ value: $t('Without a contact type the property is not shown on any contact.'), class: 'aw-tooltip' }"
                                                >
                                                    {{ $t('Not assigned to any contact type yet') }}
                                                </span>
                                            </template>
                                            <template #meta>
                                                <span>{{ propertyUsageText(property) }}</span>
                                            </template>
                                            <template #actions>
                                                <SettingsRowAction
                                                    v-if="!property.is_system"
                                                    icon="IconEdit"
                                                    :label="$t('Edit')"
                                                    :subject="property.name"
                                                    @click="openPropertyModal(group, property)"
                                                />
                                                <SettingsRowAction
                                                    icon="IconTrash"
                                                    :label="$t('Delete')"
                                                    :subject="property.name"
                                                    danger
                                                    :disabled="!canDelete(property)"
                                                    :disabled-hint="property.delete_blocked_reason ?? ''"
                                                    @click="askDelete('property', property)"
                                                />
                                            </template>
                                        </SettingsRow>
                                    </template>
                                </draggable>
                                <p v-else class="px-3 py-3 text-xs text-text-subtle">
                                    {{ $t('This group has no properties yet.') }}
                                </p>
                            </div>
                        </template>
                    </draggable>
                </SettingsCard>

                <!-- Contact Types -->
                <SettingsCard
                    :title="$t('Contact types')"
                    :description="$t('Manage the types of contacts in your CRM.')"
                    :count="localContactTypes.length"
                >
                    <template #actions>
                        <BaseUIButton variant="primary" icon="IconCirclePlus" label="New type" @click="openTypeModal(null)" />
                    </template>

                    <SettingsListEmpty
                        v-if="!localContactTypes.length"
                        :text="$t('Create your first contact type to categorize CRM contacts. You can assign property groups directly while creating it.')"
                        action-label="New type"
                        @action="openTypeModal(null)"
                    />

                    <draggable
                        v-else
                        tag="ul"
                        :list="localContactTypes"
                        item-key="id"
                        ghost-class="opacity-50"
                        handle=".drag-handle"
                        class="divide-y divide-border-subtle border-y border-border-subtle"
                        :disabled="reordering"
                        @change="onTypeDragChange"
                    >
                        <template #item="{ element: type }">
                            <SettingsRow
                                :name="$t(type.name)"
                                :sortable="true"
                                :muted="type.is_active === false"
                                @open="openTypeModal(type)"
                            >
                                <template #leading>
                                    <span
                                        class="flex size-8 shrink-0 items-center justify-center rounded-md bg-surface-sunken text-text-subtle"
                                        :style="type.color ? { backgroundColor: type.color + '20', color: type.color } : {}"
                                    >
                                        <PropertyIcon :name="type.icon || 'IconAddressBook'" class="size-4.5" aria-hidden="true" />
                                    </span>
                                </template>
                                <template #chips>
                                    <span v-if="type.is_system" class="rounded bg-surface-sunken px-2 py-0.5 text-xs text-text-subtle">{{ $t('System') }}</span>
                                    <span v-if="type.is_organization" class="rounded bg-accent-50 px-2 py-0.5 text-xs text-accent-700">{{ $t('Organization') }}</span>
                                    <span v-if="type.is_active === false" class="rounded bg-surface-sunken px-2 py-0.5 text-xs text-text-subtle">{{ $t('Inactive') }}</span>
                                </template>
                                <template #meta>
                                    <span>{{ typeUsageText(type) }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ $t('{groups} groups · {properties} properties', { groups: assignedGroupCount(type), properties: (type.properties?.length ?? 0) }) }}</span>
                                </template>
                                <template #actions>
                                    <SettingsRowAction
                                        icon="IconEdit"
                                        :label="$t('Edit contact type and property assignment')"
                                        :subject="$t(type.name)"
                                        @click="openTypeModal(type)"
                                    />
                                    <SettingsRowAction
                                        icon="IconTrash"
                                        :label="$t('Delete')"
                                        :subject="$t(type.name)"
                                        danger
                                        :disabled="!canDelete(type)"
                                        :disabled-hint="type.delete_blocked_reason ?? ''"
                                        @click="askDelete('type', type)"
                                    />
                                </template>
                            </SettingsRow>
                        </template>
                    </draggable>
                </SettingsCard>
            </div>
        </div>

        <!-- Type Modal (basics + property group assignment) -->
        <AddEditTypeModal
            v-if="showTypeModal"
            :contact-type="editingType"
            :property-groups="localPropertyGroups"
            :other-names="otherNames(localContactTypes, editingType)"
            @close="showTypeModal = false; editingType = null"
        />

        <!-- Group Modal -->
        <AddEditGroupModal
            v-if="showGroupModal"
            :property-group="editingGroup"
            :other-names="otherNames(localPropertyGroups, editingGroup)"
            @close="showGroupModal = false; editingGroup = null"
        />

        <!-- Property Modal -->
        <AddEditPropertyModal
            v-if="showPropertyModal"
            :property="editingProperty"
            :group-id="activeGroupForProperty?.id"
            :contact-types="localContactTypes"
            :group-contact-type-ids="activeGroupForProperty ? typesUsingGroup(activeGroupForProperty).map(type => type.id) : []"
            :other-names="otherNames(localPropertyGroups.flatMap((group) => group.properties ?? []), editingProperty)"
            @close="showPropertyModal = false; editingProperty = null; activeGroupForProperty = null"
        />

        <!-- Löschrückfrage für Kontakttyp, Gruppe und Eigenschaft -->
        <ConfirmDeleteModal
            v-if="deleting"
            :title="deleteTitle"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="confirmDelete"
            @closed="closeDelete"
        />
    </AppLayout>
</template>

<script setup>
import { computed, ref, reactive, watch, onMounted, onBeforeUnmount } from 'vue'
import { router, Link } from '@inertiajs/vue3'
import draggable from 'vuedraggable'
import AppLayout from '@/Layouts/AppLayout.vue'
import ToolbarHeader from '@/Artwork/Toolbar/ToolbarHeader.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import AddEditTypeModal from '@/Pages/CRM/Settings/Components/AddEditTypeModal.vue'
import AddEditGroupModal from '@/Pages/CRM/Settings/Components/AddEditGroupModal.vue'
import AddEditPropertyModal from '@/Pages/CRM/Settings/Components/AddEditPropertyModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import { IconSettings } from '@tabler/icons-vue'
import { useCrmSettingsListener } from '@/Composeables/Listener/useCrmSettingsListener.js'
import { useTranslation } from '@/Composeables/Translation.js'
import { showAppToast } from '@/Helper/appToast.js'
import {
    canDelete,
    deleteDialogTexts,
    deleteRouteName,
    orderPayload,
    otherNames,
    propertyUsage,
    typeUsage,
} from '@/Pages/CRM/Settings/crmSettingsTools.js'

const $t = useTranslation()

const props = defineProps({
    /** Kontakttypen mit contacts_count, trashed_contacts_count, can_delete, delete_blocked_reason */
    contactTypes: { type: Array, required: true },
    /** Gruppen und ihre Eigenschaften mit filled_contacts_count, can_delete, delete_blocked_reason */
    propertyGroups: { type: Array, required: true },
})

const propertyTypeLabels = {
    text: 'Text',
    textarea: 'Textarea',
    number: 'Number',
    date: 'Date',
    checkbox: 'Checkbox',
    select: 'Selection',
    multiselect: 'Multiple choice',
    link: 'Link',
    upload: 'Upload',
}

// -- Workflow help (rendered via SettingsGuideBanner, collapsed state remembered per browser) --
const workflowSteps = [
    {
        title: 'Create property groups',
        text: 'Property groups bundle related properties, e.g. address or conditions. Properties are created inside a group.',
        actionLabel: 'New group',
        action: () => { openGroupModal(null) },
    },
    {
        title: 'Create contact types',
        text: 'Contact types categorize your contacts, e.g. artists or agencies. Each type has its own icon and color.',
        actionLabel: 'New type',
        action: () => { openTypeModal(null) },
    },
    {
        title: 'Assign property groups',
        text: 'Assign property groups to a contact type to define which fields its contacts have. This happens directly when creating or editing a type.',
        actionLabel: null,
        action: null,
    },
    {
        title: 'Import contacts',
        text: 'Optionally import existing contacts from an Excel or CSV file and map its columns to the assigned properties.',
        actionLabel: 'Go to import',
        href: route('crm.import'),
    },
]

// Reactive local copies so vuedraggable can mutate the lists
const copyGroups = (groups) => groups.map((group) => ({
    ...group,
    properties: [...(group.properties || [])],
}))

const localPropertyGroups = reactive(copyGroups(props.propertyGroups))
const localContactTypes = reactive([...props.contactTypes])

const syncGroupsFromServer = () => {
    localPropertyGroups.splice(0, localPropertyGroups.length, ...copyGroups(props.propertyGroups))
}
const syncTypesFromServer = () => {
    localContactTypes.splice(0, localContactTypes.length, ...props.contactTypes)
}

// Sync local copies when Inertia props change (e.g. after store/update/delete or broadcast reload)
watch(() => props.propertyGroups, syncGroupsFromServer, { deep: true })
watch(() => props.contactTypes, syncTypesFromServer, { deep: true })

// -- Reihenfolge: sofort sichtbar, bei Ablehnung zurück auf den Stand des Servers --
const reordering = ref(false)

const restoreServerOrder = () => {
    syncGroupsFromServer()
    syncTypesFromServer()
}

const persistOrder = (routeName, payload) => {
    router.patch(route(routeName), payload, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            reordering.value = true
        },
        onSuccess: (page) => {
            if (page.props.flash?.error) {
                restoreServerOrder()
            }
        },
        onError: () => {
            restoreServerOrder()
            showAppToast('error', $t('The order could not be saved.'))
        },
        onFinish: (visit) => {
            reordering.value = false
            if (!visit.completed) {
                restoreServerOrder()
            }
        },
    })
}

const onPropertyDragChange = (group) => {
    persistOrder('crm.properties.reorder', { properties: orderPayload(group.properties) })
}

const onGroupDragChange = () => {
    persistOrder('crm.groups.reorder', { groups: orderPayload(localPropertyGroups) })
}

const onTypeDragChange = () => {
    persistOrder('crm.types.reorder', { types: orderPayload(localContactTypes) })
}

// -- Derived display helpers --
const assignedGroupCount = (type) => {
    const groupIds = new Set((type.properties ?? []).map(p => p.crm_property_group_id))
    return groupIds.size
}

const maxVisibleTypeChips = 3

const typesUsingGroup = (group) => {
    const seen = new Map()
    for (const property of (group.properties ?? [])) {
        for (const type of (property.contact_types ?? [])) {
            if (!seen.has(type.id)) {
                seen.set(type.id, type)
            }
        }
    }
    return [...seen.values()]
}

const propertyUsageText = (property) => {
    const count = propertyUsage(property)
    return count > 0
        ? $t('{count} contacts have a value', { count }, count)
        : $t('No contact has a value yet')
}

const typeUsageText = (type) => {
    const { active, trashed } = typeUsage(type)
    const text = active > 0 ? $t('{count} contacts', { count: active }, active) : $t('No contacts yet')
    return trashed > 0
        ? text + ' (' + $t('{count} more in the recycle bin', { count: trashed }, trashed) + ')'
        : text
}

// Real-time updates via Reverb
const { init: initCrmListener, destroy: destroyCrmListener } = useCrmSettingsListener()

onMounted(() => {
    initCrmListener()
})

onBeforeUnmount(() => {
    destroyCrmListener()
})

// -- Type Management --
const showTypeModal = ref(false)
const editingType = ref(null)

const openTypeModal = (type) => {
    editingType.value = type
    showTypeModal.value = true
}

// -- Group Management --
const showGroupModal = ref(false)
const editingGroup = ref(null)

const openGroupModal = (group) => {
    editingGroup.value = group
    showGroupModal.value = true
}

// -- Property Management --
const showPropertyModal = ref(false)
const editingProperty = ref(null)
const activeGroupForProperty = ref(null)

const openPropertyModal = (group, property) => {
    editingProperty.value = property
    activeGroupForProperty.value = group
    showPropertyModal.value = true
}

// -- Löschen: Erfolg und Ablehnung meldet der Server als Flash, AppLayout zeigt beides als Toast --
const deleting = ref(null)
const deletingInProgress = ref(false)

const askDelete = (kind, item) => {
    if (!canDelete(item)) {
        return
    }
    deleting.value = { kind, item }
}

const closeDelete = () => {
    if (!deletingInProgress.value) {
        deleting.value = null
    }
}

const deleteTexts = computed(() => (deleting.value ? deleteDialogTexts(deleting.value.kind, deleting.value.item) : null))
const deleteTitle = computed(() => (deleteTexts.value ? $t(deleteTexts.value.title) : ''))
const deleteDescription = computed(() => {
    if (!deleteTexts.value) return ''
    const name = deleting.value.kind === 'property' ? deleting.value.item.name : $t(deleting.value.item.name)
    return deleteTexts.value.sentences
        .map((sentence) => (sentence.count === undefined
            ? $t(sentence.key, { name })
            : $t(sentence.key, { name, count: sentence.count }, sentence.count)))
        .join(' ')
})

const confirmDelete = () => {
    if (!deleting.value || deletingInProgress.value) {
        return
    }
    deletingInProgress.value = true
    router.delete(route(deleteRouteName(deleting.value.kind), deleting.value.item.id), {
        preserveScroll: true,
        onFinish: () => {
            deletingInProgress.value = false
            deleting.value = null
        },
    })
}
</script>
