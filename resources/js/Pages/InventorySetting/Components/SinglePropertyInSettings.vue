<template>
    <td class="py-4 pr-4 pl-6 text-sm font-medium whitespace-nowrap text-text first-letter:capitalize max-w-name truncate" :title="property?.name">{{ property?.name }}</td>
        <td class="p-4 text-sm whitespace-nowrap text-text-subtle max-w-tooltip truncate" :title="property.tooltip_text ?? $t('No tooltip text')">{{ property.tooltip_text ?? $t('No tooltip text') }}</td>
        <td class="p-4 text-sm whitespace-nowrap text-text-subtle">{{ $t(capitalizeFirstLetter(property?.type)) }}</td>
        <td class="p-4 text-sm whitespace-nowrap text-text-subtle">
            <span v-if="property?.is_filterable" class="inline-flex items-center rounded-md bg-success-surface px-2 py-1 text-xs font-medium text-success ring-1 ring-success ring-inset">{{ $t('Yes') }}</span>
            <span v-else class="inline-flex items-center rounded-md bg-danger-surface px-2 py-1 text-xs font-medium text-danger ring-1 ring-danger ring-inset">{{ $t('No') }}</span>
        </td>
        <td class="p-4 text-sm whitespace-nowrap text-text-subtle">
            <span v-if="property?.show_in_list" class="inline-flex items-center rounded-md bg-success-surface px-2 py-1 text-xs font-medium text-success ring-1 ring-success ring-inset">{{ $t('Yes') }}</span>
            <span v-else class="inline-flex items-center rounded-md bg-danger-surface px-2 py-1 text-xs font-medium text-danger ring-1 ring-danger ring-inset">{{ $t('No') }}</span>
        </td>
    <td class="p-4 text-sm whitespace-nowrap text-text-subtle">
        <span v-if="property?.is_required" class="inline-flex items-center rounded-md bg-success-surface px-2 py-1 text-xs font-medium text-success ring-1 ring-success ring-inset">{{ $t('Yes') }}</span>
        <span v-else class="inline-flex items-center rounded-md bg-danger-surface px-2 py-1 text-xs font-medium text-danger ring-1 ring-danger ring-inset">{{ $t('No') }}</span>
    </td>

    <!-- Verwendet in: Klick öffnet die Zuordnung zu Kategorien und Unterkategorien -->
    <td class="p-4 text-sm text-text-subtle">
        <button
            type="button"
            class="flex max-w-usage items-baseline gap-1 text-left hover:text-accent-700 hover:underline"
            :class="places.length === 0 ? 'text-warning' : ''"
            :title="places.length > 0 ? places.join('\n') : $t('Not used yet')"
            :aria-label="$t('Use property in categories') + ': ' + property.name"
            @click="showAssignmentsModal = true"
        >
            <span v-if="places.length === 0">{{ $t('Not used yet') }}</span>
            <template v-else>
                <span class="min-w-0 truncate">{{ places.slice(0, 2).join(', ') }}</span>
                <span v-if="places.length > 2" class="shrink-0">+{{ places.length - 2 }}</span>
            </template>
        </button>
    </td>

    <!-- Actions column -->
    <td class="py-5 pr-4 pl-4 text-sm whitespace-nowrap text-text-subtle actions-column sticky right-0">
        <div class="flex items-center gap-x-4">
            <button
                type="button"
                class="text-accent-600 hover:text-accent-700"
                :aria-label="$t('Edit') + ': ' + property.name"
                :title="$t('Edit')"
                @click="showAddEditPropertyModal = true"
            >
                <component :is="IconEdit" class="h-5 w-5" aria-hidden="true" />
            </button>
            <button
                type="button"
                class="text-accent-600 hover:text-accent-700"
                :aria-label="$t('Use property in categories') + ': ' + property.name"
                :title="$t('Use property in categories')"
                @click="showAssignmentsModal = true"
            >
                <component :is="IconSitemap" class="h-5 w-5" aria-hidden="true" />
            </button>
            <button
                v-if="property.is_deletable"
                type="button"
                class="text-danger hover:text-danger"
                :aria-label="$t('Delete property') + ': ' + property.name"
                :title="$t('Delete property')"
                @click="showDeleteConfirmation = true"
            >
                <component :is="IconTrash" class="h-5 w-5" aria-hidden="true" />
            </button>
        </div>
    </td>

    <ConfirmDeleteModal
        v-if="showDeleteConfirmation"
        :title="$t('Delete property')"
        :description="deleteDescription"
        @delete="deleteProperty"
        @closed="showDeleteConfirmation = false"
    />

    <PropertyAssignmentsModal
        v-if="showAssignmentsModal"
        :property="property"
        :tree="categoryTree"
        @close="showAssignmentsModal = false"
    />

    <AddEditArticlePropertyModal
        v-if="showAddEditPropertyModal"
        @close="showAddEditPropertyModal = false"
        :property="property"
    />
