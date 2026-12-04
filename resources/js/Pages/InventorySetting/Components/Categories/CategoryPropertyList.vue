<template>
    <div ref="root">
        <div
            v-if="rows.length > 0"
            class="hidden md:grid items-center gap-x-3 border-b border-border px-2 pb-2 text-xs font-medium text-text-subtle"
            :class="gridClass"
        >
            <span></span>
            <span>{{ $t('Property') }}</span>
            <span>{{ $t('Default Value') }}</span>
            <span class="flex items-center gap-1">
                {{ $t('Required field') }}
                <ToolTipComponent
                    icon="IconInfoCircle"
                    icon-size="size-3.5"
                    :tooltip-text="$t('Required only in this category. Properties that are required everywhere are set on the Properties tab.')"
                    direction="top"
                />
            </span>
            <span></span>
        </div>

        <draggable
            v-model="model"
            item-key="id"
            handle=".drag-handle"
            ghost-class="opacity-50"
            tag="ul"
            class="divide-y divide-border-subtle"
        >
            <template #item="{ element: assignment, index }">
                <li
                    class="grid grid-cols-[3rem_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 px-2 py-2.5 md:py-2"
                    :class="gridClass"
                >
                    <span class="flex items-center gap-0.5 text-text-subtle">
                        <span
                            class="drag-handle inline-flex cursor-grab rounded p-1 hover:bg-surface-sunken active:cursor-grabbing"
                            :title="$t('Drag to reorder')"
                        >
                            <PropertyIcon name="IconGripVertical" class="size-4" aria-hidden="true" />
                        </span>
                        <span class="flex flex-col">
                            <button
                                type="button"
                                class="rounded hover:bg-surface-sunken hover:text-text disabled:opacity-30 disabled:hover:bg-transparent"
                                :disabled="index === 0"
                                :aria-label="$t('Move “{name}” up', {name: nameOf(assignment)})"
                                :data-move="assignment.id + ':-1'"
                                @click="move(index, -1)"
                            >
                                <PropertyIcon name="IconChevronUp" class="size-3.5" aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                class="rounded hover:bg-surface-sunken hover:text-text disabled:opacity-30 disabled:hover:bg-transparent"
                                :disabled="index === model.length - 1"
                                :aria-label="$t('Move “{name}” down', {name: nameOf(assignment)})"
                                :data-move="assignment.id + ':1'"
                                @click="move(index, 1)"
                            >
                                <PropertyIcon name="IconChevronDown" class="size-3.5" aria-hidden="true" />
                            </button>
                        </span>
                    </span>

                    <span class="flex min-w-0 items-center gap-2">
                        <PropertyIcon
                            :name="propertyTypeIcon(typeOf(assignment))"
                            class="size-4 shrink-0 text-text-subtle"
                            aria-hidden="true"
                        />
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-medium text-text" :title="nameOf(assignment)">
                                {{ nameOf(assignment) }}
                            </span>
                            <span class="block text-xs text-text-subtle">{{ $t(propertyTypeLabel(typeOf(assignment))) }}</span>
                        </span>
                    </span>

                    <span class="col-span-2 col-start-2 min-w-0 md:col-span-1 md:col-start-auto">
                        <PropertyDefaultInput
                            v-if="catalog.get(assignment.id)"
                            v-model="assignment.defaultValue"
                            :property="catalog.get(assignment.id)"
                            :input-id="idPrefix + '-default-' + assignment.id"
                            :rooms="rooms"
                            :manufacturers="manufacturers"
                        />
                    </span>

                    <span class="col-span-2 col-start-2 flex items-center md:col-span-1 md:col-start-auto">
                        <span
                            v-if="catalog.get(assignment.id)?.is_required"
                            class="inline-flex items-center gap-1 text-xs text-text-subtle"
                            :title="$t('This property is required everywhere. Change it on the Properties tab.')"
                        >
                            <PropertyIcon name="IconLock" class="size-3.5" aria-hidden="true" />
                            {{ $t('Everywhere') }}
                        </span>
                        <BaseCheckbox
                            v-else
                            :id="idPrefix + '-required-' + assignment.id"
                            v-model="assignment.isRequired"
                        >
                            <template #label>
                                <span class="md:sr-only">{{ $t('Required field') }}</span>
                            </template>
                        </BaseCheckbox>
                    </span>

                    <span class="col-start-3 row-start-1 flex items-center justify-end gap-1 md:col-start-auto md:row-start-auto">
                        <button
                            v-if="promoteLabel"
                            type="button"
                            class="rounded p-1 text-text-subtle hover:bg-surface-sunken hover:text-text"
                            :title="promoteLabel"
                            :aria-label="promoteLabel + ': ' + nameOf(assignment)"
                            @click="$emit('promote', assignment.id)"
                        >
                            <PropertyIcon name="IconArrowBarToUp" class="size-4" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            class="rounded p-1 text-text-subtle hover:bg-danger-surface hover:text-danger"
                            :title="$t('Remove')"
                            :aria-label="$t('Remove “{name}”', {name: nameOf(assignment)})"
                            :data-remove="assignment.id"
                            @click="remove(assignment.id)"
                        >
                            <PropertyIcon name="IconTrash" class="size-4" aria-hidden="true" />
                        </button>
                    </span>
                </li>
            </template>
        </draggable>

        <p v-if="rows.length === 0" class="rounded-md border border-dashed border-border px-3 py-4 text-sm text-text-subtle">
            {{ emptyText }}
        </p>
    </div>
