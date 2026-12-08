<template>
    <ArtworkBaseModal
        :title="$t('Add component')"
        :description="targetLabel"
        modal-size="sm:max-w-2xl"
        @close="emits('close')"
    >
        <div class="space-y-4">
            <div @keydown.down.prevent="moveActive(1)" @keydown.up.prevent="moveActive(-1)" @keydown.enter.prevent="pickActive">
                <BaseInput
                    id="print-layout-component-search"
                    v-model="search"
                    type="text"
                    :label="$t('Search components')"
                    autocomplete="off"
                />
                <p class="ui-hint mt-1">{{ $t('Searches name, type and label. Enter adds the highlighted component.') }}</p>
            </div>

            <div class="max-h-[55vh] min-h-[200px] overflow-y-auto pr-1" role="listbox" :aria-label="$t('Components')">
                <template v-for="group in groups" :key="group.key">
                    <h3 class="sticky top-0 z-[1] bg-surface pb-1 pt-2 font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">
                        {{ group.special ? $t('Special components') : $t(group.key) }}
                    </h3>
                    <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                        <button
                            v-for="component in group.components"
                            :key="component.id"
                            type="button"
                            role="option"
                            :aria-selected="activeId === component.id"
                            :aria-disabled="!!reasonFor(component)"
                            :data-picker-id="component.id"
                            class="flex min-h-[52px] w-full items-center gap-3 rounded-lg border px-3 py-2 text-left transition"
                            :class="[
                                reasonFor(component)
                                    ? 'cursor-not-allowed border-border-subtle bg-surface-sunken/60 opacity-60'
                                    : 'border-border-subtle hover:border-accent-300 hover:bg-accent-50',
                                activeId === component.id ? 'ring-2 ring-accent-600/50 border-accent-300 bg-accent-50' : '',
                            ]"
                            :title="reasonFor(component) ? $t(reasonFor(component)) : ''"
                            :disabled="processing"
                            @mouseenter="activeId = component.id"
                            @click="pick(component)"
                        >
                            <ComponentIcons :type="component.type" />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-[13px] font-semibold text-text">{{ $t(component.name) }}</span>
                                <span v-if="reasonFor(component)" class="block truncate text-[11px] text-text-muted">{{ $t(reasonFor(component)) }}</span>
                                <span v-else-if="component.data?.label && component.data.label !== component.name" class="block truncate text-[11px] text-text-muted">{{ component.data.label }}</span>
                            </span>
                            <span v-if="usedIds.has(component.id)" class="shrink-0 rounded-full border border-border-subtle bg-surface px-1.5 py-0.5 text-[10px] text-text-muted">
                                {{ $t('In layout') }}
                            </span>
                        </button>
                    </div>
                </template>
                <p v-if="groups.length === 0" class="py-8 text-center text-[13px] text-text-muted">{{ $t('No components match your search.') }}</p>
            </div>

            <BaseAlertComponent v-if="errorMessage" type="error" :message="errorMessage" class="!mb-0" />
        </div>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed, nextTick, onMounted, ref, watch} from "vue";
import {router} from "@inertiajs/vue3";
import {useI18n} from "vue-i18n";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BaseAlertComponent from "@/Components/Alerts/BaseAlertComponent.vue";
import ComponentIcons from "@/Components/Globale/ComponentIcons.vue";
import {groupPickerComponents, placementErrorKey} from "@/Helper/printLayoutPlacement.js";

defineOptions({name: 'PrintLayoutComponentPicker'})

const props = defineProps({
    layout: {type: Object, required: true},
    components: {type: Array, required: true},
    section: {type: String, required: true},
    row: {type: Number, default: 1},
    col: {type: Number, default: 1},
    // true: neue Zeile an dieser Stelle einschieben statt eine leere Zelle zu füllen
    insertRow: {type: Boolean, default: false},
})

const emits = defineEmits(['close'])

const {t} = useI18n()

const search = ref('')
const processing = ref(false)
const errorMessage = ref('')
const activeId = ref(null)

const sectionLabels = {header: 'Header', body: 'Body', footer: 'Footer'}

const targetLabel = computed(() => {
    const section = t(sectionLabels[props.section] ?? props.section)
    if (props.insertRow) {
        return t('{0}: new row at position {1}', [section, props.row])
    }
    if (props.section === 'body') {
        return t('{0}: row {1}, column {2}', [section, props.row, props.col])
    }
    return t('{0}: column {1}', [section, props.col])
})

const groups = computed(() => groupPickerComponents(props.components, search.value, t))

const usedIds = computed(() => new Set([
    ...(props.layout.header_components ?? []),
    ...(props.layout.body_components ?? []),
    ...(props.layout.footer_components ?? []),
].map((placed) => placed.component_id ?? placed.component?.id)))

const reasonFor = (component) => placementErrorKey(component, props.section, props.layout)

const selectable = computed(() => groups.value
    .flatMap((group) => group.components)
    .filter((component) => !reasonFor(component)))

// Bei jeder neuen Suche den ersten passenden Treffer markieren, damit Enter sofort einfügt
watch(selectable, (list) => {
    if (!list.some((component) => component.id === activeId.value)) {
        activeId.value = list[0]?.id ?? null
    }
}, {immediate: true})

const moveActive = (step) => {
    const list = selectable.value
    if (list.length === 0) {
        return
    }
    const index = list.findIndex((component) => component.id === activeId.value)
    const next = list[(index + step + list.length) % list.length]
    activeId.value = next.id
    nextTick(() => document.querySelector(`[data-picker-id="${next.id}"]`)?.scrollIntoView({block: 'nearest'}))
}

const pickActive = () => {
    const component = selectable.value.find((candidate) => candidate.id === activeId.value)
    if (component) {
        pick(component)
    }
}

const pick = (component) => {
    if (processing.value || reasonFor(component)) {
        return
    }
    processing.value = true
    errorMessage.value = ''
    router.post(route('project.print.layout.add.component', {projectPrintLayout: props.layout.id}), {
        component_id: component.id,
        type: props.section,
        row: props.row,
        col: props.col,
        insert_row: props.insertRow,
    }, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => emits('close'),
        onError: (errors) => {
            errorMessage.value = errors.placement ?? Object.values(errors)[0] ?? t('The component could not be added.')
        },
        onFinish: () => {
            processing.value = false
        },
    })
}

onMounted(() => {
    // Der Dialog blendet sich ein; erst danach lässt sich das Suchfeld fokussieren
    setTimeout(() => document.getElementById('print-layout-component-search')?.focus(), 80)
})
</script>