</template>

<script setup>

import ConfirmDeleteModal from "@/Layouts/Components/ConfirmDeleteModal.vue";
import {computed, ref} from "vue";
import {router} from "@inertiajs/vue3";
import {useI18n} from "vue-i18n";
import AddEditArticlePropertyModal from "@/Pages/InventorySetting/Components/AddEditArticlePropertyModal.vue";
import PropertyAssignmentsModal from "@/Pages/InventorySetting/Components/PropertyAssignmentsModal.vue";
import {IconEdit, IconSitemap, IconTrash} from "@tabler/icons-vue";

const props = defineProps({
    property: {
        type: Object,
        required: true
    },
    /** [{id, name, property_ids, subcategories: [{id, name, property_ids}]}] */
    categoryTree: {
        type: Array,
        default: () => []
    },
    /** Artikel, die für diese Eigenschaft einen Wert tragen */
    valueCount: {
        type: Number,
        default: 0
    }
})

const {t} = useI18n()

/** Namen der Kategorien und Unterkategorien, die diese Eigenschaft führen */
const places = computed(() => {
    const names = []
    for (const category of props.categoryTree) {
        if ((category.property_ids ?? []).includes(props.property.id)) {
            names.push(category.name)
            continue
        }
        for (const sub of category.subcategories ?? []) {
            if ((sub.property_ids ?? []).includes(props.property.id)) {
                names.push(category.name + ' › ' + sub.name)
            }
        }
    }
    return names
})

/** Das Löschen entfernt die Eigenschaft überall: vorher sagen, was dabei verloren geht */
const deleteDescription = computed(() => [
    t('Are you sure you want to delete this property?'),
    places.value.length > 0
        ? t('It is used in {count} places and disappears from the articles there.', {count: places.value.length}, places.value.length)
        : null,
    props.valueCount > 0
        ? t('{count} articles have a value for it. These values are deleted for good.', {count: props.valueCount}, props.valueCount)
        : null,
].filter(Boolean).join(' '))

const showDeleteConfirmation = ref(false)
const showAssignmentsModal = ref(false)
const showAddEditPropertyModal = ref(false)
const capitalizeFirstLetter = (val) => {
    return String(val).charAt(0).toUpperCase() + String(val).slice(1);
}

const deleteProperty = () => {
    router.delete(route('inventory-management.settings.properties.delete', {inventoryArticleProperty: props.property.id}), {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteConfirmation.value = false
        }
    })
}
</script>

<style scoped>
.actions-column {
    width: 100px;
    min-width: 100px;
    background-color: white;
    /* Abgrenzung zur darunter durchscrollenden Tabelle (H-Scroll-Fall) */
    border-left: 1px solid #e5e7eb;
    box-shadow: -4px 0 6px -2px rgba(0, 0, 0, 0.06);
}

.max-w-name {
    max-width: 200px;
}

.max-w-tooltip {
    max-width: 250px;
}

.max-w-usage {
    max-width: 260px;
}
</style>
