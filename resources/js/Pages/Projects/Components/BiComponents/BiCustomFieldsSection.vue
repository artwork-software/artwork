<template>
    <div v-if="fields.length > 0">
        <div class="space-y-3">
            <div v-for="field in fields" :key="field.id">
                <!-- TextField: lokal puffern, erst bei blur speichern —
                     sonst feuert jeder Tastendruck einen PATCH -->
                <div v-if="field.type === 'TextField'">
                    <BaseInput
                        :id="'bi_custom_' + field.id"
                        :model-value="getTextValue(field.id)"
                        @update:model-value="val => localValues[field.id] = { text: val }"
                        @blur="saveTextField(field.id, getTextValue(field.id))"
                        :label="field.name"
                        without-translation
                        :disabled="!canEdit"
                        :maxlength="componentTextLimit(field.data) ?? undefined"
                    />
                    <div
                        v-if="canEdit && componentTextCounter(getTextValue(field.id), field.data)"
                        class="mt-1 text-xs text-end text-text-muted"
                    >
                        {{ componentTextCounter(getTextValue(field.id), field.data).label }}
                    </div>
                </div>

                <!-- TextArea -->
                <div v-else-if="field.type === 'TextArea'">
                    <BaseTextarea
                        :id="'bi_custom_' + field.id"
                        :model-value="getTextValue(field.id)"
                        @update:model-value="val => localValues[field.id] = { text: val }"
                        @blur="saveTextField(field.id, getTextValue(field.id))"
                        :label="field.name"
                        :rows="3"
                        :disabled="!canEdit"
                        :maxlength="componentTextLimit(field.data) ?? undefined"
                        show-counter
                    />
                </div>

                <!-- Checkbox -->
                <div v-else-if="field.type === 'Checkbox'">
                    <BaseCheckbox
                        :id="'bi_custom_' + field.id"
                        :model-value="!!getCheckedValue(field.id)"
                        @update:model-value="checked => saveCheckbox(field.id, checked)"
                        :label="field.name"
                        :disabled="!canEdit"
                    />
                </div>

                <!-- DropDown -->
                <div v-else-if="field.type === 'DropDown'">
                    <ArtworkBaseListbox
                        :model-value="getSelectedValue(field)"
                        @update:model-value="val => saveDropdown(field, val)"
                        :items="getDropdownOptions(field)"
                        by="value"
                        option-label="value"
                        :label="field.name"
                        :multiple="allowsMultipleSelection(field.type, field.data)"
                        :disabled="!canEdit"
                    />
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { publishComponentValue } from "@/Composeables/Listener/projectComponentValueSync.js";
import { reactive } from 'vue';
import BaseInput from '@/Artwork/Inputs/BaseInput.vue';
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue';
import BaseTextarea from '@/Artwork/Inputs/BaseTextarea.vue';
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue';
import { useBiSaveFeedback, BI_REQUEST_CONFIG } from '@/Composeables/BiSaveFeedback.js';
import { allowsMultipleSelection, selectedValues } from '@/Helper/ComponentSelection.js';
import { componentTextCounter, componentTextLimit } from '@/Helper/componentTextLimit.js';

const props = defineProps({
    fields: { type: Array, default: () => [] },
    fieldValues: { type: Object, default: () => ({}) },
    canEdit: { type: Boolean, default: false },
    projectId: { type: [Number, String], required: true },
});

const emit = defineEmits(['updated']);

// Local reactive copy of values keyed by component_id
const localValues = reactive({});

// Initialize local values from props
for (const [componentId, record] of Object.entries(props.fieldValues)) {
    localValues[componentId] = record.data || {};
}

function getTextValue(fieldId) {
    return localValues[fieldId]?.text ?? '';
}

function getCheckedValue(fieldId) {
    return localValues[fieldId]?.checked ?? false;
}

// Einzelauswahl: Option|null, Mehrfachauswahl: Option[]
function getSelectedValue(field) {
    const values = selectedValues(localValues[field.id]?.selected);
    if (allowsMultipleSelection(field.type, field.data)) {
        return values.map((value) => ({ value }));
    }
    return values.length ? { value: values[0] } : null;
}

function getDropdownOptions(field) {
    return field.data?.options || [];
}

async function saveTextField(fieldId, value) {
    localValues[fieldId] = { text: value };
    await saveValue(fieldId, { text: value });
}

async function saveCheckbox(fieldId, checked) {
    localValues[fieldId] = { checked };
    await saveValue(fieldId, { checked });
}

async function saveDropdown(field, item) {
    const value = Array.isArray(item)
        ? item.map((entry) => entry?.value ?? entry)
        : (item?.value ?? item);
    localValues[field.id] = { selected: value };
    await saveValue(field.id, { selected: value });
}

const biSave = useBiSaveFeedback();

async function saveValue(componentId, data) {
    let response = null;
    const ok = await biSave.run(async () => {
        response = await axios.patch(
            route('project.tab.component.update', {
                project: props.projectId,
                component: componentId,
            }),
            { data }, BI_REQUEST_CONFIG
        );
    });
    if (ok) {
        // Der Broadcast geht toOthers – Instanzen derselben Komponente auf dieser Seite lokal abgleichen
        const savedValue = response?.data?.project_value;
        if (savedValue) {
            publishComponentValue(props.projectId, componentId, savedValue);
        }
        emit('updated');
    }
}
</script>
