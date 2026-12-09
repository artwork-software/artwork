<template>
    <!-- Kopf- oder Fußbereich eines Drucklayouts: Notizen und Komponenten in Spalten -->
    <div :class="section === 'header' ? 'pl-header' : 'pl-footer'">
        <div class="pl-section-grid" :style="gridStyle">
            <template v-if="hasNotes">
                <div v-for="index in columns" :key="'note-' + index">
                    <p v-if="notes[index - 1]" class="pl-note">{{ notes[index - 1] }}</p>
                </div>
            </template>
            <div v-for="col in columns" :key="'col-' + col">
                <component
                    :is="rendererFor(visibleComponent(col).component.type)"
                    v-if="visibleComponent(col)"
                    :project="project"
                    :component="visibleComponent(col).component"
                />
            </div>
        </div>
    </div>
</template>

<script setup>
import {computed} from "vue";
import {isPlacedComponentVisible} from "@/Helper/printLayoutEmptiness.js";
import {rendererFor} from "@/Pages/Projects/PrintComponents/printLayoutComponentMapping.js";

const props = defineProps({
    layout: {type: Object, required: true},
    project: {type: Object, required: true},
    section: {type: String, required: true},
})

const columns = computed(() => Math.max(1, Number(props.layout['columns_' + props.section]) || 1));
const gridStyle = computed(() => ({gridTemplateColumns: `repeat(${columns.value}, minmax(0, 1fr))`}));
const notes = computed(() => props.layout?.notes?.[props.section] ?? []);
const hasNotes = computed(() => notes.value.some((note) => note && String(note).trim() !== ''));

const visibleComponent = (col) => {
    const placed = (props.layout[props.section + '_components'] ?? [])
        .find((candidate) => candidate.row === 1 && candidate.position === col) ?? null;
    return placed && rendererFor(placed.component?.type) && isPlacedComponentVisible(placed, props.project) ? placed : null;
};
</script>
