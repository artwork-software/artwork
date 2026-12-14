<template>
    <div class="relative min-h-[64px] sm:min-h-[72px] px-2.5 sm:px-3 py-3 rounded-lg border bg-surface h-full cursor-grab active:cursor-grabbing flex items-center gap-2 sm:gap-3 duration-200 ease-in-out group shadow-sm"
         :class="[dropOver ? 'border-accent-600 bg-accent-600/10' : 'border-border hover:border-accent-600']"
         draggable="true"
         @dragstart="onDragStart"
         @dragend="onDragEnd"
         @dragover="onDragOver"
         @dragleave="onDragLeave"
         @drop="onDrop">
        <component :is="IconGripVertical" class="hidden size-4 shrink-0 text-text-subtle pointer-events-none sm:block" stroke-width="1.5" />
        <div class="flex min-w-0 flex-1 items-center gap-2 pointer-events-none">
            <ComponentIcons :type="component.component.type" />
            <div class="min-w-0">
                <div class="truncate text-[13px] font-semibold text-text">{{ $t(component.component.name) }}</div>
                <div v-if="component.component.special" class="truncate text-[11px] text-text-muted">{{ $t('Special component') }}</div>
            </div>
        </div>
        <!-- Reihenfolge ohne Drag & Drop; auf kleinen Bildschirmen immer sichtbar -->
        <div class="flex shrink-0 items-center gap-0.5 transition xl:opacity-0 xl:focus-within:opacity-100 xl:group-hover:opacity-100" @mousedown.stop>
            <template v-for="action in moveActions" :key="action.direction">
                <button
                    v-if="action.visible"
                    type="button"
                    class="rounded-full p-1 text-text-subtle transition hover:bg-accent-50 hover:text-accent-600 disabled:cursor-not-allowed disabled:opacity-30 disabled:hover:bg-transparent disabled:hover:text-text-subtle"
                    :aria-label="$t(action.label)"
                    :title="$t(action.label)"
                    :disabled="!action.enabled || moving"
                    draggable="false"
                    @click.stop="action.run"
                >
                    <component :is="action.icon" class="size-4" stroke-width="1.5" />
                </button>
            </template>
            <button
                type="button"
                class="rounded-full p-1 text-text-subtle transition hover:bg-danger-surface hover:text-danger"
                :aria-label="$t('Remove component')"
                :title="$t('Remove component')"
                draggable="false"
                @click.stop="showDeleteModal = true"
            >
                <component :is="IconTrash" class="size-4" stroke-width="1.5" />
            </button>
        </div>
    </div>

    <ConfirmDeleteModal
        v-if="showDeleteModal"
        @closed="showDeleteModal = false"
        @delete="deleteComponent"
        :title="$t('Delete component')"
        :description="$t('Are you sure you want to delete this component?')"
    />

    <SideNotification v-if="showError" type="error" :text="dropFeedback" @close="showError = false" />
</template>

<script setup>

import ConfirmDeleteModal from "@/Layouts/Components/ConfirmDeleteModal.vue";
import {computed, ref, watch} from "vue";
import {router} from "@inertiajs/vue3";
import ComponentIcons from "@/Components/Globale/ComponentIcons.vue";
import SideNotification from "@/Layouts/Components/General/SideNotification.vue";
import {EventListenerForDragging} from "@/Composeables/EventListenerForDragging.js";
import {IconArrowDown, IconArrowLeft, IconArrowRight, IconArrowUp, IconGripVertical, IconTrash} from "@tabler/icons-vue";
import {useI18n} from "vue-i18n";
import {columnCount, placementErrorKey} from "@/Helper/printLayoutPlacement.js";

const props = defineProps({
    component: {
        type: Object,
        required: true,
    },
    layout: {
        type: Object,
        required: true,
    },
    // Belegte Zeilen im Hauptteil, für "nach unten" an der letzten Zeile
    rowCount: {
        type: Number,
        default: 1,
    },
})

const {t} = useI18n();

const { dispatchEventStart, dispatchEventEnd } = EventListenerForDragging();

const showDeleteModal = ref(false);
const showError = ref(false);
const dropFeedback = ref('');
const dropOver = ref(false);

