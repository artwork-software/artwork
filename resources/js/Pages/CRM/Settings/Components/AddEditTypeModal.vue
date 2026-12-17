<template>
    <ArtworkBaseModal
        :title="contactType ? 'Edit contact type' : 'New contact type'"
        description="Define the contact type and select which property groups apply to it."
        modal-size="sm:max-w-3xl"
        @close="$emit('close')"
    >
        <div class="space-y-6">
            <!-- Basics -->
            <div class="flex items-center gap-x-3">
                <IconSelector
                    :current-icon="form.icon"
                    @update:modelValue="(icon) => form.icon = icon"
                />
                <div class="w-full">
                    <BaseInput id="type_name" v-model="form.name" label="Name" required :error="nameError" />
                </div>
                <ColorPickerComponent
                    :color="form.color"
                    @updateColor="(color) => form.color = color"
                />
            </div>

            <!-- Organisation: Kontakte dieses Typs lassen sich mit anderen Kontakten verknüpfen -->
            <BaseCheckbox
                id="type_is_organization"
                v-model="form.is_organization"
                label="Contacts of this type are organizations or groups"
                description="Other contacts of any type can then be linked to contacts of this type, and every link gets its own designation."
            />
            <div v-if="form.is_organization" class="rounded-md border border-accent-200 bg-accent-50 p-3 text-xs text-accent-700 space-y-1">
                <p class="font-medium">{{ $t('What this switch does') }}</p>
                <p>{{ $t('Example: the type "Orchestra" is marked like this. On the contact of an artist you link the orchestra and name the link "Conductor". The orchestra then lists all its contacts with their designation, and the artist shows every organization they belong to.') }}</p>
                <p>{{ $t('A contact can belong to several organizations, and organizations can be linked to each other, e.g. an orchestra to its sponsor. Without this switch, contacts of this type can still be linked to organizations, but nobody can be linked to them.') }}</p>
            </div>

            <!-- Property group assignment -->
            <div>
                <div class="flex items-baseline justify-between">
                    <h3 class="text-sm font-semibold text-text">{{ $t('Property groups') }}</h3>
                    <span v-if="propertyGroups.length" class="text-xs text-text-subtle">
                        {{ $t('{count} of {total} groups assigned', { count: assignedGroupCount, total: propertyGroups.length }) }}
                    </span>
                </div>
                <p class="text-xs text-text-subtle mt-0.5 mb-3">
                    {{ $t('Assigned groups define which fields contacts of this type have. Expand a group to fine-tune individual properties.') }}
                    {{ $t('Drag groups to define their order on the contact page of this type.') }}
                </p>

                <!-- Explanation of the three per-property pivot flags -->
                <SettingsGuideBanner
                    variant="static"
                    title="What the options per property mean"
                    :paragraphs="flagInfoParagraphs"
                    class="mb-3"
                />

                <div v-if="!propertyGroups.length" class="rounded-lg border border-dashed border-border bg-surface-sunken p-4 text-sm text-text-subtle">
                    {{ $t('No property groups exist yet. Create a property group first — afterwards you can assign it to this contact type.') }}
                </div>

                <draggable
                    v-else
                    :list="localGroups"
                    item-key="id"
                    ghost-class="opacity-50"
                    handle=".group-order-handle"
                    class="space-y-2 max-h-[45vh] overflow-y-auto pr-1"
                >
                    <template #item="{ element: group }">
                    <div
                        class="rounded-lg border transition-colors"
                        :class="isGroupAssigned(group) ? 'border-accent-200 bg-white' : 'border-border-subtle bg-surface-sunken/70'"
                    >
                        <!-- Group header -->
                        <div
                            class="px-4 py-3 flex items-center gap-3 cursor-pointer select-none"
                            @click="toggleExpanded(group.id)"
                        >
                            <component
                                :is="IconGripVertical"
                                class="group-order-handle h-4 w-4 text-text-subtle hover:text-text-subtle cursor-grab shrink-0"
                                @click.stop
                            />
                            <ToolTipComponent
                                v-if="isGroupLocked(group)"
                                direction="right"
                                :tooltip-text="$t('This group is relevant for artwork functions and cannot be removed')"
                                icon="IconLock"
                                icon-size="h-4 w-4"
                                @click.stop
                            />
                            <BaseCheckbox
                                v-else
                                :id="`type_group_${group.id}`"
                                class="shrink-0"
                                :model-value="isGroupFullyChecked(group) ? true : (isGroupPartiallyChecked(group) ? 'indeterminate' : false)"
                                :disabled="!(group.properties?.length)"
                                @click.stop
                                @update:model-value="toggleGroup(group)"
                            />
                            <span class="text-sm font-medium truncate" :class="isGroupAssigned(group) ? 'text-text' : 'text-text-subtle'">
                                {{ $t(group.name) }}
                            </span>
                            <span v-if="group.is_confidential" class="inline-flex items-center rounded-full bg-warning-surface px-2 py-0.5 text-xs font-medium text-warning shrink-0">
                                {{ $t('Confidential') }}
                            </span>
                            <span class="ml-auto text-xs tabular-nums shrink-0" :class="isGroupAssigned(group) ? 'text-accent-600 font-medium' : 'text-text-subtle'">
                                {{ checkedCount(group) }}/{{ group.properties?.length ?? 0 }} {{ $t('Properties') }}
                            </span>
                            <component
                                :is="IconChevronDown"
                                class="h-4 w-4 text-text-subtle transition-transform shrink-0"
                                :class="expandedGroupIds.has(group.id) ? 'rotate-180' : ''"
                            />
                        </div>

                        <!-- Group properties -->
                        <div v-if="expandedGroupIds.has(group.id)" class="border-t border-border-subtle divide-y divide-border-subtle">
                            <div v-for="property in group.properties" :key="property.id" class="px-4 py-2 pl-11">
                                <div class="flex items-center gap-3">
                                    <ToolTipComponent
                                        v-if="isPropertyLocked(property)"
                                        direction="right"
                                        :tooltip-text="$t('This property is relevant for artwork functions and cannot be deselected')"
                                        icon="IconLock"
                                        icon-size="h-4 w-4"
                                    />
                                    <BaseCheckbox
                                        v-else
                                        :id="`type_property_${property.id}`"
                                        :model-value="checkedPropertyIds.has(property.id)"
                                        @update:model-value="toggleProperty(property)"
                                    />
                                    <span class="text-sm">{{ property.name }}</span>
                                    <span class="text-xs text-text-subtle bg-surface-sunken rounded px-2 py-0.5">
                                        {{ $t(propertyTypeLabels[property.type] ?? property.type) }}
                                    </span>
                                </div>
                                <div v-if="checkedPropertyIds.has(property.id)" class="ml-7 mt-1 flex flex-wrap items-center gap-x-4 gap-y-1">
                                    <BaseCheckbox
                                        :id="`type_property_${property.id}_required`"
                                        v-model="pivotData[property.id].is_required"
                                        :label="$t('Mandatory field')"
                                    />
                                    <BaseCheckbox
                                        :id="`type_property_${property.id}_list`"
                                        v-model="pivotData[property.id].show_in_list"
                                        :label="$t('Show in list view')"
                                    />
                                    <BaseCheckbox
                                        v-if="property.type !== 'upload'"
                                        :id="`type_property_${property.id}_filter`"
                                        v-model="pivotData[property.id].is_filterable"
                                        :label="$t('Filterable')"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                    </template>
                </draggable>
                <p v-if="propertiesError" class="mt-2 text-xs text-danger" role="alert">{{ propertiesError }}</p>
            </div>
        </div>
        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="form.processing" @click="$emit('close')" />
            <BaseUIButton
                variant="primary"
                :label="contactType ? 'Save' : 'Create'"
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
import draggable from 'vuedraggable'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import IconSelector from '@/Components/Icon/IconSelector.vue'
import ColorPickerComponent from '@/Components/Globale/ColorPickerComponent.vue'
import ToolTipComponent from '@/Components/ToolTips/ToolTipComponent.vue'
import { IconChevronDown, IconGripVertical } from '@tabler/icons-vue'
import { useTranslation } from '@/Composeables/Translation.js'
import { isNameTaken, succeededWithoutError } from '@/Pages/CRM/Settings/crmSettingsTools.js'

