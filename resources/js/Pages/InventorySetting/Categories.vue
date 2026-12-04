<template>
    <InventorySettingsHeader
        :title="$t('Categories')"
        :description="$t('Edit and create categories for your inventory.')"
    >
        <template #actions>
            <BaseUIButton variant="primary" icon="IconCirclePlus" label="Create Category" @click="startNewCategory" />
        </template>

        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.inventory.categories"
            title="How does this area work?"
            :paragraphs="[
                'Categories form the tree structure of the inventory sidebar. At the same time they define the field schema of the articles: the properties assigned to a category become the fields of its articles.',
                'Properties of a category apply to all of its articles. A sub-category adds further properties for its own articles only.',
                'Changes are collected and only take effect when you save. Before saving you see what the change does to existing articles.',
                'A category can only be deleted once it no longer contains any articles (including those in the trash). Its sub-categories are deleted with it.',
            ]"
        />

        <!-- Während eine Anfrage läuft, ist der Editor gesperrt: Eingaben in dieser Zeit gingen sonst verloren -->
        <div
            class="grid grid-cols-1 items-start gap-4 lg:grid-cols-[18rem_minmax(0,1fr)]"
            :class="processing ? 'opacity-60' : ''"
            :inert="processing"
            :aria-busy="processing"
        >
            <CategoryTree
                class="lg:sticky lg:top-4"
                :categories="categories"
                :draft="draft"
                :selected-key="selectedKey"
                :selected-sub-uid="selectedSubUid"
                :dirty="dirty"
                @select="onTreeSelect"
                @add-sub="addSubCategory"
            />

            <section v-if="draft" ref="editorRef" class="min-w-0 scroll-mt-20 rounded-lg border border-border-subtle bg-surface p-5 shadow-raised">
                <!-- Kategorie -->
                <template v-if="!selectedSub">
                    <header class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs text-text-subtle">{{ $t('Category') }}</p>
                            <h2 class="truncate text-lg font-medium text-text">{{ draft.name || $t('New category') }}</h2>
                            <p v-if="!isNew" class="mt-0.5 text-xs text-text-subtle">
                                {{ $t('{count} articles', {count: original?.articles_count ?? 0}, original?.articles_count ?? 0) }}
                                ·
                                {{ $t('{count} sub-categories', {count: draft.subcategories.length}, draft.subcategories.length) }}
                            </p>
                        </div>
                        <div v-if="!isNew" class="flex items-center gap-2">
                            <span :title="dirty ? $t('Save your changes first.') : ''">
                                <BaseUIButton
                                    variant="secondary"
                                    size="sm"
                                    icon="IconCopy"
                                    label="Duplicate"
                                    :disabled="dirty || processing"
                                    @click="duplicateCategory"
                                />
                            </span>
                            <span :title="hasArticles ? $t('This category still contains articles and cannot be deleted.') : ''">
                                <BaseUIButton
                                    variant="danger"
                                    size="sm"
                                    icon="IconTrash"
                                    label="Delete"
                                    :disabled="hasArticles || processing"
                                    @click="showDeleteCategory = true"
                                />
                            </span>
                        </div>
                    </header>

                    <div class="mt-5 grid grid-cols-1 gap-4">
                        <BaseInput
                            id="category-name"
                            v-model="draft.name"
                            label="Category Name"
                            required
                            :error="serverErrors.name ?? ''"
                        />
                        <BaseCheckbox
                            id="category-show-in-shop"
                            v-model="draft.show_in_shop"
                            :label="$t('Show articles of this category in the public shop')"
                            :description="$t('Only articles of categories with this switch appear in the shop. Which properties customers see is set per property.')"
                        />
                    </div>

                    <div class="mt-8">
                        <BasePageTitle
                            title="Properties of the category"
                            description="These properties become fields of every article of the category, in all sub-categories. The order here is the order of the fields in the article form."
                        />

                        <ul v-if="promotable.length > 0" class="mt-3 space-y-1.5">
                            <li
                                v-for="property in promotable"
                                :key="property.id"
                                class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-accent-200 bg-accent-50 px-3 py-2 text-sm text-text"
                            >
                                <span>{{ $t('“{name}” is part of every sub-category. It can be kept once in the category instead.', {name: property.name}) }}</span>
                                <BaseUIButton
                                    variant="secondary"
                                    size="sm"
                                    icon="IconArrowBarToUp"
                                    label="Move to category"
                                    @click="promote(property.id)"
                                />
                            </li>
                        </ul>

                        <CategoryPropertyList
                            @emptied="focusPickerTrigger"
                            v-model="draft.properties"
                            class="mt-4"
                            :catalog="catalog"
                            :rooms="rooms"
                            :manufacturers="manufacturers"
                            id-prefix="category"
                            :empty-text="$t('This category has no properties yet. Its articles only have the standard fields.')"
                        />

                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <BaseUIButton
                                v-if="!pickerOpen"
                                variant="secondary"
                                size="sm"
                                icon="IconLibraryPlus"
                                label="Add property"
                                data-picker-trigger
                                @click="pickerOpen = true"
                            />
                            <BaseUIButton
                                v-if="!pickerOpen && copySources.length > 0"
                                variant="ghost"
                                size="sm"
                                icon="IconCopy"
                                label="Take over from another category"
                                @click="showCopyModal = true"
                            />
                        </div>
                        <PropertyPicker
                            v-if="pickerOpen"
                            class="mt-3"
                            id-prefix="category-picker"
                            :catalog="propertyList"
                            :assigned-ids="draft.properties.map((property) => property.id)"
                            :notes="categoryPickerNotes"
                            :usage="usage"
                            @add="addToCategory"
                            @close="pickerOpen = false"
                        />
                    </div>

                    <div class="mt-8">
                        <div class="flex items-start justify-between gap-4">
                            <BasePageTitle
                                title="Sub-Categories"
                                description="Sub-categories divide the category further and add their own properties."
                            />
                            <BaseUIButton
                                variant="secondary"
                                size="sm"
                                icon="IconCategoryPlus"
                                label="Add sub-category"
                                class="shrink-0"
                                @click="addSubCategory"
                            />
                        </div>

                        <ul v-if="draft.subcategories.length > 0" class="mt-3 divide-y divide-border-subtle rounded-md border border-border-subtle">
                            <li v-for="sub in draft.subcategories" :key="sub.uid" class="flex items-center gap-2 px-3 py-2">
                                <button
                                    type="button"
                                    class="flex min-w-0 flex-1 items-center gap-3 text-left text-sm hover:text-accent-700"
                                    @click="selectedSubUid = sub.uid"
                                >
                                    <span class="min-w-0 flex-1 truncate font-medium" :class="sub.name ? 'text-text' : 'italic text-text-subtle'">
                                        {{ sub.name || $t('New sub-category') }}
                                    </span>
                                    <span class="shrink-0 text-xs text-text-subtle">
                                        {{ $t('{count} own properties', {count: sub.properties.length}, sub.properties.length) }}
                                        ·
                                        {{ $t('{count} articles', {count: subArticles(sub)}, subArticles(sub)) }}
                                    </span>
                                    <PropertyIcon name="IconChevronRight" class="size-4 shrink-0 text-text-subtle" aria-hidden="true" />
                                </button>
                                <button
                                    type="button"
                                    class="rounded p-1 text-text-subtle hover:bg-danger-surface hover:text-danger"
                                    :aria-label="$t('Delete sub-category') + ': ' + sub.name"
                                    :title="$t('Delete sub-category')"
                                    @click="askRemoveSubCategory(sub)"
                                >
                                    <PropertyIcon name="IconTrash" class="size-4" aria-hidden="true" />
                                </button>
                            </li>
                        </ul>
                        <p v-else class="mt-3 rounded-md border border-dashed border-border px-3 py-4 text-sm text-text-subtle">
                            {{ $t('This category has no sub-categories.') }}
                        </p>
                    </div>
                </template>

                <!-- Unterkategorie -->
                <template v-else>
                    <header class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <button
                                type="button"
                                class="flex items-center gap-1 text-xs text-text-subtle hover:text-accent-700"
                                @click="selectedSubUid = null"
                            >
                                <PropertyIcon name="IconArrowLeft" class="size-3.5" aria-hidden="true" />
                                {{ $t('Sub-category of “{name}”', {name: draft.name || $t('New category')}) }}
                            </button>
                            <h2 class="truncate text-lg font-medium text-text">{{ selectedSub.name || $t('New sub-category') }}</h2>
                            <p v-if="selectedSub.id" class="mt-0.5 text-xs text-text-subtle">
                                {{ $t('{count} articles', {count: subArticles(selectedSub)}, subArticles(selectedSub)) }}
                            </p>
                        </div>
                        <BaseUIButton
                            variant="danger"
                            size="sm"
                            icon="IconTrash"
                            label="Delete sub-category"
                            @click="askRemoveSubCategory(selectedSub)"
                        />
                    </header>

                    <div class="mt-5">
                        <BaseInput
                            :id="'sub-category-name-' + selectedSub.uid"
                            :key="selectedSub.uid"
                            ref="subNameInput"
                            v-model="selectedSub.name"
                            label="Sub-Category Name"
                            required
                        />
                    </div>

                    <fieldset class="mt-8 rounded-md border border-dashed border-border px-3 pt-1 pb-3">
                        <legend class="flex items-center gap-1.5 px-1.5 text-xs font-medium text-text-subtle">
                            <PropertyIcon name="IconLock" class="size-3.5" aria-hidden="true" />
                            {{ $t('Inherited from “{name}”', {name: draft.name || $t('New category')}) }}
                        </legend>
                        <ul v-if="draft.properties.length > 0" class="divide-y divide-border-subtle">
                            <li
                                v-for="assignment in draft.properties"
                                :key="assignment.id"
                                class="flex items-center gap-2 py-1.5 text-sm text-text-subtle"
                            >
                                <PropertyIcon
                                    :name="propertyTypeIcon(catalog.get(assignment.id)?.type)"
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span class="min-w-0 flex-1 truncate">{{ catalog.get(assignment.id)?.name ?? '#' + assignment.id }}</span>
                                <span class="shrink-0 text-xs">{{ $t(propertyTypeLabel(catalog.get(assignment.id)?.type)) }}</span>
                                <span
                                    v-if="assignment.isRequired || catalog.get(assignment.id)?.is_required"
                                    class="shrink-0 rounded bg-surface-sunken px-1.5 text-xs"
                                >{{ $t('Required field') }}</span>
                            </li>
                        </ul>
                        <p v-else class="py-1.5 text-sm text-text-subtle">
                            {{ $t('The category has no properties of its own.') }}
                        </p>
                        <button
                            type="button"
                            class="mt-2 text-xs font-medium text-accent-700 hover:underline"
                            @click="selectedSubUid = null"
                        >
                            {{ $t('Edit in the category') }}
                        </button>
                    </fieldset>

                    <div class="mt-6">
                        <BasePageTitle
                            title="Own properties of the sub-category"
                            description="These properties only become fields of the articles in this sub-category. They follow after the fields of the category."
                        />

                        <CategoryPropertyList
                            @emptied="focusPickerTrigger"
                            v-model="selectedSub.properties"
                            class="mt-4"
                            :catalog="catalog"
                            :rooms="rooms"
                            :manufacturers="manufacturers"
                            :id-prefix="'sub-' + selectedSub.uid"
                            :empty-text="$t('This sub-category adds no properties of its own yet.')"
                            :promote-label="$t('Move to category')"
                            @promote="(propertyId) => promote(propertyId, selectedSub)"
                        />

                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <BaseUIButton
                                v-if="!pickerOpen"
                                variant="secondary"
                                size="sm"
                                icon="IconLibraryPlus"
                                label="Add property"
                                data-picker-trigger
                                @click="pickerOpen = true"
                            />
                            <BaseUIButton
                                v-if="!pickerOpen && copySources.length > 0"
                                variant="ghost"
                                size="sm"
                                icon="IconCopy"
                                label="Take over from another category"
                                @click="showCopyModal = true"
                            />
                        </div>
                        <PropertyPicker
                            v-if="pickerOpen"
                            :key="selectedSub.uid"
                            class="mt-3"
                            :id-prefix="'sub-picker-' + selectedSub.uid"
                            :catalog="propertyList"
                            :assigned-ids="selectedSub.properties.map((property) => property.id)"
                            :blocked="subPickerBlocked"
                            :suggested-ids="siblingPropertyIds"
                            :usage="usage"
                            @add="addToSubCategory"
                            @close="pickerOpen = false"
                        />
                    </div>
                </template>
            </section>

            <section v-else class="rounded-lg border border-border-subtle bg-surface p-8 shadow-raised">
                <EmptyState
                    :title="$t('No categories yet.')"
                    :description="$t('Create your first category to structure the inventory and to define the fields of its articles.')"
                    action-label="Create Category"
                    icon="IconCategory"
                    @action="startNewCategory"
                />
            </section>
        </div>

        <CategorySaveBar
            v-if="draft && dirty"
            v-model:apply-defaults="applyDefaults"
            v-model:purge-removed="purgeRemoved"
            :name="original?.name ?? draft.name"
            :is-new="isNew"
            :impact="impact"
            :problems="problems"
            :server-errors="Object.values(serverErrors)"
            :processing="processing"
            :compact="pickerOpen"
            @save="save"
            @discard="discard"
        />

        <CopyPropertiesModal
            v-if="showCopyModal"
            :sources="copySources"
            :catalog="catalog"
            :unavailable-ids="copyUnavailableIds"
            @copy="copyAssignments"
            @close="showCopyModal = false"
        />

        <ConfirmDeleteModal
            v-if="showDeleteCategory"
            :title="$t('Delete category')"
            :description="$t('Are you sure you want to delete this category? Its sub-categories will be deleted as well. Categories that still contain articles cannot be deleted.')"
            @delete="deleteCategory"
            @closed="showDeleteCategory = false"
        />

        <ConfirmDeleteModal
            v-if="subCategoryToRemove"
            :title="$t('Delete sub-category')"
            :description="$t('Are you sure you want to delete this sub-category? Its articles are kept and remain in the category without a sub-category. The deletion takes effect when you save.')"
            @delete="confirmRemoveSubCategory"
            @closed="subCategoryToRemove = null"
        />

        <ConfirmDeleteModal
            v-if="pendingSelection"
            :title="$t('Discard changes?')"
            :description="$t('You have unsaved changes to “{name}”. If you continue, they are lost.', {name: original?.name ?? draft?.name ?? ''})"
            :button="$t('Discard changes')"
            @delete="confirmPendingSelection"
            @closed="pendingSelection = null"
        />
    </InventorySettingsHeader>
