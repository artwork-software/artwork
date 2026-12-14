<template>
    <FundingSourcesSettingsHeader
        :title="$t('Sources of funding')"
        :description="$t('Define categories. These can then be filtered in the overview.')"
    >
        <template #actions>
            <BaseUIButton variant="primary" icon="IconCirclePlus" label="Create source category" @click="editing = {category: null}" />
        </template>

        <SettingsGuideBanner
            variant="static"
            title="How funding source categories work"
            :paragraphs="guideParagraphs"
            class="mb-4"
        />

        <SettingsCard :title="$t('Source categories')" :count="moneySourceCategories.length">
            <div v-if="moneySourceCategories.length > 5" class="max-w-md">
                <BaseInput
                    id="money-source-category-search"
                    v-model="query"
                    label="Search source categories"
                    :show-label="false"
                    :placeholder="$t('Search source categories')"
                    is-small
                />
            </div>

            <ul v-if="visibleCategories.length > 0" class="divide-y divide-border-subtle border-y border-border-subtle" :class="moneySourceCategories.length > 5 ? 'mt-4' : ''">
                <SettingsRow
                    v-for="category in visibleCategories"
                    :key="category.id"
                    :name="category.name"
                    icon="IconTag"
                    @open="editing = {category}"
                >
                    <template #meta>
                        <span v-if="category.money_sources_count > 0">
                            {{ $t('Assigned to {count} funding sources', {count: category.money_sources_count}, category.money_sources_count) }}
                        </span>
                        <span v-else>{{ $t('Not assigned to any funding source yet') }}</span>
                    </template>
                    <template #actions>
                        <SettingsRowAction icon="IconEdit" :label="$t('Rename')" :subject="category.name" @click="editing = {category}" />
                        <SettingsRowAction icon="IconTrash" :label="$t('Delete')" :subject="category.name" danger @click="deleting = category" />
                    </template>
                </SettingsRow>
            </ul>

            <SettingsListEmpty
                v-else
                :class="moneySourceCategories.length > 5 ? 'mt-4' : ''"
                :text="$t('No source categories yet.')"
                :filtered-text="$t('No source category matches your search.')"
                :filtered="query.trim() !== ''"
                action-label="Create source category"
                @reset="query = ''"
                @action="editing = {category: null}"
            />
        </SettingsCard>

        <SettingsNameModal
            v-if="editing"
            :key="editing.category?.id ?? 'new'"
            :title="editing.category ? 'Rename source category' : 'Create source category'"
            :initial-name="editing.category?.name ?? ''"
            :other-names="namesExcept(moneySourceCategories, editing.category?.id ?? null)"
            :error="form.errors.name ?? ''"
            :processing="form.processing"
            @save="save"
            @close="closeEditing"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete source category')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteCategory"
            @closed="deleting = null"
        />
    </FundingSourcesSettingsHeader>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router, useForm} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import FundingSourcesSettingsHeader from '@/Pages/MoneySources/Components/FundingSourcesSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import SettingsNameModal from '@/Artwork/Settings/SettingsNameModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {matchesQuery, namesExcept} from '@/Artwork/Settings/settingsList.js'

const props = defineProps({
    /** Kategorien mit money_sources_count */
    moneySourceCategories: {type: Array, default: () => []},
})

const {t} = useI18n()

const guideParagraphs = [
    'Categories are plain labels to classify your funding sources.',
    'You assign a funding source to its categories in the detail view of the funding source, not here.',
    'Categories appear as the All categories filter in the funding sources overview and as a chip on each source.',
]

const query = ref('')
const visibleCategories = computed(() => matchesQuery(props.moneySourceCategories, query.value))

// --- Anlegen und Umbenennen ------------------------------------------------------------
const editing = ref(null)
const form = useForm({name: ''})

function closeEditing() {
    editing.value = null
    form.clearErrors()
}

function save({name}) {
    form.name = name
    const options = {preserveScroll: true, onSuccess: closeEditing}
    if (editing.value.category) {
        form.patch(route('money_source_categories.update', {moneySourceCategory: editing.value.category.id}), options)
        return
    }
    form.post(route('money_source_categories.store'), options)
}

// --- Löschen ---------------------------------------------------------------------------
const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const count = deleting.value.money_sources_count ?? 0
    const text = t('The source category “{name}” is deleted permanently.', {name: deleting.value.name})
    return count > 0
        ? text + ' ' + t('{count} funding sources lose this category.', {count}, count)
        : text + ' ' + t('It is not assigned to any funding source.')
})

function deleteCategory() {
    deletingInProgress.value = true
    router.delete(route('money_source_categories.destroy', {moneySourceCategory: deleting.value.id}), {
        preserveScroll: true,
        onFinish: () => {
            deletingInProgress.value = false
            deleting.value = null
        },
    })
}
</script>