const $t = useTranslation()

const props = defineProps({
    contactType: { type: Object, default: null },
    propertyGroups: { type: Array, required: true },
    /** Namen der übrigen Kontakttypen für die Dublettenprüfung */
    otherNames: { type: Array, default: () => [] },
})

const emit = defineEmits(['close'])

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

const flagInfoParagraphs = [
    'Mandatory field: the property must be filled when creating or editing a contact and is marked with a red asterisk.',
    'Show in list view: the property gets its own sortable column in the contact list.',
    'Filterable: the property appears in the filter of the contact list.',
]

const form = useForm({
    name: props.contactType?.name ?? '',
    icon: props.contactType?.icon ?? '',
    color: props.contactType?.color ?? '#0d6be3',
    is_organization: Boolean(props.contactType?.is_organization),
    properties: [],
})

const nameIsTaken = computed(() => isNameTaken(props.otherNames, form.name, props.contactType?.name ?? ''))
const nameError = computed(() => (
    nameIsTaken.value ? $t('An entry with this name already exists.') : form.errors.name
))
const canSave = computed(() => form.name.trim() !== '' && !nameIsTaken.value && !form.processing)

// Fehler zu einzelnen Zuordnungen (properties.3.id …) gesammelt unter der Gruppenliste
const propertiesError = computed(() => Object.entries(form.errors)
    .find(([field]) => field === 'properties' || field.startsWith('properties.'))?.[1] ?? '')

