<template>
    <div class="mx-auto w-full ">
        <div class="flex flex-col space-y-6">

            <!-- Kopfbereich -->
            <section class="r">
                <h1 class="text-lg font-semibold text-text">
                    {{ $t('EXCEL_BUDGET_BY_BUDGET_DEADLINE_EXPORT') }}
                </h1>
                <p class="mt-1 text-sm text-text-muted">
                    {{ $t('All project budgets whose budget key date is between the following dates are exported.') }}
                </p>
            </section>

            <!-- Vorlage -->
            <section class="space-y-3 rounded-2xl border border-border-subtle bg-white p-6 shadow-sm">
                <h2 class="text-sm font-semibold text-text">{{ $t('Template') }}</h2>
                <div class="flex flex-wrap items-end gap-2">
                    <div class="min-w-64 flex-1">
                        <BaseCombobox
                            v-model="selectedTemplateId"
                            :items="templates"
                            option-label="name"
                            option-key="id"
                            :placeholder="$t('No template')"
                            @update:model-value="applyTemplate"
                        />
                    </div>
                    <button
                        v-if="selectedTemplateId !== null"
                        type="button"
                        class="mb-2 rounded p-1 text-text-subtle hover:text-text"
                        :title="$t('Use without template')"
                        :aria-label="$t('Use without template')"
                        @click="selectedTemplateId = null"
                    >
                        <IconX class="size-4" stroke-width="1.5" />
                    </button>
                    <BaseUIButton
                        v-if="selectedTemplate?.can_manage"
                        :label="$t('Update template')"
                        icon="IconDeviceFloppy"
                        :disabled="currentDesiredColumns.length === 0 || savingTemplate"
                        @click="saveTemplate(selectedTemplate)"
                    />
                    <BaseUIButton
                        v-if="selectedTemplate?.can_manage"
                        :label="$t('Delete')"
                        is-delete-button
                        :disabled="savingTemplate"
                        @click="deleteTemplate"
                    />
                    <BaseUIButton
                        :label="$t('Save as new template')"
                        icon="IconPlus"
                        :disabled="currentDesiredColumns.length === 0"
                        @click="showNewTemplateName = !showNewTemplateName"
                    />
                </div>
                <div v-if="showNewTemplateName" class="flex flex-wrap items-end gap-2">
                    <div class="min-w-64 flex-1">
                        <BaseInput
                            id="budgetDeadlineTemplateName"
                            v-model="newTemplateName"
                            label="Template name"
                        />
                    </div>
                    <BaseUIButton
                        :label="$t('Save')"
                        icon="IconDeviceFloppy"
                        is-add-button
                        :disabled="newTemplateName.trim() === '' || savingTemplate"
                        @click="saveTemplate(null)"
                    />
                </div>
                <p class="text-xs text-text-subtle">
                    {{ $t('Templates are visible to everyone who may use this export. They store the variant, the columns with their order and the time period.') }}
                </p>
                <p v-if="templateError" class="text-xs text-danger" role="alert">{{ templateError }}</p>
                <p v-else-if="templateMessage" class="text-xs text-success" role="status">{{ templateMessage }}</p>
            </section>

            <!-- Umschalter Aggregiert / Detailliert -->
            <section class="rounded-2xl border border-border-subtle bg-white p-6 shadow-sm">

                <SwitchDualLabel
                    v-model="generateDetailedExport"
                    :left-label="$t('Aggregated projects')"
                    :right-label="$t('Itemised projects')"
                    size="md"
                    icon="IconGeometry"
                    :disabled="false"
                />
            </section>

            <!-- Zeitraum -->
            <section class="rounded-2xl border border-border-subtle bg-white p-6 shadow-sm">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <BaseInput
                        type="date"
                        id="startDate"
                        :label="$t('Start date')"
                        v-model="startBudgetDeadline"
                    />
                    <BaseInput
                        type="date"
                        id="endDate"
                        :label="$t('End date')"
                        v-model="endBudgetDeadline"
                    />
                </div>

                <p v-if="showMandatoryFieldsErrorText" class="mt-3 text-xs text-danger text-center">
                    {{ $t('You must specify both the start and end date. Then start the export again.') }}
                </p>
            </section>

            <!-- Spaltenauswahl -->
            <section class="rounded-2xl border border-border-subtle bg-white p-6 shadow-sm space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-text">{{ $t('Columns') }}</h2>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 text-sm text-text-muted hover:text-text"
                        @click="showColumns = !showColumns"
                    >
                        <span v-if="!showColumns">{{ $t('Show') }}</span>
                        <span v-else>{{ $t('Hide') }}</span>
                        <IconChevronDown v-if="!showColumns" class="h-5 w-5" />
                        <IconChevronUp v-else class="h-5 w-5" />
                    </button>
                </div>

                <div v-if="showColumns" class="space-y-2">
                    <p class="text-xs text-text-subtle">
                        {{ $t('Drag the columns into the order in which they should appear in the export.') }}
                    </p>
                    <draggable
                        :list="currentColumnList"
                        item-key="key"
                        handle=".budget-export-column-handle"
                        class="space-y-1"
                    >
                        <template #item="{ element }">
                            <div class="flex items-center gap-2 rounded-lg border border-border-subtle bg-white px-2.5 py-1.5">
                                <IconGripVertical
                                    class="budget-export-column-handle size-4 shrink-0 cursor-grab text-text-subtle"
                                    stroke-width="1.5"
                                />
                                <input
                                    :id="`budget-export-cb-${element.key}`"
                                    v-model="element.checked"
                                    type="checkbox"
                                    class="input-checklist"
                                />
                                <label
                                    :for="`budget-export-cb-${element.key}`"
                                    class="text-xs text-text-muted cursor-pointer hover:text-success"
                                >
                                    {{ $t(element.label) }}
                                </label>
                            </div>
                        </template>
                    </draggable>
                </div>

                <p v-if="showNoColumnsErrorText" class="text-xs text-danger text-center">
                    {{ $t('Please select at least one column for the export.') }}
                </p>
            </section>

            <!-- Aktion -->
            <section class="flex items-center justify-end">
                <BaseUIButton
                    @click="downloadExportProjectBudgetsByBudgetDeadline()"
                    :label="$t('Export')"
                    icon="IconFileExport"
                    is-add-button
                />
            </section>

        </div>
    </div>
