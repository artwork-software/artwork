<template>
    <ArtworkBaseModal
        title="Use property in categories"
        :description="property.name"
        modal-size="sm:max-w-xl"
        @close="$emit('close')"
    >
        <p class="text-xs text-text-subtle">
            {{ $t('A property of a category applies to all of its sub-categories. Where you add it, existing articles get an empty field. Where you remove it, empty fields disappear and values already entered stay on the articles.') }}
        </p>

        <BaseInput
            v-if="tree.length > 6"
            id="property-assignments-search"
            v-model="query"
            class="mt-3"
            label="Search categories"
            :show-label="false"
            :placeholder="$t('Search categories')"
            is-small
        />

        <ul v-if="visibleTree.length > 0" class="mt-3 max-h-96 space-y-2 overflow-y-auto pr-1">
            <li v-for="category in visibleTree" :key="category.id" class="rounded-md border border-border-subtle">
                <div class="px-3 py-2" :class="category.subcategories.length > 0 ? 'border-b border-border-subtle' : ''">
                    <BaseCheckbox
                        :id="'assign-category-' + category.id"
                        :model-value="categoryState(category)"
                        :label="category.name"
                        @update:model-value="(checked) => setCategory(category, checked)"
                    />
                </div>
                <ul v-if="category.subcategories.length > 0" class="space-y-1.5 py-2 pr-3 pl-9">
                    <li v-for="sub in category.subcategories" :key="sub.id">
                        <BaseCheckbox
                            :id="'assign-sub-' + sub.id"
                            :model-value="categoryIds.has(category.id) || subIds.has(sub.id)"
                            :label="sub.name"
                            :description="categoryIds.has(category.id) ? $t('Comes via the category') : undefined"
                            :disabled="categoryIds.has(category.id)"
                            @update:model-value="(checked) => setSub(sub, checked)"
                        />
                    </li>
                </ul>
            </li>
        </ul>
        <p v-else class="mt-3 rounded-md border border-dashed border-border px-3 py-4 text-sm text-text-subtle">
            {{ tree.length === 0 ? $t('No categories yet.') : $t('No category matches your search.') }}
        </p>

        <template #footer>
            <span class="mr-auto text-xs text-text-subtle">{{ summary }}</span>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="processing" @click="$emit('close')" />
            <BaseUIButton
                label="Save"
                variant="primary"
                icon="IconDeviceFloppy"
                :processing="processing"
                :disabled="processing || !changed"
                @click="save"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'

defineOptions({name: 'PropertyAssignmentsModal'})

const props = defineProps({
    property: {type: Object, required: true},
    /** [{id, name, property_ids, subcategories: [{id, name, property_ids}]}] */
    tree: {type: Array, default: () => []},
})

const emit = defineEmits(['close'])

const {t} = useI18n()

const uses = (entry) => (entry.property_ids ?? []).includes(props.property.id)

const initialCategoryIds = props.tree.filter(uses).map((category) => category.id)
const initialSubIds = props.tree
    .filter((category) => !uses(category))
    .flatMap((category) => category.subcategories.filter(uses).map((sub) => sub.id))

const categoryIds = ref(new Set(initialCategoryIds))
const subIds = ref(new Set(initialSubIds))
const query = ref('')
const processing = ref(false)

const visibleTree = computed(() => {
    const needle = query.value.trim().toLowerCase()
    if (!needle) {
        return props.tree
    }
    return props.tree
        .map((category) => {
            if (category.name.toLowerCase().includes(needle)) {
                return category
            }
            const subcategories = category.subcategories.filter((sub) => sub.name.toLowerCase().includes(needle))
            return subcategories.length > 0 ? {...category, subcategories} : null
        })
        .filter(Boolean)
})

/** Haken, Strich (nur einzelne Unterkategorien) oder leer */
const categoryState = (category) => {
    if (categoryIds.value.has(category.id)) {
        return true
    }
    const all = props.tree.find((entry) => entry.id === category.id)?.subcategories ?? []
    return all.some((sub) => subIds.value.has(sub.id)) ? 'indeterminate' : false
}

const setCategory = (category, checked) => {
    const nextCategories = new Set(categoryIds.value)
    const nextSubs = new Set(subIds.value)
    // Die Kategorie gilt für alle Unterkategorien: einzelne Haken darunter entfallen in beiden Richtungen
    for (const sub of props.tree.find((entry) => entry.id === category.id)?.subcategories ?? []) {
        nextSubs.delete(sub.id)
    }
    if (checked) {
        nextCategories.add(category.id)
    } else {
        nextCategories.delete(category.id)
    }
    categoryIds.value = nextCategories
    subIds.value = nextSubs
}

const setSub = (sub, checked) => {
    const next = new Set(subIds.value)
    if (checked) {
        next.add(sub.id)
    } else {
        next.delete(sub.id)
    }
    subIds.value = next
}

const sorted = (values) => [...values].sort((a, b) => a - b)

const changed = computed(() => JSON.stringify([sorted(categoryIds.value), sorted(subIds.value)])
    !== JSON.stringify([sorted(initialCategoryIds), sorted(initialSubIds)]))

const summary = computed(() => {
    const categories = categoryIds.value.size
    const subs = subIds.value.size
    if (categories === 0 && subs === 0) {
        return t('Not used yet')
    }
    return [
        categories > 0 ? t('{count} categories', {count: categories}, categories) : null,
        subs > 0 ? t('{count} sub-categories', {count: subs}, subs) : null,
    ].filter(Boolean).join(' · ')
})

const save = () => {
    router.patch(route('inventory-management.settings.properties.assignments', {
        inventoryArticleProperty: props.property.id,
    }), {
        category_ids: sorted(categoryIds.value),
        sub_category_ids: sorted(subIds.value),
    }, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            processing.value = true
        },
        onSuccess: () => emit('close'),
        onFinish: () => {
            processing.value = false
        },
    })
}
</script>
