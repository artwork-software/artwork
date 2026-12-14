<template>
    <BudgetSettingsHeader
        :title="$t('Budget templates')"
        :description="$t('Maintain the templates that can be applied to project budgets.')"
    >
        <SettingsGuideBanner
            variant="banner"
            storage-key="settings-guide.budget.templates"
            title="How budget templates work"
            :paragraphs="guideParagraphs"
            footnote="Caution: applying a template to a project irreversibly replaces the project's existing budget table."
            class="mb-4"
        />
        <SettingsCard :title="$t('Budget templates')" :count="budget.table.length">
            <template #actions>
                <Link v-if="canOpenTrash" :href="route('project.budget.trashed')" class="text-xs font-medium text-accent-700 hover:underline">
                    {{ $t('Recycle bin') }}
                </Link>
            </template>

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
                            @budget-updated="reloadBudget"
                        />
                    </div>
                </li>
            </ul>

            <SettingsListEmpty
                v-else
                :class="budget.table.length > 0 ? 'mt-4' : ''"
                :text="$t('No budget templates yet. Create one by choosing Save as template in a project budget.')"
                :filtered-text="$t('No template matches your search.')"
                :filtered="template_search.trim() !== ''"
                @reset="template_search = ''"
            />
        </SettingsCard>
    </BudgetSettingsHeader>
</template>

<script setup>
import {computed, ref} from 'vue'
import {Link, router} from '@inertiajs/vue3'
import BudgetComponent from '@/Layouts/Components/BudgetComponent.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import {can, is} from 'laravel-permission-to-vuejs'
import BudgetSettingsHeader from '@/Pages/BudgetSettings/BudgetSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'

// Dieselbe Bedingung wie der Papierkorb-Reiter für Budgetvorlagen
const canOpenTrash = can('can manage global project budgets') || is('artwork admin')

const guideParagraphs = [
    'Templates are not created here: open a project budget and choose Save as template. The template then appears on this page.',
    'This page is only for maintaining existing templates.',
]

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
