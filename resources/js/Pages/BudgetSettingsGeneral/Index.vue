<template>
    <BudgetSettingsHeader
        :title="$t('General')"
        :description="$t('Set the names of the first three columns of new budget tables.')"
    >
        <SettingsGuideBanner
            variant="banner"
            storage-key="settings-guide.budget.general"
            title="How the column names work"
            :paragraphs="guideParagraphs"
            class="mb-4"
        />

        <SettingsCard
            :title="$t('Column names of new budget tables')"
            :description="$t('Specify here what the first three columns of new budget tables should be called')"
        >
            <form class="max-w-xl space-y-4" @submit.prevent="save">
                <BaseInput
                    v-for="(column, index) in form.columns"
                    :id="'budget-column-' + column.id"
                    :key="column.id"
                    v-model="column.column_name"
                    :label="$t('Column {number}', {number: index + 1})"
                    without-translation
                    required
                    :error="form.errors['columns.' + index + '.column_name'] ?? ''"
                />
                <div class="flex flex-wrap items-center gap-3">
                    <BaseUIButton
                        variant="primary"
                        type="submit"
                        label="Save"
                        icon="IconCheck"
                        :disabled="!form.isDirty || hasEmptyName"
                        :processing="form.processing"
                    />
                    <BaseUIButton
                        v-if="form.isDirty"
                        variant="ghost"
                        label="Discard changes"
                        hide-icon
                        :disabled="form.processing"
                        @click="form.reset()"
                    />
                    <span v-if="form.isDirty" class="text-xs text-warning" role="status">{{ $t('Unsaved changes') }}</span>
                </div>
            </form>
        </SettingsCard>
    </BudgetSettingsHeader>
</template>

<script setup>
import {computed} from 'vue'
import {useForm} from '@inertiajs/vue3'
import BudgetSettingsHeader from '@/Pages/BudgetSettings/BudgetSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import {useUnsavedChangesGuard} from '@/Composeables/useUnsavedChangesGuard.js'

const props = defineProps({
    budgetColumnSettings: {type: Array, default: () => []},
})

const guideParagraphs = [
    'The column names apply only to newly created budget tables. Existing project budgets keep their names.',
    'If account management is activated, columns 1 and 2 become select fields for accounts and cost units. The names entered here then only serve as headings.',
]

const form = useForm({
    columns: props.budgetColumnSettings.map((setting) => ({id: setting.id, column_name: setting.column_name ?? ''})),
})

const hasEmptyName = computed(() => form.columns.some((column) => column.column_name.trim() === ''))

useUnsavedChangesGuard(() => form.isDirty)

function save() {
    if (hasEmptyName.value || form.processing) return
    form.patch(route('budget-settings.general.update-all'), {
        preserveScroll: true,
        onSuccess: () => form.defaults(),
    })
}
</script>
