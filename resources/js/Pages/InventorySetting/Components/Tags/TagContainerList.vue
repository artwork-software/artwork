<template>
    <div class="relative">
        <draggable
            :model-value="tags"
            item-key="id"
            handle=".drag-handle"
            ghost-class="opacity-50"
            tag="ul"
            :group="{name: 'inventory-tags'}"
            :animation="150"
            :disabled="!sortable || disabled"
            class="min-h-12"
            :class="tags.length > 0
                ? 'divide-y divide-border-subtle border-y border-border-subtle'
                : 'rounded-md border border-dashed border-border'"
            :data-tag-container="containerId ?? 'ungrouped'"
            @update:model-value="$emit('update:tags', $event)"
            @change="$emit('change', $event)"
        >
            <template #item="{ element: tag }">
                <SettingsRow
                    :name="tag.name"
                    :color="tag.color || '#000000'"
                    :sortable="sortable"
                    :data-tag-row="tag.id"
                    @open="$emit('edit', tag)"
                >
                    <template #chips>
                        <BaseChip
                            v-if="isRestrictedWithoutPermitted(tag)"
                            v-tooltip.top="{ value: $t('This tag is restricted, but nobody is permitted to use it. Add users or departments, or remove the restriction.'), class: 'aw-tooltip' }"
                            variant="warning"
                        >
                            {{ $t('Nobody permitted') }}
                        </BaseChip>
                        <BaseChip v-else-if="tag.has_restricted_permissions" variant="neutral">
                            {{ $t('Restricted') }}
                        </BaseChip>
                    </template>
                    <template #meta>
                        <span v-if="(tag.articles_count ?? 0) > 0">
                            {{ $t('Used by {count} articles', {count: tag.articles_count}, tag.articles_count) }}
                        </span>
                        <span v-else>{{ $t('Not used by any article yet') }}</span>
                        <template v-if="tag.has_restricted_permissions && !isRestrictedWithoutPermitted(tag)">
                            <span aria-hidden="true">·</span>
                            <span>{{ permittedText(tag) }}</span>
                        </template>
                    </template>
                    <template #actions>
                        <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="tag.name" @click="$emit('edit', tag)" />
                        <SettingsRowAction icon="IconTrash" :label="$t('Delete')" :subject="tag.name" danger @click="$emit('delete', tag)" />
                    </template>
                </SettingsRow>
            </template>
        </draggable>
        <p
            v-if="tags.length === 0"
            class="pointer-events-none absolute inset-0 flex items-center px-3 text-sm text-text-subtle"
        >
            {{ emptyText }}
        </p>
    </div>
</template>

<script setup>
import {useI18n} from 'vue-i18n'
import draggable from 'vuedraggable'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import {isRestrictedWithoutPermitted} from '@/Pages/InventorySetting/Components/Tags/tagList.js'

/**
 * Tags einer Gruppe (oder ohne Gruppe) als Zeilenliste. Alle Listen teilen sich eine Zieh-Gruppe:
 * Tags lassen sich innerhalb der Liste sortieren und in eine andere Liste ziehen.
 */
defineOptions({name: 'TagContainerList'})

defineProps({
    /** Sichtbare Tags des Behälters */
    tags: {type: Array, default: () => []},
    /** ID der Gruppe, null für Tags ohne Gruppe */
    containerId: {type: Number, default: null},
    /** false sperrt den Griff, solange gesucht oder gefiltert wird */
    sortable: {type: Boolean, default: true},
    /** Sperrt das Ziehen, solange gespeichert wird */
    disabled: {type: Boolean, default: false},
    /** Hinweis in der leeren Liste (bereits übersetzt) */
    emptyText: {type: String, default: ''},
})

defineEmits(['update:tags', 'change', 'edit', 'delete'])

const {t} = useI18n()

function permittedText(tag) {
    const users = tag.allowed_users?.length ?? 0
    const departments = tag.allowed_departments?.length ?? 0
    return [
        users > 0 ? t('{count} users', {count: users}, users) : null,
        departments > 0 ? t('{count} departments', {count: departments}, departments) : null,
    ].filter(Boolean).join(', ')
}
</script>
