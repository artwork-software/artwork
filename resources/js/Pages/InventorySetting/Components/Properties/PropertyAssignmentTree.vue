<template>
    <div>
        <!-- Enter in der Suche darf ein umgebendes Formular nicht absenden -->
        <div v-if="tree.length > 6" @keydown.enter.prevent>
            <BaseInput
                :id="idPrefix + '-search'"
                v-model="query"
                label="Search categories"
                :show-label="false"
                :placeholder="$t('Search categories')"
                is-small
            />
        </div>

        <ul
            v-if="visibleTree.length > 0"
            class="space-y-2 overflow-y-auto pr-1"
            :class="[maxHeightClass, tree.length > 6 ? 'mt-3' : '']"
        >
            <li v-for="category in visibleTree" :key="category.id" class="rounded-md border border-border-subtle">
                <div class="px-3 py-2" :class="category.subcategories.length > 0 ? 'border-b border-border-subtle' : ''">
                    <BaseCheckbox
                        :id="idPrefix + '-category-' + category.id"
                        :model-value="categoryState(category)"
                        :label="category.name"
                        @update:model-value="(checked) => setCategory(category, checked)"
                    />
                </div>
                <ul v-if="category.subcategories.length > 0" class="space-y-1.5 py-2 pr-3 pl-9">
                    <li v-for="sub in category.subcategories" :key="sub.id">
                        <BaseCheckbox
                            :id="idPrefix + '-sub-' + sub.id"
                            :model-value="categorySet.has(category.id) || subSet.has(sub.id)"
                            :label="sub.name"
                            :description="categorySet.has(category.id) ? $t('Comes via the category') : undefined"
                            :disabled="categorySet.has(category.id)"
                            @update:model-value="(checked) => setSub(sub, checked)"
                        />
                    </li>
                </ul>
            </li>
        </ul>
        <p v-else class="rounded-md border border-dashed border-border px-3 py-4 text-sm text-text-subtle">
            {{ tree.length === 0 ? $t('No categories yet.') : $t('No category matches your search.') }}
        </p>
    </div>
</template>

<script setup>
import {computed, ref} from 'vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'

defineOptions({name: 'PropertyAssignmentTree'})

const props = defineProps({
    /** [{id, name, subcategories: [{id, name}]}] */
    tree: {type: Array, default: () => []},
    /** Kategorien, die die Eigenschaft führen */
    categoryIds: {type: Array, default: () => []},
    /** Einzelne Unterkategorien, deren Kategorie die Eigenschaft nicht führt */
    subCategoryIds: {type: Array, default: () => []},
    idPrefix: {type: String, default: 'assign'},
    maxHeightClass: {type: String, default: 'max-h-96'},
})

const emit = defineEmits(['update:categoryIds', 'update:subCategoryIds'])

const query = ref('')

const categorySet = computed(() => new Set(props.categoryIds))
const subSet = computed(() => new Set(props.subCategoryIds))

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

const subcategoriesOf = (category) => props.tree.find((entry) => entry.id === category.id)?.subcategories ?? []

/** Haken, Strich (nur einzelne Unterkategorien) oder leer */
const categoryState = (category) => {
    if (categorySet.value.has(category.id)) {
        return true
    }
    return subcategoriesOf(category).some((sub) => subSet.value.has(sub.id)) ? 'indeterminate' : false
}

const sorted = (values) => [...values].sort((a, b) => a - b)

const setCategory = (category, checked) => {
    const nextCategories = new Set(categorySet.value)
    const nextSubs = new Set(subSet.value)
    // Die Kategorie gilt für alle Unterkategorien: einzelne Haken darunter entfallen in beiden Richtungen
    for (const sub of subcategoriesOf(category)) {
        nextSubs.delete(sub.id)
    }
    if (checked) {
        nextCategories.add(category.id)
    } else {
        nextCategories.delete(category.id)
    }
    emit('update:categoryIds', sorted(nextCategories))
    emit('update:subCategoryIds', sorted(nextSubs))
}

const setSub = (sub, checked) => {
    const next = new Set(subSet.value)
    if (checked) {
        next.add(sub.id)
    } else {
        next.delete(sub.id)
    }
    emit('update:subCategoryIds', sorted(next))
}
</script>