</template>

<script setup>
import {computed, nextTick, ref} from 'vue'
import draggable from 'vuedraggable'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import ToolTipComponent from '@/Components/ToolTips/ToolTipComponent.vue'
import PropertyDefaultInput from './PropertyDefaultInput.vue'
import {propertyTypeIcon, propertyTypeLabel} from './propertyTypes.js'

defineOptions({name: 'CategoryPropertyList'})

/** Zuordnungen des Entwurfs: [{ id, defaultValue, isRequired }] in Formular-Reihenfolge */
const model = defineModel({type: Array, required: true})

const props = defineProps({
    /** Map: Eigenschafts-ID → Eigenschaft aus dem Katalog */
    catalog: {type: Map, required: true},
    rooms: {type: Array, default: () => []},
    manufacturers: {type: Array, default: () => []},
    idPrefix: {type: String, required: true},
    emptyText: {type: String, default: ''},
    /** Beschriftung der Aktion „in die Kategorie verschieben“ (nur in Unterkategorien gesetzt) */
    promoteLabel: {type: String, default: ''},
})

const emit = defineEmits(['promote', 'emptied'])

const gridClass = 'md:grid-cols-[3rem_minmax(0,1.1fr)_minmax(0,1fr)_7rem_4rem]'

const root = ref(null)

const rows = computed(() => model.value ?? [])

const nameOf = (assignment) => props.catalog.get(assignment.id)?.name ?? `#${assignment.id}`
const typeOf = (assignment) => props.catalog.get(assignment.id)?.type

const move = (index, direction) => {
    const target = index + direction
    if (target < 0 || target >= model.value.length) {
        return
    }
    const next = [...model.value]
    const [moved] = next.splice(index, 1)
    next.splice(target, 0, moved)
    model.value = next

    // Beim Umsortieren per Tastatur wandert die Zeile im DOM: den Fokus auf ihrem Pfeil halten.
    // Am Rand ist der Pfeil gesperrt, dann übernimmt der Pfeil in die Gegenrichtung.
    nextTick(() => {
        const button = (dir) => root.value?.querySelector(`[data-move="${moved.id}:${dir}"]:not(:disabled)`)
        ;(button(direction) ?? button(-direction))?.focus()
    })
}

const remove = (id) => {
    const index = model.value.findIndex((assignment) => assignment.id === id)
    const remaining = model.value.filter((assignment) => assignment.id !== id)
    model.value = remaining
    // Die Zeile mit dem Fokus verschwindet: weiter in der nächsten (sonst der vorherigen) Zeile
    const neighbour = remaining[index] ?? remaining[index - 1]
    nextTick(() => {
        if (neighbour) {
            root.value?.querySelector(`[data-remove="${neighbour.id}"]`)?.focus()
        } else {
            emit('emptied')
        }
    })
}
</script>
