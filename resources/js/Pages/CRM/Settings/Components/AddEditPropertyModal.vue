<template>
    <ArtworkBaseModal
        :title="property ? 'Edit property' : 'New property'"
        description="Define a property for CRM contacts."
        @close="$emit('close')"
    >
        <div class="space-y-4">
            <BaseInput id="prop_name" v-model="form.name" label="Name" required :error="nameError" />
            <ArtworkBaseListbox
                v-model="selectedPropertyType"
                :items="availablePropertyTypeOptions"
                by="id"
                option-label="name"
                option-key="id"
                :label="$t('Type')"
                :use-translations="true"
                :placeholder="$t('Please select')"
            />
            <p v-if="form.errors.type" class="mt-1 text-xs text-danger" role="alert">{{ form.errors.type }}</p>
            <BaseInput id="prop_tooltip" v-model="form.tooltip_text" :label="$t('Tooltip text')" :error="form.errors.tooltip_text" />

            <!-- Mehrfachauswahl: Darstellung -->
            <div v-if="form.type === 'multiselect'" class="space-y-1">
                <ArtworkBaseListbox
                    v-model="selectedMultiselectDisplay"
                    :items="multiselectDisplayOptions"
                    by="id"
                    option-label="name"
                    option-key="id"
                    :label="$t('Display')"
                    :use-translations="true"
                />
                <p v-if="isTypeLockedToMultiselect" class="text-xs text-text-subtle">
                    {{ $t('A multiple choice property cannot be changed back to another type.') }}
                </p>
            </div>

            <!-- Select values input -->
            <div v-if="form.type === 'select' || form.type === 'multiselect'" class="space-y-2">
                <label class="componentLabel">{{ $t('Selection values') }}</label>
                <BaseSortableList v-model="form.select_values" labeled>
                    <template #default="{ index }">
                        <BaseInput
                            :id="'select_value_' + index"
                            v-model="form.select_values[index]"
                            :label="$t('Selection value {index}', { index: index + 1 })"
                        />
                    </template>
                    <template #actions="{ remove }">
                        <SettingsRowAction icon="IconX" :label="$t('Remove')" danger @click="remove" />
                    </template>
                </BaseSortableList>
                <BaseUIButton variant="ghost" size="sm" icon="IconCirclePlus" label="Add option" @click="form.select_values.push('')" />
                <p v-if="form.errors.select_values" class="text-xs text-danger" role="alert">{{ form.errors.select_values }}</p>
            </div>

            <!-- Kontakttypen: nur dort erscheint die Eigenschaft auf der Kontaktseite -->
            <div v-if="contactTypes.length" class="space-y-2">
                <label class="componentLabel">{{ $t('Show for contact types') }}</label>
                <p class="text-xs text-text-subtle">
                    {{ $t('The property only appears on contacts of the selected contact types.') }}
                </p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-2">
                    <BaseCheckbox
                        v-for="type in contactTypes"
                        :key="type.id"
                        :id="`prop_contact_type_${type.id}`"
                        :model-value="form.contact_type_ids.includes(type.id)"
                        :label="$t(type.name)"
                        :disabled="isContactTypeLocked(type)"
                        @update:model-value="(checked) => toggleContactType(type.id, checked)"
                    />
                </div>
                <p v-if="!form.contact_type_ids.length" class="text-xs text-warning">
                    {{ $t('Without a contact type the property is not shown on any contact.') }}
                </p>
                <p v-if="form.errors.contact_type_ids" class="text-xs text-danger" role="alert">{{ form.errors.contact_type_ids }}</p>
            </div>
        </div>
        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="form.processing" @click="$emit('close')" />
            <BaseUIButton
                variant="primary"
                :label="property ? 'Save' : 'Create'"
                icon="IconCheck"
                :disabled="!canSave"
                :processing="form.processing"
                @click="submit"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed } from 'vue'
import { useForm } from '@inertiajs/vue3'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseSortableList from '@/Artwork/Inputs/BaseSortableList.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import { useTranslation } from '@/Composeables/Translation.js'
import { isNameTaken, succeededWithoutError } from '@/Pages/CRM/Settings/crmSettingsTools.js'

const $t = useTranslation()