</template>

<script setup>
import {IconChevronDown, IconChevronUp, IconGripVertical, IconX} from "@tabler/icons-vue";
import { computed, onMounted, ref } from "vue";
import axios from "axios";
import draggable from "vuedraggable";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import BaseCombobox from "@/Artwork/Inputs/BaseCombobox.vue";
import SwitchDualLabel from "@/Artwork/Toggles/SwitchDualLabel.vue";
import {useTranslation} from "@/Composeables/Translation.js";
import {
    aggregatedColumns,
    detailedColumns,
    initialColumnList,
    selectedColumnKeys,
    columnListFromTemplate,
} from "@/Layouts/Components/Export/budgetDeadlineExportColumns.js";

const $t = useTranslation();
const emits = defineEmits(['close']);

const startBudgetDeadline = ref(null);
const endBudgetDeadline = ref(null);
const showMandatoryFieldsErrorText = ref(false);
const showNoColumnsErrorText = ref(false);
const generateDetailedExport = ref(false);
const showColumns = ref(false);

// Getrennte, sortierbare Spaltenliste je Variante, damit beim Umschalten nichts verloren geht
const columnListAggregated = ref(initialColumnList(aggregatedColumns));
const columnListDetailed = ref(initialColumnList(detailedColumns));

const currentColumnList = computed(() =>
    generateDetailedExport.value ? columnListDetailed.value : columnListAggregated.value
);

// Angehakte Spalten in der eingestellten Reihenfolge
const currentDesiredColumns = computed(() => selectedColumnKeys(currentColumnList.value));

// --- Vorlagen (Variante, Spaltenreihenfolge, Zeitraum) ---
const templates = ref([]);
const selectedTemplateId = ref(null);
const showNewTemplateName = ref(false);
const newTemplateName = ref('');
const savingTemplate = ref(false);
const templateMessage = ref('');
const templateError = ref('');

const selectedTemplate = computed(() =>
    templates.value.find((template) => template.id === selectedTemplateId.value) ?? null
);

const loadTemplates = async () => {
    templates.value = (await axios.get(route('projects.export.budget-templates.index'))).data;
};

const applyTemplate = () => {
    const template = selectedTemplate.value;
    templateMessage.value = '';
    templateError.value = '';
    if (!template) {
        return;
    }

    generateDetailedExport.value = !!template.is_detailed;
    if (template.is_detailed) {
        columnListDetailed.value = columnListFromTemplate(detailedColumns, template.columns);
    } else {
        columnListAggregated.value = columnListFromTemplate(aggregatedColumns, template.columns);
    }
    startBudgetDeadline.value = template.start_date ?? startBudgetDeadline.value;
    endBudgetDeadline.value = template.end_date ?? endBudgetDeadline.value;
    showColumns.value = true;
};

const saveTemplate = async (template) => {
    savingTemplate.value = true;
    templateError.value = '';
    templateMessage.value = '';
    const data = {
        name: template ? template.name : newTemplateName.value.trim(),
        is_detailed: generateDetailedExport.value,
        columns: currentDesiredColumns.value,
        start_date: startBudgetDeadline.value || null,
        end_date: endBudgetDeadline.value || null,
    };
    try {
        const response = template
            ? await axios.patch(route('projects.export.budget-templates.update', template.id), data)
            : await axios.post(route('projects.export.budget-templates.store'), data);
        await loadTemplates();
        selectedTemplateId.value = response.data.id;
        showNewTemplateName.value = false;
        newTemplateName.value = '';
        templateMessage.value = $t('Template saved.');
    } catch (error) {
        const errors = error.response?.data?.errors ?? {};
        templateError.value = Object.values(errors)[0]?.[0] ?? $t('Template could not be saved.');
    } finally {
        savingTemplate.value = false;
    }
};

const deleteTemplate = async () => {
    const template = selectedTemplate.value;
    if (!template || !window.confirm($t('Delete template "{0}"?', [template.name]))) {
        return;
    }
    savingTemplate.value = true;
    try {
        await axios.delete(route('projects.export.budget-templates.destroy', template.id));
        selectedTemplateId.value = null;
        await loadTemplates();
    } finally {
        savingTemplate.value = false;
    }
};

onMounted(loadTemplates);

const downloadExportProjectBudgetsByBudgetDeadline = () => {
    showMandatoryFieldsErrorText.value = !startBudgetDeadline.value || !endBudgetDeadline.value;
    showNoColumnsErrorText.value = currentDesiredColumns.value.length === 0;

    if (showMandatoryFieldsErrorText.value || showNoColumnsErrorText.value) {
        return;
    }

    window.open(
        route(
            'projects.export.budgetByBudgetDeadline',
            {
                startBudgetDeadline: startBudgetDeadline.value,
                endBudgetDeadline: endBudgetDeadline.value,
                type: generateDetailedExport.value ? 1 : 0,
                desiredColumns: currentDesiredColumns.value
            }
        ),
        '_blank',
        'noopener'
    );

    emits.call(this, 'close');
};
</script>
