<template>
    <button
        type="button"
        class="group flex min-h-[72px] w-full items-center justify-center rounded-lg border-2 border-dashed px-4 py-3 transition duration-200 ease-in-out hover:border-accent-600 hover:bg-accent-50 focus-visible:border-accent-600 focus-visible:outline-none"
        :class="[isDragging ? 'border-accent-600' : 'border-border', dropOver ? 'bg-accent-600/10' : '']"
        @dragover="onDragOver"
        @dragleave="onDragLeave"
        @drop="onDrop"
        @click="showPicker = true"
    >
        <span class="flex items-center gap-2">
            <component :is="IconCircleDashedPlus" class="size-5 transition group-hover:text-accent-600" :class="isDragging ? 'text-accent-600' : 'text-text-subtle'" stroke-width="1.5" />
            <span class="text-[12px] font-semibold" :class="isDragging ? 'text-accent-600' : 'text-text-muted group-hover:text-accent-600'">
                {{ isDragging ? $t('Drop here') : $t('Add component') }}
            </span>
        </span>
    </button>

    <PrintLayoutComponentPicker
        v-if="showPicker"
        :layout="projectPrintLayout"
        :components="components"
        :section="type"
        :row="row"
        :col="col"
        @close="showPicker = false"
    />

    <SideNotification v-if="errorText" type="error" :text="errorText" @close="errorText = ''" />
</template>

<script setup>
import {onMounted, onUnmounted, ref} from "vue";
import {IconCircleDashedPlus} from "@tabler/icons-vue";
import {EventListenerForDragging} from "@/Composeables/EventListenerForDragging.js";
import {usePrintLayoutDrop} from "@/Composeables/usePrintLayoutDrop.js";
import SideNotification from "@/Layouts/Components/General/SideNotification.vue";
import PrintLayoutComponentPicker from "@/Pages/Settings/ProjectPrintLayout/Components/PrintLayoutComponentPicker.vue";

const props = defineProps({
    row: {type: Number, default: 1},
    col: {type: Number, default: 1},
    type: {type: String, required: true},
    columnSize: {type: Number, default: 1},
    projectPrintLayout: {type: Object, required: true},
    components: {type: Array, required: true},
    hasNoOffset: {type: Boolean, default: false},
})

const {isDragging, addEventListenerForDraggingStart, removeEventListenerForDraggingStart} = EventListenerForDragging();

const showPicker = ref(false);

const {dropOver, errorText, onDragOver, onDragLeave, onDrop} = usePrintLayoutDrop(
    () => props.projectPrintLayout,
    () => ({section: props.type, row: props.row, col: props.col}),
);

let listeners = null;
onMounted(() => {
    listeners = addEventListenerForDraggingStart();
});
onUnmounted(() => {
    removeEventListenerForDraggingStart(listeners);
});
</script>
