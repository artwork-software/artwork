<template>
    <ArtworkBaseModal
        :title="projectPrintLayout ? 'Edit Print Layout' : 'Create Print Layout'"
        :description="projectPrintLayout ? 'Edit the print layout' : 'Create a new print layout'"
        modal-size="sm:max-w-3xl"
        @close="emits('close')"
    >
        <form id="createOrUpdateProjectPrintLayoutForm" class="grid gap-6 md:grid-cols-[1fr_200px]" @submit.prevent="createOrUpdate">
            <div class="space-y-5">
                <!-- Allgemein -->
                <section class="space-y-4">
                    <h3 class="font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t('General') }}</h3>
                    <BaseInput
                        id="print_layout_name"
                        v-model="createOrUpdateForm.name"
                        label="Name"
                        required
                        :error="createOrUpdateForm.errors.name"
                    />
                    <BaseInput
                        id="print_layout_description"
                        v-model="createOrUpdateForm.description"
                        label="Description"
                        :error="createOrUpdateForm.errors.description"
                    />
                </section>

                <!-- Spalten -->
                <section class="space-y-3 border-t border-border-hairline pt-4">
                    <div>
                        <h3 class="font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t('Columns') }}</h3>
                        <p class="ui-hint mt-1">
                            {{ isEditing
                                ? $t('The number of columns is fixed once the layout has been created.')
                                : $t('How many components sit next to each other in header, body and footer. Cannot be changed later.') }}
                        </p>
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div v-for="column in columnSettings" :key="column.key">
                            <span class="mb-1 block font-lexend text-xs font-medium text-text">{{ $t(column.label) }}</span>
                            <div class="inline-flex gap-[2px] rounded-[8px] bg-border-subtle p-[3px]" role="radiogroup" :aria-label="$t(column.label)">
                                <button
                                    v-for="count in column.max"
                                    :key="count"
                                    type="button"
                                    role="radio"
                                    class="inline-flex h-[26px] min-w-[28px] items-center justify-center rounded-[6px] px-2 text-[12.5px] font-semibold tabular-nums transition disabled:cursor-not-allowed"
                                    :class="Number(createOrUpdateForm[column.key]) === count
                                        ? 'bg-surface text-text shadow-raised'
                                        : 'text-text-muted hover:bg-white/60 disabled:hover:bg-transparent'"
                                    :aria-checked="Number(createOrUpdateForm[column.key]) === count"
                                    :disabled="isEditing"
                                    @click="createOrUpdateForm[column.key] = count"
                                >
                                    {{ count }}
                                </button>
                            </div>
                        </div>
                    </div>
                    <BaseAlertComponent
                        v-if="parseInt(createOrUpdateForm.columns_body) > 1"
                        type="warning"
                        message="The columns of the main part are set to more than 1, which makes the print layout less legible and it is no longer possible to add the components marked as “special components”."
                        use-translation
                        class="!mb-0"
                    />
                </section>

                <!-- Seite -->
                <section class="space-y-3 border-t border-border-hairline pt-4">
                    <h3 class="font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t('Page') }}</h3>
                    <div class="max-w-[220px]">
                        <BaseInput
                            id="print_layout_page_margin_left_mm"
                            v-model="createOrUpdateForm.page_margin_left_mm"
                            type="number"
                            :min="0"
                            :max="maxIndent"
                            :step="1"
                            label="Left indent (mm)"
                            :error="createOrUpdateForm.errors.page_margin_left_mm"
                        />
                    </div>
                    <p class="ui-hint">{{ $t('Moves all content to the right, e.g. to leave room for punching or binding. 0 mm keeps the previous layout.') }}</p>
                </section>

                <section class="border-t border-border-hairline pt-4">
                    <ArtworkBaseToggle
                        id="print_layout_is_active"
                        v-model="createOrUpdateForm.is_active"
                        label="Should this print layout be available?"
                        use-translation
                    />
                </section>
            </div>

            <!-- Seitenvorschau: Spalten und Einrückung auf einen Blick -->
            <aside class="hidden md:block" aria-hidden="true">
                <p class="mb-2 font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-text-muted">{{ $t('Preview') }}</p>
                <div class="relative aspect-[210/297] w-full overflow-hidden rounded-md border border-border bg-white shadow-raised">
                    <div
                        class="absolute inset-y-0 left-0 transition-all"
                        :class="indentMm > 0 ? 'border-r border-dashed border-accent-300 bg-accent-100' : ''"
                        :style="{ width: indentPercent + '%' }"
                    />
                    <div class="absolute inset-0 flex flex-col gap-1.5 p-2 transition-all" :style="{ paddingLeft: `calc(${indentPercent}% + 0.5rem)` }">
                        <div class="grid gap-1" :style="previewColumns('columns_header')">
                            <div v-for="n in Number(createOrUpdateForm.columns_header)" :key="'h' + n" class="h-4 rounded-sm bg-border-subtle" />
                        </div>
                        <div class="grid flex-1 content-start gap-1" :style="previewColumns('columns_body')">
                            <div v-for="n in Number(createOrUpdateForm.columns_body) * 4" :key="'b' + n" class="h-6 rounded-sm bg-accent-100" />
                        </div>
                        <div class="grid gap-1" :style="previewColumns('columns_footer')">
                            <div v-for="n in Number(createOrUpdateForm.columns_footer)" :key="'f' + n" class="h-3 rounded-sm bg-border-subtle" />
                        </div>
                    </div>
                </div>
                <dl class="mt-2 space-y-0.5 text-[11px] text-text-muted">
                    <div class="flex justify-between"><dt>{{ $t('Header') }}</dt><dd class="tabular-nums">{{ createOrUpdateForm.columns_header }}</dd></div>
                    <div class="flex justify-between"><dt>{{ $t('Body') }}</dt><dd class="tabular-nums">{{ createOrUpdateForm.columns_body }}</dd></div>
                    <div class="flex justify-between"><dt>{{ $t('Footer') }}</dt><dd class="tabular-nums">{{ createOrUpdateForm.columns_footer }}</dd></div>
                    <div class="flex justify-between"><dt>{{ $t('Indent') }}</dt><dd class="tabular-nums">{{ indentMm }} mm</dd></div>
                </dl>
            </aside>
        </form>
        <template #footer>
            <BaseUIButton
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="createOrUpdateForm.processing"
                @click="emits('close')"
            />
            <BaseUIButton
                type="submit"
                form="createOrUpdateProjectPrintLayoutForm"
                :label="isEditing ? 'Update' : 'Create'"
                variant="primary"
                icon="IconDeviceFloppy"
                :processing="createOrUpdateForm.processing"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed} from "vue";
