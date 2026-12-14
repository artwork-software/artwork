<template>
    <li
        class="flex items-center gap-x-3 px-2 py-2.5 hover:bg-surface-sunken/40"
        :class="{'opacity-60': muted}"
    >
        <span
            v-if="sortable !== null"
            class="inline-flex shrink-0 rounded p-1 text-text-subtle"
            :class="sortable ? 'drag-handle cursor-grab hover:bg-surface-sunken active:cursor-grabbing' : 'cursor-not-allowed opacity-30'"
            v-tooltip.top="{ value: sortable ? $t('Drag to reorder') : $t('The order can only be changed without search and filter.'), class: 'aw-tooltip' }"
        >
            <PropertyIcon name="IconGripVertical" class="size-4" aria-hidden="true" />
        </span>

        <slot name="leading">
            <span
                v-if="color"
                class="size-4 shrink-0 rounded-full border border-black/10"
                :style="{backgroundColor: color}"
                aria-hidden="true"
            />
            <span
                v-else-if="icon"
                class="flex size-8 shrink-0 items-center justify-center rounded-md bg-surface-sunken text-text-subtle"
            >
                <PropertyIcon :name="icon" class="size-4.5" aria-hidden="true" />
            </span>
        </slot>

        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <button
                    v-if="clickable"
                    type="button"
                    class="max-w-full truncate text-left text-sm font-medium text-text hover:text-accent-700"
                    :title="name"
                    @click="$emit('open')"
                >
                    {{ name }}
                </button>
                <span v-else class="max-w-full truncate text-sm font-medium text-text" :title="name">{{ name }}</span>
                <slot name="chips" />
            </div>
            <div v-if="$slots.meta" class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-text-subtle">
                <slot name="meta" />
            </div>
        </div>

        <div v-if="$slots.actions" class="flex shrink-0 items-center gap-0.5">
            <slot name="actions" />
        </div>
    </li>
</template>

<script setup>
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'

/**
 * Zeile einer Einstellungsliste nach dem Muster der Inventar-Eigenschaften: Griff, Symbol oder
 * Farbe, Name, Kennzeichen, Zusatzzeile und Aktionen. In einer `<ul class="divide-y …">` verwenden.
 */
defineOptions({name: 'SettingsRow'})

defineProps({
    name: {type: String, default: ''},
    /** Farbpunkt vor dem Namen (Hex) */
    color: {type: String, default: ''},
    /** Tabler-Symbol vor dem Namen, wenn keine Farbe gesetzt ist */
    icon: {type: String, default: ''},
    /** null = kein Griff, true = ziehbar, false = Griff gesperrt (Suche aktiv) */
    sortable: {type: Boolean, default: null},
    /** Name öffnet das Bearbeiten */
    clickable: {type: Boolean, default: true},
    /** Inaktive Einträge blasser */
    muted: {type: Boolean, default: false},
})

defineEmits(['open'])
</script>
