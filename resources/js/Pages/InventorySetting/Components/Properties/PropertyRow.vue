<template>
    <li
        class="grid grid-cols-[auto_auto_minmax(0,1fr)_auto] items-center gap-x-3 px-2 py-3 hover:bg-surface-sunken/40"
        :data-property-row="property.id"
    >
        <span
            class="inline-flex rounded p-1 text-text-subtle"
            :class="sortable ? 'drag-handle cursor-grab hover:bg-surface-sunken active:cursor-grabbing' : 'cursor-not-allowed opacity-30'"
            v-tooltip.top="{
                value: sortable ? $t('Drag to reorder') : $t('The order can only be changed without search and filter.'),
                class: 'aw-tooltip',
            }"
        >
            <PropertyIcon name="IconGripVertical" class="size-4" aria-hidden="true" />
        </span>

        <span
            class="flex size-9 shrink-0 items-center justify-center rounded-md bg-surface-sunken text-text-subtle"
            v-tooltip.top="{ value: typeLabel, class: 'aw-tooltip' }"
        >
            <PropertyIcon :name="propertyTypeIcon(property.type)" class="size-5" aria-hidden="true" />
        </span>

        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <button
                    type="button"
                    class="max-w-full truncate text-left text-sm font-medium text-text hover:text-accent-700"
                    :title="property.name"
                    @click="$emit('edit')"
                >
                    {{ property.name }}
                </button>
                <span
                    v-if="row.system"
                    class="inline-flex items-center gap-1 rounded-full bg-surface-sunken px-2 py-0.5 text-xs font-medium text-text-subtle"
                    v-tooltip.top="{ value: $t('Supplied with the system. It can be renamed but not deleted.'), class: 'aw-tooltip' }"
                >
                    <PropertyIcon name="IconLock" class="size-3" aria-hidden="true" />
                    {{ $t('System') }}
                </span>
                <span
                    v-for="flag in row.flags"
                    :key="flag.field"
                    class="inline-flex items-center rounded-full bg-accent-50 px-2 py-0.5 text-xs font-medium text-accent-700"
                    :data-flag="flag.field"
                    v-tooltip.top="{ value: $t(flag.hint), class: 'aw-tooltip' }"
                >
                    {{ $t(flag.label) }}
                </span>
            </div>

            <div class="mt-1 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-text-subtle">
                <span>{{ typeLabel }}</span>
                <template v-if="property.type === 'selection'">
                    <span aria-hidden="true">·</span>
                    <span>{{ $t('{count} values', {count: selectValueCount}, selectValueCount) }}</span>
                </template>
                <span aria-hidden="true">·</span>
                <button
                    type="button"
                    class="max-w-full truncate text-left hover:text-accent-700 hover:underline"
                    :class="row.places.length === 0 ? 'text-warning' : ''"
                    :data-usage="property.id"
                    v-tooltip.top="{ value: usageTooltip, class: 'aw-tooltip' }"
                    @click="$emit('assign')"
                >
                    <template v-if="row.places.length === 0">
                        {{ $t('Not used yet') }}
                        <span class="text-accent-700 underline">{{ $t('Assign') }}</span>
                    </template>
                    <template v-else>
                        {{ row.places.slice(0, 2).join(', ') }}
                        <span v-if="row.places.length > 2">+{{ row.places.length - 2 }}</span>
                    </template>
                </button>
                <template v-if="row.articles > 0">
                    <span aria-hidden="true">·</span>
                    <span>{{ $t('{count} articles with a value', {count: row.articles}, row.articles) }}</span>
                </template>
                <template v-if="property.tooltip_text">
                    <span aria-hidden="true">·</span>
                    <span class="min-w-0 truncate italic" :title="property.tooltip_text">{{ property.tooltip_text }}</span>
                </template>
            </div>
        </div>

        <div class="flex items-center gap-0.5">
            <button
                type="button"
                class="rounded p-1.5 text-text-subtle hover:bg-surface-sunken hover:text-text"
                :aria-label="$t('Edit') + ': ' + property.name"
                data-action="edit"
                v-tooltip.top="{ value: $t('Edit'), class: 'aw-tooltip' }"
                @click="$emit('edit')"
            >
                <PropertyIcon name="IconEdit" class="size-5" aria-hidden="true" />
            </button>
            <button
                type="button"
                class="rounded p-1.5 text-text-subtle hover:bg-surface-sunken hover:text-text"
                :aria-label="$t('Use property in categories') + ': ' + property.name"
                data-action="assign"
                v-tooltip.top="{ value: $t('Use property in categories'), class: 'aw-tooltip' }"
                @click="$emit('assign')"
            >
                <PropertyIcon name="IconSitemap" class="size-5" aria-hidden="true" />
            </button>
            <button
                v-if="!row.system"
                type="button"
                class="rounded p-1.5 text-text-subtle hover:bg-danger-surface hover:text-danger"
                :aria-label="$t('Delete property') + ': ' + property.name"
                data-action="delete"
                v-tooltip.top="{ value: $t('Delete property'), class: 'aw-tooltip' }"
                @click="$emit('delete')"
            >
                <PropertyIcon name="IconTrash" class="size-5" aria-hidden="true" />
            </button>
            <span
                v-else
                class="inline-flex p-1.5 text-text-subtle opacity-40"
                v-tooltip.top="{ value: $t('System properties cannot be deleted.'), class: 'aw-tooltip' }"
            >
                <PropertyIcon name="IconTrashOff" class="size-5" aria-hidden="true" />
            </span>
        </div>
    </li>
</template>

<script setup>
import {computed} from 'vue'
import {useI18n} from 'vue-i18n'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import {propertyTypeIcon, propertyTypeLabel} from '@/Pages/InventorySetting/Components/Categories/propertyTypes.js'

defineOptions({name: 'PropertyRow'})

const props = defineProps({
    /** {property, places, articles, flags, system} aus propertyList.js */
    row: {type: Object, required: true},
    /** Die Reihenfolge lässt sich nur an der ungefilterten Liste ändern */
    sortable: {type: Boolean, default: true},
})

defineEmits(['edit', 'assign', 'delete'])

const {t} = useI18n()

const property = computed(() => props.row.property)

const typeLabel = computed(() => t(propertyTypeLabel(property.value.type)))

const selectValueCount = computed(() => (Array.isArray(property.value.select_values)
    ? property.value.select_values.filter((value) => value !== null && String(value).trim() !== '').length
    : 0))

const usageTooltip = computed(() => (props.row.places.length > 0
    ? props.row.places.join(', ')
    : t('Without a category the property has no effect yet. Click to assign it.')))
</script>
