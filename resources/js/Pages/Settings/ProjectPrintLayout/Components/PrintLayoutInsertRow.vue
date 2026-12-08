<template>
    <!-- Einfügestelle zwischen zwei Zeilen des Hauptteils, wie im Tab-Builder -->
    <button
        type="button"
        class="group relative flex w-full items-center justify-center rounded-md transition-all focus-visible:outline-none"
        :class="isDragging
            ? ['h-10 border-2 border-dashed', dropOver ? 'border-accent-600 bg-accent-600/10' : 'border-accent-300 bg-accent-50/40']
            : 'h-6 hover:h-8 focus-visible:h-8 xl:h-5'"
        :aria-label="$t('Insert a new row here')"
        :title="$t('Insert a new row here')"
        @dragover="onDragOver"
        @dragleave="onDragLeave"
        @drop="onDrop"
        @click="showPicker = true"
    >
        <span v-if="!isDragging" class="absolute inset-x-0 top-1/2 h-px -translate-y-1/2 bg-transparent transition group-hover:bg-accent-300 group-focus-visible:bg-accent-300" />
        <!-- Ohne Maus (Touch, kleine Bildschirme) bleibt ein dezentes Plus sichtbar -->
        <span
            class="relative inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold transition"
            :class="isDragging
                ? 'text-accent-600'
                : 'border border-transparent text-text-subtle xl:text-transparent group-hover:border-accent-300 group-hover:bg-surface group-hover:text-accent-600 group-focus-visible:border-accent-300 group-focus-visible:bg-surface group-focus-visible:text-accent-600'"
        >
            <component :is="IconPlus" class="size-3.5" stroke-width="2" />
            <span :class="isDragging ? '' : 'hidden group-hover:inline group-focus-visible:inline'">
                {{ isDragging ? $t('Drop here as a new row') : $t('Insert row') }}
            </span>
        </span>
    </button>

    <PrintLayoutComponentPicker
        v-if="showPicker"
        :layout="layout"
        :components="components"
        section="body"
        :row="row"
        :col="1"
        insert-row
        @close="showPicker = false"
    />

    <SideNotification v-if="errorText" type="error" :text="errorText" @close="errorText = ''" />
</template>

<script setup>
import {onMounted, onUnmounted, ref} from "vue";
import {IconPlus} from "@tabler/icons-vue";
import {EventListenerForDragging} from "@/Composeables/EventListenerForDragging.js";
import {usePrintLayoutDrop} from "@/Composeables/usePrintLayoutDrop.js";
import SideNotification from "@/Layouts/Components/General/SideNotification.vue";
import PrintLayoutComponentPicker from "@/Pages/Settings/ProjectPrintLayout/Components/PrintLayoutComponentPicker.vue";

const props = defineProps({
    layout: {type: Object, required: true},
    components: {type: Array, required: true},
    // Die neue Zeile bekommt diese Nummer, alle folgenden rutschen nach unten
    row: {type: Number, required: true},
})

const {isDragging, addEventListenerForDraggingStart, removeEventListenerForDraggingStart} = EventListenerForDragging();

const showPicker = ref(false);

const {dropOver, errorText, onDragOver, onDragLeave, onDrop} = usePrintLayoutDrop(
    () => props.layout,
    () => ({section: 'body', row: props.row, col: 1, insertRow: true}),
);

let listeners = null;
onMounted(() => {
    listeners = addEventListenerForDraggingStart();
});
onUnmounted(() => {
    removeEventListenerForDraggingStart(listeners);
});
</script>