// -- Assignment state, derived per property like the previous PropertyAssignmentModal --
const initialPivotData = {}
const assignedPropertyIds = []
for (const p of (props.contactType?.properties ?? [])) {
    assignedPropertyIds.push(p.id)
    initialPivotData[p.id] = {
        is_required: p.pivot?.is_required == true,
        show_in_list: p.pivot?.show_in_list == true,
        is_filterable: p.pivot?.is_filterable == true,
    }
}
for (const group of props.propertyGroups) {
    for (const p of (group.properties ?? [])) {
        if (!initialPivotData[p.id]) {
            initialPivotData[p.id] = { is_required: false, show_in_list: false, is_filterable: false }
        }
    }
}

const checkedPropertyIds = ref(new Set(assignedPropertyIds))
const pivotData = reactive(initialPivotData)
const expandedGroupIds = ref(new Set())

// Lokale, sortierbare Kopie der Gruppen: zugewiesene zuerst in der Typ-Reihenfolge
// (abgeleitet aus der Pivot-Sortierung von contactType.properties), Rest global.
const typeGroupOrder = new Map()
;(props.contactType?.properties ?? []).forEach((p, index) => {
    if (!typeGroupOrder.has(p.crm_property_group_id)) {
        typeGroupOrder.set(p.crm_property_group_id, index)
    }
})

const localGroups = ref(
    [...props.propertyGroups].sort((a, b) => {
        const ai = typeGroupOrder.has(a.id) ? typeGroupOrder.get(a.id) : Number.MAX_SAFE_INTEGER
        const bi = typeGroupOrder.has(b.id) ? typeGroupOrder.get(b.id) : Number.MAX_SAFE_INTEGER
        return ai - bi
    })
)

const isGroupLocked = (group) =>
    !!props.contactType?.is_system && !!group.is_system

const isPropertyLocked = (property) =>
    !!props.contactType?.is_system && !!property.is_system && checkedPropertyIds.value.has(property.id)

const checkedCount = (group) =>
    (group.properties ?? []).filter(p => checkedPropertyIds.value.has(p.id)).length

const isGroupAssigned = (group) => checkedCount(group) > 0

const isGroupFullyChecked = (group) =>
    (group.properties?.length ?? 0) > 0 && checkedCount(group) === group.properties.length

const isGroupPartiallyChecked = (group) => {
    const count = checkedCount(group)
    return count > 0 && count < (group.properties?.length ?? 0)
}

const assignedGroupCount = computed(() =>
    props.propertyGroups.filter(g => isGroupAssigned(g)).length
)

const toggleExpanded = (groupId) => {
    if (expandedGroupIds.value.has(groupId)) {
        expandedGroupIds.value.delete(groupId)
    } else {
        expandedGroupIds.value.add(groupId)
    }
}

const toggleGroup = (group) => {
    if (isGroupFullyChecked(group)) {
        // Locked (system) properties stay assigned
        for (const p of (group.properties ?? [])) {
            if (!isPropertyLocked(p)) {
                checkedPropertyIds.value.delete(p.id)
            }
        }
    } else {
        for (const p of (group.properties ?? [])) {
            checkedPropertyIds.value.add(p.id)
        }
        expandedGroupIds.value.add(group.id)
    }
}

const toggleProperty = (property) => {
    if (isPropertyLocked(property)) {
        return
    }
    if (checkedPropertyIds.value.has(property.id)) {
        checkedPropertyIds.value.delete(property.id)
    } else {
        checkedPropertyIds.value.add(property.id)
    }
}

const submit = () => {
    if (!canSave.value) {
        return
    }
    form.name = form.name.trim()
    // Reihenfolge der (gedraggten) Gruppen in fortlaufende Pivot-sort_order übersetzen
    let sortCounter = 0
    form.properties = []
    for (const group of localGroups.value) {
        for (const prop of (group.properties ?? [])) {
            if (!checkedPropertyIds.value.has(prop.id)) continue
            form.properties.push({
                id: prop.id,
                is_required: pivotData[prop.id]?.is_required ?? false,
                show_in_list: pivotData[prop.id]?.show_in_list ?? false,
                is_filterable: prop.type === 'upload' ? false : (pivotData[prop.id]?.is_filterable ?? false),
                sort_order: ++sortCounter,
            })
        }
    }

    // Abgelehnt mit Fehler-Flash: Dialog bleibt offen, die Meldung kommt als Toast
    const options = {
        preserveScroll: true,
        onSuccess: (page) => {
            if (succeededWithoutError(page)) {
                emit('close')
            }
        },
    }
    if (props.contactType) {
        form.patch(route('crm.types.update', props.contactType.id), options)
    } else {
        form.post(route('crm.types.store'), options)
    }
}
</script>
