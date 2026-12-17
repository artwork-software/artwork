<template>
    <div>
        <!-- Kalender-Raster: Vorschau des gezogenen Termins mit Zielraum und Zieltag -->
        <div
            v-if="gridDragGhost"
            class="pointer-events-none fixed z-50 max-w-xs rounded-lg border-2 border-dashed px-2 py-1 text-xs shadow-lg"
            :class="gridDragGhost.target ? 'border-accent-600 bg-accent-50/95 text-accent-700' : 'border-border bg-surface-sunken/95 text-text-subtle'"
            :style="{ left: gridDragGhost.x + 14 + 'px', top: gridDragGhost.y + 14 + 'px' }"
        >
            <span class="block truncate font-semibold">{{ gridDragGhost.title }}</span>
            <span class="block truncate">{{ gridDragGhost.target ?? $t('Cannot be dropped here') }}</span>
        </div>

        <div
            v-if="eventDragMessage"
            class="fixed bottom-6 left-1/2 z-50 -translate-x-1/2 rounded-lg px-4 py-2 text-sm shadow-lg"
            :class="eventDragMessage.error ? 'bg-danger text-white' : 'bg-text text-white'"
            role="status"
        >
            {{ eventDragMessage.text }}
        </div>
    </div>
</template>

<script setup>
import { eventDragMessage, gridDragGhost } from '@/Composeables/useEventDragMove.js'
</script>

<style>
/* Zielzelle beim Ziehen im Kalender-Raster; die Klasse setzt useEventDragMove direkt am Element */
.event-drop-target {
    outline: 2px dashed var(--color-accent-600, #2563eb);
    outline-offset: -2px;
    background-color: color-mix(in srgb, var(--color-accent-600, #2563eb) 8%, transparent);
}
</style>