import {useForm} from "@inertiajs/vue3";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import ArtworkBaseToggle from "@/Artwork/Toggles/ArtworkBaseToggle.vue";
import BaseAlertComponent from "@/Components/Alerts/BaseAlertComponent.vue";

defineOptions({name: 'CreateOrUpdateProjectPrintLayoutModal'})

const props = defineProps({
    projectPrintLayout: {
        type: Object,
        required: false,
        default: null,
    },
})

const emits = defineEmits([
    'close',
])

// Spaltenzahlen sind nach dem Anlegen fest (bestehende Komponenten hängen daran)
const isEditing = computed(() => Boolean(props.projectPrintLayout))

// Gespiegelt aus ProjectPrintLayout::MAX_PAGE_MARGIN_LEFT_MM
const maxIndent = 60
const A4_WIDTH_MM = 210

const columnSettings = [
    {key: 'columns_header', label: 'Header columns', max: 5},
    {key: 'columns_body', label: 'Body columns', max: 3},
    {key: 'columns_footer', label: 'Footer columns', max: 5},
]

/**
 * Form for creating or updating a project print layout
 */
const createOrUpdateForm = useForm({
    id: props.projectPrintLayout ? props.projectPrintLayout.id : null,
    name: props.projectPrintLayout ? props.projectPrintLayout.name : '',
    description: props.projectPrintLayout ? props.projectPrintLayout.description : '',
    columns_header: props.projectPrintLayout ? props.projectPrintLayout.columns_header : 1,
    columns_footer: props.projectPrintLayout ? props.projectPrintLayout.columns_footer : 1,
    columns_body: props.projectPrintLayout ? props.projectPrintLayout.columns_body : 1,
    page_margin_left_mm: props.projectPrintLayout ? (props.projectPrintLayout.page_margin_left_mm ?? 0) : 0,
    is_active: props.projectPrintLayout ? Boolean(props.projectPrintLayout.is_active) : true,
})

const indentMm = computed(() => Math.min(maxIndent, Math.max(0, parseInt(createOrUpdateForm.page_margin_left_mm, 10) || 0)))
const indentPercent = computed(() => (indentMm.value / A4_WIDTH_MM) * 100)

const previewColumns = (key) => ({
    gridTemplateColumns: `repeat(${Number(createOrUpdateForm[key]) || 1}, minmax(0, 1fr))`,
})

const createOrUpdate = () => {
    if (createOrUpdateForm.processing) {
        return
    }
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            emits('close')
        }
    }
    createOrUpdateForm.transform((data) => ({...data, page_margin_left_mm: indentMm.value}))
    if (props.projectPrintLayout) {
        createOrUpdateForm.patch(route('project-print-layout.update', props.projectPrintLayout.id), options)
    } else {
        createOrUpdateForm.post(route('project-print-layout.store'), options)
    }
}
</script>