</template>

<script setup>
import {computed, nextTick, onBeforeUnmount, onMounted, ref, watch} from 'vue'
import {router, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import InventorySettingsHeader from '@/Pages/InventorySetting/Components/InventorySettingsHeader.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BasePageTitle from '@/Artwork/Titles/BasePageTitle.vue'
import EmptyState from '@/Artwork/Feedback/EmptyState.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import CategoryTree from '@/Pages/InventorySetting/Components/Categories/CategoryTree.vue'
import CategoryPropertyList from '@/Pages/InventorySetting/Components/Categories/CategoryPropertyList.vue'
import CategorySaveBar from '@/Pages/InventorySetting/Components/Categories/CategorySaveBar.vue'
import CopyPropertiesModal from '@/Pages/InventorySetting/Components/Categories/CopyPropertiesModal.vue'
import PropertyPicker from '@/Pages/InventorySetting/Components/Categories/PropertyPicker.vue'
import {propertyTypeIcon, propertyTypeLabel} from '@/Pages/InventorySetting/Components/Categories/propertyTypes.js'
import {
    buildValueCountMap,
    computeImpact,
    draftFingerprint,
    draftPayload,
    draftProblems,
    emptyDraft,
    emptySubCategory,
    newDraftProperty,
    promoteProperty,
    promotionCandidates,
    toDraft,
    toDraftProperty,
} from '@/Pages/InventorySetting/Components/Categories/categoryDraft.js'
import {idFromSearch, seenBefore} from '@/Pages/InventorySetting/Components/Categories/pageFreshness.js'

const props = defineProps({
    /** Alle Kategorien mit Eigenschaften, Unterkategorien und Artikelzahlen */
    categories: {type: Array, required: true},
    /** Eigenschaften-Katalog in globaler Reihenfolge */
    properties: {type: Array, required: true},
    /** Artikel mit gefülltem Wert je Kategorie, Unterkategorie und Eigenschaft */
    valueCounts: {type: Array, default: () => []},
    rooms: {type: Array, default: () => []},
    manufacturers: {type: Array, default: () => []},
    selectedCategoryId: {type: [Number, null], default: null},
    selectedSubCategoryId: {type: [Number, null], default: null},
    /** Kennzeichen dieser Server-Antwort: taucht es erneut auf, stammen die Daten aus dem Browser-Verlauf */
    loadToken: {type: [String, null], default: null},
})

const {t} = useI18n()

/** Entwurf der gewählten Kategorie; Änderungen wirken erst mit „Speichern“ */
const draft = ref(null)
/** ID der gewählten Kategorie oder 'new' */
const selectedKey = ref(null)
const selectedSubUid = ref(null)
const fingerprint = ref('')
const processing = ref(false)
const serverErrors = ref({})
const applyDefaults = ref(false)
const purgeRemoved = ref(false)
const pickerOpen = ref(false)
const showCopyModal = ref(false)
const showDeleteCategory = ref(false)
const subCategoryToRemove = ref(null)
const pendingSelection = ref(null)
const subNameInput = ref(null)

const propertyList = computed(() => props.properties ?? [])
const catalog = computed(() => new Map(propertyList.value.map((property) => [property.id, property])))
const countMap = computed(() => buildValueCountMap(props.valueCounts))

const isNew = computed(() => selectedKey.value === 'new')
const original = computed(() => isNew.value
    ? null
    : props.categories.find((category) => category.id === selectedKey.value) ?? null)
const selectedSub = computed(() => draft.value?.subcategories.find((sub) => sub.uid === selectedSubUid.value) ?? null)
const dirty = computed(() => !!draft.value && (isNew.value || draftFingerprint(draft.value) !== fingerprint.value))
const problems = computed(() => draft.value ? draftProblems(draft.value) : [])
const impact = computed(() => draft.value
    ? computeImpact(original.value, draft.value, countMap.value, catalog.value, {applyDefaults: applyDefaults.value})
    : {items: [], removedWithValues: 0, canApplyDefaults: false})
const hasArticles = computed(() => (original.value?.articles_count ?? 0) > 0)

const subArticles = (sub) => original.value?.subcategories?.find((serverSub) => serverSub.id === sub.id)?.articles_count ?? 0

/** Anzahl der Kategorien und Unterkategorien je Eigenschaft (gespeicherter Stand) */
const usage = computed(() => {
    const counts = {}
    const count = (properties) => {
        for (const property of properties ?? []) {
            counts[property.id] = (counts[property.id] ?? 0) + 1
        }
    }
    for (const category of props.categories) {
        count(category.properties)
        for (const sub of category.subcategories ?? []) {
            count(sub.properties)
        }
    }
    return counts
})

const promotable = computed(() => draft.value
    ? promotionCandidates(draft.value).map((id) => catalog.value.get(id)).filter(Boolean)
    : [])

/** Beim Hinzufügen zur Kategorie: Eigenschaften, die dabei aus Unterkategorien hochwandern */
const categoryPickerNotes = computed(() => {
    const notes = {}
    for (const sub of draft.value?.subcategories ?? []) {
        for (const property of sub.properties) {
            notes[property.id] = (notes[property.id] ?? 0) + 1
        }
    }
    return Object.fromEntries(Object.entries(notes).map(([id, count]) => [
        id,
        t('Moves up from {count} sub-categories', {count}, count),
    ]))
})

const subPickerBlocked = computed(() => Object.fromEntries((draft.value?.properties ?? []).map((property) => [
    property.id,
    t('Already comes from “{name}”', {name: draft.value.name || t('New category')}),
])))

const siblingPropertyIds = computed(() => (draft.value?.subcategories ?? [])
    .filter((sub) => sub.uid !== selectedSubUid.value)
    .flatMap((sub) => sub.properties.map((property) => property.id)))

/** Quellen für „Eigenschaften übernehmen“: alle gespeicherten Kategorien und Unterkategorien mit Eigenschaften */
const copySources = computed(() => {
    const sources = []
    for (const category of props.categories) {
        if ((category.properties ?? []).length > 0 && !(category.id === selectedKey.value && !selectedSub.value)) {
            sources.push({
                key: 'category-' + category.id,
                label: category.name,
                assignments: [...category.properties].map(toDraftProperty),
            })
        }
        for (const sub of category.subcategories ?? []) {
            if ((sub.properties ?? []).length > 0 && sub.id !== selectedSub.value?.id) {
                sources.push({
                    key: 'sub-' + sub.id,
                    label: category.name + ' › ' + sub.name,
                    assignments: [...sub.properties].map(toDraftProperty),
                })
            }
        }
    }
    return sources
})

const copyUnavailableIds = computed(() => {
    const ids = (draft.value?.properties ?? []).map((property) => property.id)
    return selectedSub.value
        ? [...ids, ...selectedSub.value.properties.map((property) => property.id)]
        : ids
})

const resetTransient = () => {
    pickerOpen.value = false
    showCopyModal.value = false
    serverErrors.value = {}
    applyDefaults.value = false
    purgeRemoved.value = false
}

/** Lädt eine gespeicherte Kategorie als Entwurf; wählt optional eine Unterkategorie (per ID oder Name) */
const loadCategory = (categoryId, {subId = null, subName = null} = {}) => {
    const category = props.categories.find((entry) => entry.id === categoryId)
    resetTransient()
    if (!category) {
        draft.value = null
        selectedKey.value = null
        selectedSubUid.value = null
        fingerprint.value = ''
        return
    }
    draft.value = toDraft(category)
    selectedKey.value = category.id
    fingerprint.value = draftFingerprint(draft.value)
    const sub = draft.value.subcategories.find((entry) => (subId && entry.id === subId)
        || (!subId && subName && entry.name === subName))
    selectedSubUid.value = sub?.uid ?? null
    syncUrl()
}

/** Adresse an die Auswahl anpassen, damit ein Neuladen dieselbe (Unter-)Kategorie zeigt */
const syncUrl = () => {
    if (isNew.value || !selectedKey.value) {
        return
    }
    try {
        const target = new URL(route('inventory-management.settings.category', {
            category: selectedKey.value,
            ...(selectedSub.value?.id ? {sub: selectedSub.value.id} : {}),
        }))
        const url = target.pathname + target.search
        if (url !== window.location.pathname + window.location.search) {
            router.replace({url, preserveState: true, preserveScroll: true})
        }
    } catch (error) {
        // Die Adresse ist nur Komfort; die Auswahl funktioniert auch ohne sie
    }
}

const editorRef = ref(null)

/** Auf schmalen Bildschirmen steht der Editor unter dem Baum: nach einer Auswahl dorthin blättern */
const revealEditor = () => {
    if (typeof window === 'undefined' || !window.matchMedia('(max-width: 1023px)').matches) {
        return false
    }
    nextTick(() => editorRef.value?.scrollIntoView({block: 'start', behavior: 'smooth'}))
    return true
}

const applySelection = ({categoryKey, subUid = null, subId = null}) => {
    if (categoryKey === selectedKey.value) {
        selectedSubUid.value = subUid ?? draft.value?.subcategories.find((sub) => subId && sub.id === subId)?.uid ?? null
    } else {
        loadCategory(categoryKey, {subId})
    }
    revealEditor()
}

const onTreeSelect = (selection) => {
    if (selection.categoryKey !== selectedKey.value && dirty.value) {
        pendingSelection.value = selection
        return
    }
    applySelection(selection)
}

const confirmPendingSelection = () => {
    const selection = pendingSelection.value
    pendingSelection.value = null
    if (!selection) {
        return
    }
    if (selection.categoryKey === 'new') {
        beginNewCategory()
    } else {
        applySelection(selection)
    }
}

const beginNewCategory = () => {
    resetTransient()
    draft.value = emptyDraft()
    selectedKey.value = 'new'
    selectedSubUid.value = null
    fingerprint.value = ''
    const preventScroll = revealEditor()
    nextTick(() => document.getElementById('category-name')?.focus({preventScroll}))
}

const startNewCategory = () => {
    if (isNew.value) {
        document.getElementById('category-name')?.focus()
        return
    }
    if (dirty.value) {
        pendingSelection.value = {categoryKey: 'new'}
        return
    }
    beginNewCategory()
}

const addSubCategory = () => {
    const sub = emptySubCategory()
    draft.value.subcategories.push(sub)
    selectedSubUid.value = sub.uid
    pickerOpen.value = false
    nextTick(() => subNameInput.value?.focus?.())
}

const askRemoveSubCategory = (sub) => {
    // Noch nicht gespeicherte Unterkategorien verschwinden ohne Nachfrage
    if (!sub.id) {
        removeSubCategory(sub)
        return
    }
    subCategoryToRemove.value = sub
}

const removeSubCategory = (sub) => {
    draft.value.subcategories = draft.value.subcategories.filter((entry) => entry.uid !== sub.uid)
    if (selectedSubUid.value === sub.uid) {
        selectedSubUid.value = null
    }
}

const confirmRemoveSubCategory = () => {
    if (subCategoryToRemove.value) {
        removeSubCategory(subCategoryToRemove.value)
    }
    subCategoryToRemove.value = null
}

/** Aus der Zeile einer Unterkategorie heraus gelten deren Einstellungen (Standardwert, Pflicht) */
const promote = (propertyId, fromSub = null) => promoteProperty(draft.value, propertyId, fromSub)

const addToCategory = (ids) => {
    for (const id of ids) {
        if (draft.value.properties.some((property) => property.id === id)) {
            continue
        }
        // Steht die Eigenschaft in Unterkategorien, wandert sie mit ihren Einstellungen hoch
        if (draft.value.subcategories.some((sub) => sub.properties.some((property) => property.id === id))) {
            promoteProperty(draft.value, id)
        } else if (catalog.value.has(id)) {
            draft.value.properties.push(newDraftProperty(catalog.value.get(id)))
        }
    }
    pickerOpen.value = false
}

const addToSubCategory = (ids) => {
    const sub = selectedSub.value
    if (!sub) {
        return
    }
    for (const id of ids) {
        const taken = sub.properties.some((property) => property.id === id)
            || draft.value.properties.some((property) => property.id === id)
        if (!taken && catalog.value.has(id)) {
            sub.properties.push(newDraftProperty(catalog.value.get(id)))
        }
    }
    pickerOpen.value = false
}

const copyAssignments = (assignments) => {
    const target = selectedSub.value ? selectedSub.value.properties : draft.value.properties
    for (const assignment of assignments) {
        if (copyUnavailableIds.value.includes(assignment.id) || !catalog.value.has(assignment.id)) {
            continue
        }
        if (!selectedSub.value && draft.value.subcategories.some((sub) => sub.properties.some((p) => p.id === assignment.id))) {
            promoteProperty(draft.value, assignment.id)
        } else {
            target.push({...assignment})
        }
    }
}

const discard = () => {
    // Neu oder inzwischen an anderer Stelle gelöscht: es gibt keinen gespeicherten Stand zum Zurückkehren
    if (isNew.value || !original.value) {
        loadCategory(props.categories[0]?.id ?? null)
        return
    }
    const subId = selectedSub.value?.id ?? null
    loadCategory(selectedKey.value, {subId})
}

const save = () => {
    if (!draft.value || problems.value.length > 0 || processing.value) {
        return
    }
    if (!isNew.value && !original.value) {
        serverErrors.value = {
            gone: t('This category was deleted elsewhere in the meantime. Discard your draft to continue.'),
        }
        return
    }
    const subId = selectedSub.value?.id ?? null
    const subName = selectedSub.value?.name?.trim() ?? null
    const payload = {
        ...draftPayload(draft.value),
        // Nur was die Leiste gerade anbietet: ein früher gesetzter Haken darf unsichtbar nichts auslösen
        purge_removed_properties: purgeRemoved.value && impact.value.removedWithValues > 0,
        apply_defaults_to_existing: applyDefaults.value && impact.value.canApplyDefaults,
        // Stand, auf dem der Entwurf beruht: weicht er ab, lehnt der Server ab, statt fremde Änderungen zu überschreiben
        ...(isNew.value ? {} : {version: original.value.updated_at ?? null}),
    }
    const options = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            processing.value = true
            serverErrors.value = {}
        },
        onError: (errors) => {
            // Bei einem veralteten Entwurf liefert die Antwort den aktuellen Stand mit: die Folgen-Anzeige
            // vergleicht ab jetzt dagegen, ein zweites Speichern überschreibt ihn bewusst
            serverErrors.value = errors.version
                ? {
                    version: errors.version + ' ' + t('The consequences below now compare your draft with the current state. Save again to overwrite it, or discard your draft to load it.'),
                }
                : errors
        },
        onFinish: () => {
            processing.value = false
        },
    }

    if (isNew.value) {
        router.post(route('inventory-management.settings.categories.create'), payload, {
            ...options,
            onSuccess: () => nextTick(() => loadCategory(usePage().props.selectedCategoryId ?? props.categories.at(-1)?.id ?? null, {subName})),
        })
        return
    }

    const categoryId = selectedKey.value
    router.patch(route('inventory-management.settings.categories.update', {inventoryCategory: categoryId}), payload, {
        ...options,
        onSuccess: () => nextTick(() => loadCategory(categoryId, {subId, subName})),
    })
}

