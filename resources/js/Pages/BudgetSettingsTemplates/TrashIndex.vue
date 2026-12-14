<template>
    <div>
        <SettingsCard :title="$t('Deleted budget templates')" :count="budget.table.length">
            <div v-if="budget.table.length > 0" class="max-w-md">
                <BaseInput
                    id="budget-template-search"
                    v-model="template_search"
                    label="Search for templates"
                    :show-label="false"
                    :placeholder="$t('Search for templates')"
                    is-small
                />
            </div>

            <ul v-if="filteredTemplates.length > 0" class="mt-4 divide-y divide-border-subtle border-y border-border-subtle">
                <li v-for="table in filteredTemplates" :key="table.id">
                    <button
                        type="button"
                        class="flex w-full items-center gap-3 px-2 py-3 text-left hover:bg-surface-sunken/40"
                        :aria-expanded="isOpen(table.id)"
                        @click="toggle(table.id)"
                    >
                        <PropertyIcon
                            :name="isOpen(table.id) ? 'IconChevronDown' : 'IconChevronRight'"
                            class="size-4 shrink-0 text-text-subtle"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-text">{{ table.name }}</span>
                            <span class="mt-0.5 block text-xs text-text-subtle">
                                {{ $t('{count} columns', {count: table.columns?.length ?? 0}, table.columns?.length ?? 0) }}
                                · {{ $t('{count} main positions', {count: table.main_positions?.length ?? 0}, table.main_positions?.length ?? 0) }}
                            </span>
                        </span>
                    </button>
                    <div v-if="isOpen(table.id)" class="overflow-x-auto border-t border-border-subtle px-2 py-4">
                        <BudgetComponent
                            :table="table"
                            :selectedCell="budget.selectedCell"
                            :selectedRow="budget.selectedRow"
                            :templates="budget.templates"
                            :is-budget-template-management="true"
                            :isInTrash="true"
                            @budget-updated="reloadBudget"
                        />
                    </div>
                </li>
            </ul>

            <SettingsListEmpty
                v-else
                :class="budget.table.length > 0 ? 'mt-4' : ''"
                :text="$t('The recycle bin contains no budget templates.')"
                :filtered-text="$t('No template matches your search.')"
                :filtered="template_search.trim() !== ''"
                @reset="template_search = ''"
            />
        </SettingsCard>
    </div>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router} from '@inertiajs/vue3'
import BudgetComponent from '@/Layouts/Components/BudgetComponent.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import TrashLayout from '@/Layouts/TrashLayout.vue'

defineOptions({layout: [AppLayout, TrashLayout]})

const props = defineProps({
    budget: {type: Object, required: true},
})

const template_search = ref('')
// Vorlagen sind eingeklappt, bis man sie öffnet: die Liste bleibt auch bei vielen Vorlagen überschaubar
const openIds = ref(new Set())

const filteredTemplates = computed(() => {
    const needle = template_search.value.trim().toLowerCase()
    return props.budget.table.filter((table) => (table.name ?? '').toLowerCase().includes(needle))
})

function isOpen(id) {
    return openIds.value.has(id)
}

function toggle(id) {
    const next = new Set(openIds.value)
    next.has(id) ? next.delete(id) : next.add(id)
    openIds.value = next
}

// Löschen und Wiederherstellen ändern die Liste: frisch vom Server holen
function reloadBudget() {
    router.reload({only: ['budget'], preserveScroll: true})
}
</script>
