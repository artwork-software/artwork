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

        <PropertyAssignmentTree
            v-model:category-ids="categoryIds"
            v-model:sub-category-ids="subIds"
            class="mt-3"
            :tree="tree"
            :id-prefix="'assign-' + property.id"
        />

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
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import PropertyAssignmentTree from '@/Pages/InventorySetting/Components/Properties/PropertyAssignmentTree.vue'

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

const categoryIds = ref([...initialCategoryIds])
const subIds = ref([...initialSubIds])
const processing = ref(false)

const sorted = (values) => [...values].sort((a, b) => a - b)

const changed = computed(() => JSON.stringify([sorted(categoryIds.value), sorted(subIds.value)])
    !== JSON.stringify([sorted(initialCategoryIds), sorted(initialSubIds)]))

const summary = computed(() => {
    const categories = categoryIds.value.length
    const subs = subIds.value.length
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