const duplicateCategory = () => {
    if (dirty.value || isNew.value) {
        return
    }
    router.post(route('inventory-management.settings.categories.duplicate', {inventoryCategory: selectedKey.value}), {}, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            processing.value = true
        },
        onSuccess: () => nextTick(() => loadCategory(usePage().props.selectedCategoryId ?? selectedKey.value)),
        onFinish: () => {
            processing.value = false
        },
    })
}

const deleteCategory = () => {
    const categoryId = selectedKey.value
    showDeleteCategory.value = false
    router.delete(route('inventory-management.settings.categories.delete', categoryId), {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            processing.value = true
        },
        onFinish: () => {
            processing.value = false
        },
        // Bei einer Ablehnung (z. B. Artikel im Papierkorb) bleibt die Kategorie bestehen und gewählt
        onSuccess: () => nextTick(() => {
            if (!props.categories.some((category) => category.id === categoryId)) {
                loadCategory(props.categories[0]?.id ?? null)
            }
        }),
    })
}

// Auswahl einer Unterkategorie schließt die offene Suche und hält die Adresse aktuell
watch(selectedSubUid, () => {
    pickerOpen.value = false
    syncUrl()
})

const focusPickerTrigger = () => document.querySelector('[data-picker-trigger]')?.focus()

// Schließt die Suche per Tastatur, verschwindet das fokussierte Element: Fokus zurück auf „Eigenschaft hinzufügen“
watch(pickerOpen, (open) => {
    if (open) {
        return
    }
    nextTick(() => {
        if (!document.activeElement || document.activeElement === document.body) {
            focusPickerTrigger()
        }
    })
})

