<template>
    <SettingsCard :title="$t(config.title)" :description="$t(config.description)" :count="rows.length">
        <template #actions>
            <Link :href="route(config.trashRoute)" class="text-xs font-medium text-accent-700 hover:underline">
                {{ $t('Recycle bin') }}
            </Link>
            <BaseUIButton variant="primary" size="sm" icon="IconCirclePlus" :label="config.createLabel" @click="$emit('create')" />
        </template>

        <div v-if="rows.length > 0" class="flex flex-wrap items-center gap-3">
            <div class="min-w-0 flex-1 basis-56">
                <BaseInput
                    :id="kind + '-search'"
                    v-model="query"
                    :label="config.searchLabel"
                    :show-label="false"
                    :placeholder="$t(config.searchLabel)"
                    is-small
                />
            </div>
            <SettingsFilterChips
                v-if="config.hasType"
                v-model="type"
                :label="$t('Filter by type')"
                :options="typeOptions"
            />
        </div>

        <ul v-if="visibleRows.length > 0" class="mt-4 divide-y divide-border-subtle border-y border-border-subtle">
            <SettingsRow
                v-for="row in visibleRows"
                :key="row.id"
                :name="row.title"
                :data-entry-row="row.id"
                @open="$emit('edit', row.entry)"
            >
                <template #leading>
                    <span class="w-24 shrink-0 truncate rounded bg-surface-sunken px-2 py-1 text-center font-mono text-xs tabular-nums text-text" :title="row.number">
                        {{ row.number }}
                    </span>
                </template>
                <template v-if="config.hasType" #chips>
                    <BaseChip :variant="row.isRevenue ? 'success' : 'neutral'">
                        {{ $t(row.isRevenue ? 'Revenue account' : 'Expense account') }}
                    </BaseChip>
                </template>
                <template #meta>
                    <span v-if="row.rows > 0">{{ $t('Used in {count} budget rows', {count: row.rows}, row.rows) }}</span>
                    <span v-else>{{ $t('Not used in any budget yet') }}</span>
                </template>
                <template #actions>
                    <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="row.number" @click="$emit('edit', row.entry)" />
                    <SettingsRowAction icon="IconTrash" :label="$t('Delete')" :subject="row.number" danger @click="$emit('delete', row)" />
                </template>
            </SettingsRow>
        </ul>

        <SettingsListEmpty
            v-else
            :class="rows.length > 0 ? 'mt-4' : ''"
            :text="$t(config.emptyText)"
            :filtered-text="$t(config.noMatchText)"
            :filtered="filtered"
            :action-label="config.createLabel"
            @reset="reset"
            @action="$emit('create')"
        />

        <p v-if="filtered && visibleRows.length > 0" class="mt-3 text-xs text-text-subtle">
            {{ $t(config.shownText, {shown: visibleRows.length, total: rows.length}) }}
        </p>
    </SettingsCard>
</template>

<script setup>
import {computed, ref} from 'vue'
import {Link} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import SettingsFilterChips from '@/Artwork/Settings/SettingsFilterChips.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import {ENTRY_KINDS, filterEntryRows} from './entryKinds.js'

const props = defineProps({
    /** 'account' oder 'cost_unit' */
    kind: {type: String, required: true},
    /** Zeilen aus toEntryRows() */
    rows: {type: Array, required: true},
})

defineEmits(['create', 'edit', 'delete'])

const {t} = useI18n()
const config = computed(() => ENTRY_KINDS[props.kind])
const query = ref('')
const type = ref('all')

const visibleRows = computed(() => filterEntryRows(props.rows, query.value, type.value))
const filtered = computed(() => query.value.trim() !== '' || type.value !== 'all')
const typeOptions = computed(() => [
    {value: 'all', label: t('All'), count: props.rows.length},
    {value: 'expense', label: t('Expenses'), count: props.rows.filter((row) => !row.isRevenue).length},
    {value: 'revenue', label: t('Revenue'), count: props.rows.filter((row) => row.isRevenue).length},
])

function reset() {
    query.value = ''
    type.value = 'all'
}
</script>