const props = defineProps({
    property: { type: Object, default: null },
    groupId: { type: Number, required: true },
    contactTypes: { type: Array, default: () => [] },
    // Kontakttypen, die die Gruppe bereits nutzen: Vorauswahl für eine neue Eigenschaft
    groupContactTypeIds: { type: Array, default: () => [] },
    /** Namen aller übrigen Eigenschaften: der Name ist über alle Gruppen hinweg eindeutig */
    otherNames: { type: Array, default: () => [] },
})

const emit = defineEmits(['close'])

const propertyTypeOptions = [
    { id: 'text', name: 'Text' },
    { id: 'textarea', name: 'Textarea' },
    { id: 'number', name: 'Number' },
    { id: 'date', name: 'Date' },
    { id: 'checkbox', name: 'Checkbox' },
    { id: 'select', name: 'Selection' },
    { id: 'multiselect', name: 'Multiple choice' },
    { id: 'link', name: 'Link' },
    { id: 'upload', name: 'Upload' },
]

const form = useForm({
    crm_property_group_id: props.property?.crm_property_group_id ?? props.groupId,
    name: props.property?.name ?? '',
    type: props.property?.type ?? 'text',
    tooltip_text: props.property?.tooltip_text ?? '',
    select_values: props.property?.select_values ?? [],
    multiselect_display: props.property?.multiselect_display ?? 'checkboxes',
    contact_type_ids: props.property
        ? (props.property.contact_types ?? []).map((type) => type.id)
        : [...props.groupContactTypeIds],
})

const nameIsTaken = computed(() => isNameTaken(props.otherNames, form.name, props.property?.name ?? ''))
const nameError = computed(() => (
    nameIsTaken.value ? $t('A property with this name already exists.') : form.errors.name
))
const canSave = computed(() => form.name.trim() !== '' && !nameIsTaken.value && !form.processing)

// Systemeigenschaften bleiben an Systemtypen hängen (Gegenstück zu CrmPropertyService::syncContactTypes)
const isContactTypeLocked = (type) =>
    !!props.property?.is_system && !!type.is_system && form.contact_type_ids.includes(type.id)

const toggleContactType = (typeId, checked) => {
    form.contact_type_ids = checked
        ? [...new Set([...form.contact_type_ids, typeId])]
        : form.contact_type_ids.filter((id) => id !== typeId)
}

const multiselectDisplayOptions = [
    { id: 'checkboxes', name: 'Checkboxes' },
    { id: 'dropdown', name: 'Dropdown with multiple selection' },
]

const selectedMultiselectDisplay = computed({
    get: () => multiselectDisplayOptions.find(o => o.id === form.multiselect_display) ?? multiselectDisplayOptions[0],
    set: (val) => { form.multiselect_display = val?.id ?? 'checkboxes' },
})

// Mehrfachauswahl nur neu oder aus einer Einfachauswahl; eine bestehende Mehrfachauswahl bleibt es
// (Gegenstück zu CrmPropertyService::assertTypeChangeKeepsValues)
const isTypeLockedToMultiselect = computed(() => props.property?.type === 'multiselect')
const availablePropertyTypeOptions = computed(() => {
    if (isTypeLockedToMultiselect.value) {
        return propertyTypeOptions.filter((option) => option.id === 'multiselect')
    }
    if (props.property && props.property.type !== 'select') {
        return propertyTypeOptions.filter((option) => option.id !== 'multiselect')
    }
    return propertyTypeOptions
})

const selectedPropertyType = computed({
    get: () => propertyTypeOptions.find(o => o.id === form.type) ?? null,
    set: (val) => { form.type = val?.id ?? 'text' },
})

const submit = () => {
    if (!canSave.value) {
        return
    }
    form.name = form.name.trim()
    // Abgelehnt mit Fehler-Flash (z. B. Systemeigenschaft): Dialog bleibt offen, die Meldung kommt als Toast
    const options = {
        preserveScroll: true,
        onSuccess: (page) => {
            if (succeededWithoutError(page)) {
                emit('close')
            }
        },
    }
    if (props.property) {
        form.patch(route('crm.properties.update', props.property.id), options)
    } else {
        form.post(route('crm.properties.store'), options)
    }
}
</script>