const deleteComponent = () => {
    showDeleteModal.value = false;
    router.delete(route('project-print-layout.components.destroy', {printLayoutComponent: props.component.id}), {preserveScroll: true});
}

const onDragStart = (event) => {
    const payload = {
        drop_type: 'placed_component',
        id: props.component.id,
        sidebar_enabled: props.component.component.sidebar_enabled,
        origin_type: props.component.type,
    };
    try {
        const json = JSON.stringify(payload);
        event.dataTransfer?.setData('application/json', json);
        event.dataTransfer?.setData('text/plain', json);
        event.dataTransfer.effectAllowed = 'move';
    } catch (e) {
        // no-op
    }
    dispatchEventStart(payload);
}

const onDragEnd = () => {
    dispatchEventEnd();
}

const onDragOver = (event) => {
    event.preventDefault();
    dropOver.value = true;
}

const onDragLeave = () => {
    dropOver.value = false;
}

const moving = ref(false);
const requestOptions = {
    preserveState: true,
    preserveScroll: true,
    onStart: () => { moving.value = true; },
    onFinish: () => { moving.value = false; },
    onError: (errors) => {
        dropFeedback.value = errors.placement ?? Object.values(errors)[0] ?? '';
        showError.value = Boolean(dropFeedback.value);
    },
};

const isBody = computed(() => props.component.type === 'body');
const columns = computed(() => columnCount(props.layout, props.component.type));
const rowLabel = computed(() => columns.value > 1 ? 'row' : 'component');

const moveRow = (direction) => {
    router.patch(route('project-print-layout.rows.move', {projectPrintLayout: props.layout.id}), {
        row: props.component.row,
        direction,
    }, requestOptions);
};

// Seitlich: mit der Nachbarzelle tauschen (leer oder belegt)
const moveSideways = (step) => {
    router.patch(route('project-print-layout.components.move', {printLayoutComponent: props.component.id}), {
        type: props.component.type,
        row: props.component.row,
        col: props.component.position + step,
    }, requestOptions);
};

const moveActions = computed(() => [
    {
        direction: 'up', icon: IconArrowUp, visible: isBody.value,
        label: rowLabel.value === 'row' ? 'Move row up' : 'Move up',
        enabled: props.component.row > 1, run: () => moveRow('up'),
    },
    {
        direction: 'down', icon: IconArrowDown, visible: isBody.value,
        label: rowLabel.value === 'row' ? 'Move row down' : 'Move down',
        enabled: props.component.row < props.rowCount, run: () => moveRow('down'),
    },
    {
        direction: 'left', icon: IconArrowLeft, visible: columns.value > 1,
        label: 'Move left', enabled: props.component.position > 1, run: () => moveSideways(-1),
    },
    {
        direction: 'right', icon: IconArrowRight, visible: columns.value > 1,
        label: 'Move right', enabled: props.component.position < columns.value, run: () => moveSideways(1),
    },
]);

const onDrop = (event) => {
    event.preventDefault();
    dropOver.value = false;

    if (!event.dataTransfer?.getData('application/json')) {
        return;
    }

    const data = JSON.parse(event.dataTransfer.getData('application/json'));

    // Nur bereits platzierte Komponenten tauschen; Palette-Komponenten gehören in leere Zellen
    if (data.drop_type !== 'placed_component' || data.id === props.component.id) {
        return;
    }

    const targetReason = placementErrorKey(data, props.component.type, props.layout);
    // Beim Tausch muss auch die hiesige Komponente an der Ursprungszelle erlaubt sein
    const originReason = data.origin_type
        ? placementErrorKey(props.component.component, data.origin_type, props.layout)
        : null;
    if (targetReason || originReason) {
        dropFeedback.value = t(targetReason || originReason);
        showError.value = true;
        return;
    }

    router.patch(route('project-print-layout.components.move', {printLayoutComponent: data.id}), {
        type: props.component.type,
        row: props.component.row,
        col: props.component.position,
    }, requestOptions);
}

watch(showError, (value) => {
    if (value) {
        setTimeout(() => {
            showError.value = false;
        }, 2000);
    }
});
</script>

<style scoped>

</style>