// Frische Daten vom Server (z. B. nach „Zurück“ im Browser): ein unveränderter Entwurf folgt dem neuen Stand.
// Ein geänderter Entwurf bleibt stehen; die Folgen-Anzeige und die Prüfung beim Speichern greifen dann.
watch(() => props.categories, () => {
    if (processing.value || isNew.value || !draft.value || dirty.value) {
        return
    }
    const fresh = original.value
    if (!fresh) {
        loadCategory(props.categories[0]?.id ?? null)
    } else if (draftFingerprint(toDraft(fresh)) !== fingerprint.value) {
        loadCategory(fresh.id, {subId: selectedSub.value?.id ?? null})
    }
})

watch(() => props.loadToken, (token) => seenBefore(token))

// Ungespeicherte Änderungen: Wechsel auf eine andere Seite nur nach Rückfrage
let stopNavigationGuard = null
const warnBeforeUnload = (event) => {
    if (dirty.value) {
        event.preventDefault()
        event.returnValue = ''
    }
}

onMounted(() => {
    // Die Adresse folgt der Auswahl (syncUrl), die Props aus dem Browser-Verlauf nicht: die Adresse gewinnt
    const categoryFromUrl = idFromSearch(window.location.search, 'category')
    const wantedCategoryId = categoryFromUrl ?? props.selectedCategoryId
    const wantedSubId = categoryFromUrl ? idFromSearch(window.location.search, 'sub') : props.selectedSubCategoryId
    const initial = props.categories.find((category) => category.id === wantedCategoryId)
        ?? props.categories[0]
        ?? null
    if (initial) {
        loadCategory(initial.id, {subId: initial.id === wantedCategoryId ? wantedSubId : null})
    }

    // Aus dem Verlauf wiederhergestellt („Zurück“): die Daten können veraltet sein, also neu laden
    if (seenBefore(props.loadToken)) {
        router.reload({only: ['categories', 'properties', 'valueCounts', 'loadToken']})
    }

    stopNavigationGuard = router.on('before', (event) => {
        if (dirty.value && event.detail.visit.method === 'get' && !window.confirm(t('You have unsaved changes'))) {
            event.preventDefault()
        }
    })
    window.addEventListener('beforeunload', warnBeforeUnload)
})

onBeforeUnmount(() => {
    stopNavigationGuard?.()
    window.removeEventListener('beforeunload', warnBeforeUnload)
})
</script>
