<template>
    <ArtworkBaseModal
        :title="property ? 'Edit article property' : 'Add article property'"
        modal-size="sm:max-w-2xl"
        @close="$emit('close')"
    >
        <form id="articlePropertyForm" class="space-y-7" @submit.prevent="addEditProperty">
            <section class="grid grid-cols-1 gap-4">
                <BaseInput
                    id="property-name"
                    v-model="propertyForm.name"
                    label="Name"
                    required
                    :error="propertyForm.errors.name"
                />

                <div>
                    <BaseTextarea
                        id="property-tooltip-text"
                        v-model="propertyForm.tooltip_text"
                        label="Tooltip text"
                        maxlength="255"
                        :error="propertyForm.errors.tooltip_text"
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('Shown as a hint next to the field in the article form.') }}
                    </p>
                </div>

                <div v-if="!isSpecialProperty">
                    <ArtworkBaseListbox
                        v-model="selectedType"
                        :items="types"
                        by="type"
                        option-key="type"
                        option-label="name"
                        use-translations
                        label="Select a data type"
                        :disabled="typeLocked"
                    />
                    <p v-if="typeLocked" class="mt-1 flex items-start gap-1.5 text-xs text-text-subtle" data-type-locked>
                        <PropertyIcon name="IconLock" class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                        {{ $t('Articles already have values for this property, so the type is fixed. For another type, create a new property.') }}
                    </p>
                    <p v-if="propertyForm.errors.type" class="mt-1 text-xs text-danger">{{ propertyForm.errors.type }}</p>
                </div>
            </section>

            <section v-if="currentType === 'selection'">
                <h3 class="text-sm font-medium text-text">{{ $t('Selection values') }}</h3>
                <p class="mt-0.5 text-xs text-text-subtle">
                    {{ $t('The order here is the order in the selection list. A renamed value is renamed on the articles as well.') }}
                </p>

                <draggable
                    v-model="selectRows"
                    item-key="key"
                    handle=".value-handle"
                    ghost-class="opacity-50"
                    tag="ul"
                    class="mt-3 space-y-2"
                >
                    <template #item="{ element: row, index }">
                        <li class="flex items-center gap-2" :data-select-row="index">
                            <span
                                class="value-handle inline-flex cursor-grab rounded p-1 text-text-subtle hover:bg-surface-sunken active:cursor-grabbing"
                                v-tooltip.top="{ value: $t('Drag to reorder'), class: 'aw-tooltip' }"
                            >
                                <PropertyIcon name="IconGripVertical" class="size-4" aria-hidden="true" />
                            </span>
                            <div class="min-w-0 flex-1" @keydown.enter.prevent="continueAfter(index, $event)">
                                <BaseInput
                                    :id="selectInputId(row)"
                                    v-model="row.value"
                                    :label="$t('Value {index}', {index: index + 1})"
                                    :show-label="false"
                                    :placeholder="$t('Value {index}', {index: index + 1})"
                                    :error="isDuplicate(row, duplicates) ? $t('This value occurs more than once.') : ''"
                                    maxlength="255"
                                    without-translation
                                    is-small
                                />
                            </div>
                            <PropertyValuePriceInput
                                v-if="pricingEnabled"
                                :id="'property-select-price-' + row.key"
                                :model-value="row.price ?? emptyPrice()"
                                :label="$t('Rental price')"
                                class="shrink-0"
                                @update:model-value="(price) => row.price = price"
                            />
                            <span
                                v-if="rowUsage(row) > 0"
                                class="shrink-0 text-xs tabular-nums text-text-subtle"
                                v-tooltip.top="{ value: $t('Articles that carry this value'), class: 'aw-tooltip' }"
                            >
                                {{ $t('{count} articles', {count: rowUsage(row)}, rowUsage(row)) }}
                            </span>
                            <button
                                type="button"
                                class="shrink-0 rounded p-1.5 text-text-subtle hover:bg-danger-surface hover:text-danger"
                                :aria-label="$t('Remove “{name}”', {name: row.value || $t('Value {index}', {index: index + 1})})"
                                v-tooltip.top="{ value: $t('Remove'), class: 'aw-tooltip' }"
                                @click="removeSelectValue(row)"
                            >
                                <PropertyIcon name="IconX" class="size-4" aria-hidden="true" />
                            </button>
                        </li>
                    </template>
                </draggable>

                <p v-if="pricingEnabled" class="mt-2 text-xs text-text-subtle">
                    {{ $t('Rental price per answer: a fixed amount or a percentage, positive or negative. Amounts of all properties are added up, percentages apply to that sum. Leave empty for no price.') }}
                </p>

                <div class="mt-2 flex items-center justify-between gap-3">
                    <p v-if="propertyForm.errors.select_values" class="text-xs text-danger">
                        {{ propertyForm.errors.select_values }}
                    </p>
                    <BaseUIButton
                        variant="ghost"
                        size="sm"
                        icon="IconCirclePlus"
                        label="Add value"
                        class="ml-auto shrink-0"
                        @click="addSelectValue"
                    />
                </div>

                <ul
                    v-if="renames.length > 0"
                    class="mt-3 space-y-1 rounded-md border border-accent-200 bg-accent-50 px-3 py-2 text-xs text-text"
                    data-rename-notice
                >
                    <li v-for="rename in renames" :key="rename.from">
                        {{ $t('“{from}” becomes “{to}”.', {from: rename.from, to: rename.to}) }}
                        <template v-if="rename.articles > 0">
                            {{ $t('{count} articles are updated.', {count: rename.articles}, rename.articles) }}
                        </template>
                    </li>
                </ul>

                <ul
                    v-if="removedInUse.length > 0"
                    class="mt-3 space-y-1 rounded-md border border-warning-border bg-warning-surface px-3 py-2 text-xs text-text"
                    data-removed-notice
                >
                    <li v-for="removed in removedInUse" :key="removed.value">
                        {{ $t('“{value}” is still used by {count} articles. They keep the value, but it can no longer be selected.', {value: removed.value, count: removed.articles}, removed.articles) }}
                    </li>
                </ul>

                <!-- Werte, die Artikel tragen, die aber nicht (mehr) zur Auswahl stehen -->
                <div v-if="unlisted.length > 0" class="mt-3 rounded-md border border-border-subtle px-3 py-2" data-unlisted-values>
                    <p class="text-xs font-medium text-text">{{ $t('Values on articles that are not in the list') }}</p>
                    <p class="mt-0.5 text-xs text-text-subtle">
                        {{ $t('They stay on the articles but cannot be selected. Click a value to add it to the list.') }}
                    </p>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        <button
                            v-for="entry in unlisted"
                            :key="entry.value"
                            type="button"
                            class="inline-flex max-w-full items-center gap-1 rounded-full border border-border px-2 py-0.5 text-xs text-text hover:border-accent-200 hover:bg-accent-50 hover:text-accent-700"
                            v-tooltip.top="{ value: $t('Add to the list'), class: 'aw-tooltip' }"
                            @click="adoptValue(entry.value)"
                        >
                            <PropertyIcon name="IconPlus" class="size-3 shrink-0" aria-hidden="true" />
                            <span class="truncate">{{ entry.value }}</span>
                            <span class="shrink-0 tabular-nums text-text-subtle">{{ entry.articles }}</span>
                        </button>
                    </div>
                </div>
            </section>

            <section v-if="pricingEnabled && currentType === 'checkbox'" data-checkbox-price>
                <PropertyValuePriceInput
                    id="property-checkbox-price"
                    v-model="checkboxPrice"
                    :label="$t('Rental price when checked')"
                />
                <p class="mt-1 text-xs text-text-subtle">
                    {{ $t('A fixed amount or a percentage, positive or negative. Leave empty for no price.') }}
                </p>
            </section>

            <section v-for="group in flagGroups" :key="group.title">
                <h3 class="text-sm font-medium text-text">{{ $t(group.title) }}</h3>
                <div class="mt-3 grid grid-cols-1 gap-x-6 gap-y-3 md:grid-cols-2">
                    <BaseCheckbox
                        v-for="flag in group.flags"
                        :id="'property-' + flag.field"
                        :key="flag.field"
                        :model-value="flagAvailable(flag.field, currentType) && propertyForm[flag.field]"
                        :label="$t(flag.label)"
                        :description="$t(flagAvailable(flag.field, currentType) ? flag.hint : 'Files cannot be filtered.')"
                        :disabled="!flagAvailable(flag.field, currentType)"
                        @update:model-value="(checked) => setFlag(flag.field, checked)"
                    />
                </div>
                <p
                    v-if="group.flags.some((flag) => flag.field === 'individual_value') && propertyForm.errors.individual_value"
                    class="mt-2 text-xs text-danger"
                >
                    {{ propertyForm.errors.individual_value }}
                </p>
            </section>

            <section v-if="withAssignments" data-create-assignments>
                <h3 class="text-sm font-medium text-text">{{ $t('Use in categories') }}</h3>
                <p class="mt-0.5 text-xs text-text-subtle">
                    {{ $t('A property of a category applies to all of its sub-categories. Existing articles there get an empty field.') }}
                </p>
                <PropertyAssignmentTree
                    v-model:category-ids="propertyForm.category_ids"
                    v-model:sub-category-ids="propertyForm.sub_category_ids"
                    class="mt-3"
                    :tree="categoryTree"
                    id-prefix="new-property"
                    max-height-class="max-h-64"
                />
                <p v-if="categoryTree.length > 0 && !hasAssignments" class="mt-2 text-xs text-warning">
                    {{ $t('Without a category the property has no effect yet. You can also assign it later.') }}
                </p>
            </section>
        </form>

        <template #footer>
            <span v-if="blocking" class="mr-auto text-xs text-text-subtle" aria-live="polite" data-blocking-reason>{{ $t(blocking) }}</span>
            <span v-else-if="otherError" class="mr-auto text-xs text-danger" role="alert" data-other-error>{{ otherError }}</span>
            <BaseUIButton
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="propertyForm.processing"
                @click="$emit('close')"
            />
            <BaseUIButton
                type="submit"
                form="articlePropertyForm"
                :label="property ? 'Update' : 'Create'"
                variant="primary"
                icon="IconDeviceFloppy"
                :processing="propertyForm.processing"
                :disabled="propertyForm.processing || blocking !== null"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed, nextTick, ref, watch} from 'vue'
import {useForm, usePage} from '@inertiajs/vue3'
import draggable from 'vuedraggable'
import PropertyValuePriceInput from '@/Pages/InventorySetting/Components/PropertyValuePriceInput.vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseTextarea from '@/Artwork/Inputs/BaseTextarea.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import PropertyAssignmentTree from '@/Pages/InventorySetting/Components/Properties/PropertyAssignmentTree.vue'
import {propertyTypeLabel} from '@/Pages/InventorySetting/Components/Categories/propertyTypes.js'
import {PROPERTY_FLAGS} from '@/Pages/InventorySetting/Components/Properties/propertyList.js'
import {
    blockingReason,
    duplicateValues,
    emptyPrice,
    flagAvailable,
    isDuplicate,
    removedValues,
    renamesWithUsage,
    selectRenames,
    selectRow,
    selectValues,
    storedPrice,
    toSelectRows,
    unlistedValues,
    valuePrices,
} from '@/Pages/InventorySetting/Components/Properties/propertyForm.js'

defineOptions({name: 'AddEditArticlePropertyModal'})

const props = defineProps({
    property: {
        type: Object,
        required: false,
        default: null,
    },
    /** Vorbelegter Name beim Anlegen, z. B. aus der Suche im Kategorien-Editor */
    initialName: {
        type: String,
        default: '',
    },
    /** Beim Anlegen gleich Kategorien wählen (Eigenschaften-Seite) */
    withAssignments: {
        type: Boolean,
        default: false,
    },
    /** [{id, name, subcategories: [{id, name}]}], nur mit withAssignments */
    categoryTree: {
        type: Array,
        default: () => [],
    },
    /** Es gibt schon Werte für die Eigenschaft: der Typ bleibt fest */
    typeLocked: {
        type: Boolean,
        default: false,
    },
    /** Auswahlwert → Anzahl der Artikel, die ihn tragen */
    valueUsage: {
        type: [Object, Array],
        default: () => ({}),
    },
})

const emit = defineEmits(['close', 'saved'])

const types = [
    {name: 'Text', type: 'text'},
    {name: 'Number', type: 'number'},
    {name: 'Date', type: 'date'},
    {name: 'Year', type: 'year'},
    {name: 'Time', type: 'time'},
    {name: 'Datetime', type: 'datetime-local'},
    {name: 'Checkbox', type: 'checkbox'},
    {name: 'Selection', type: 'selection'},
    {name: 'File', type: 'file'},
]

/** Die Schalter nach dem Ort gruppiert, an dem sie wirken. Texte kommen aus PROPERTY_FLAGS. */
const shopEnabled = computed(() => Boolean(usePage().props.inventoryShopEnabled))
const flagGroups = computed(() => [
    {title: 'Article form', fields: ['is_required']},
    {title: 'Overview and filter', fields: ['is_filterable', 'show_in_list']},
    {title: 'Detailed articles', fields: ['across_articles', 'individual_value']},
    // Die Außensicht gibt es nur mit eingeschaltetem Shop
    ...(shopEnabled.value ? [{title: 'Public shop', fields: ['show_in_shop', 'shop_quick_filter']}] : []),
].map((group) => ({
    title: group.title,
    flags: group.fields.map((field) => PROPERTY_FLAGS.find((flag) => flag.field === field)),
})))

/** Ein Wert gilt entweder für alle Einzelstücke oder je Einzelstück: beides zugleich geht nicht */
const EXCLUSIVE = {across_articles: 'individual_value', individual_value: 'across_articles'}

// Raum und Hersteller sind Sondereigenschaften: ihr Typ ist fest
const isSpecialProperty = computed(() => props.property?.type === 'room' || props.property?.type === 'manufacturer')

const selectedType = ref(props.property
    ? (types.find(type => type.type === props.property.type)
        || {type: props.property.type, name: propertyTypeLabel(props.property.type) ?? props.property.type})
    : types[0])

const currentType = computed(() => (isSpecialProperty.value ? props.property.type : selectedType.value?.type))

// Der Altbestand kennt leere Einträge in der Liste (null): sie sind keine Werte
const originalSelectValues = (Array.isArray(props.property?.select_values) ? props.property.select_values : [])
    .filter((value) => value !== null && String(value).trim() !== '')
    .map(String)
const selectRows = ref(toSelectRows(originalSelectValues))

const propertyForm = useForm({
    id: props.property?.id ?? null,
    name: props.property?.name ?? props.initialName ?? '',
    tooltip_text: props.property?.tooltip_text ?? '',
    type: props.property?.type ?? types[0].type,
    is_filterable: Boolean(props.property?.is_filterable),
    show_in_list: Boolean(props.property?.show_in_list),
    show_in_shop: Boolean(props.property?.show_in_shop),
    shop_quick_filter: Boolean(props.property?.shop_quick_filter),
    is_required: Boolean(props.property?.is_required),
    across_articles: Boolean(props.property?.across_articles),
    individual_value: Boolean(props.property?.individual_value),
    select_values: [],
    select_value_renames: [],
    value_prices: [],
    category_ids: [],
    sub_category_ids: [],
})

/**
 * Verleihpreise je Antwort. Der Preis hängt an der Zeile der Werteliste und wandert beim Sortieren,
 * Umbenennen und Entfernen mit; erst beim Speichern entsteht die Liste { value, type, amount }.
 */
const pricingEnabled = computed(() => usePage().props.inventoryPricing?.enabled ?? false)
const storedPrices = Array.isArray(props.property?.value_prices) ? props.property.value_prices : []
selectRows.value.forEach((row) => {
    row.price = storedPrice(storedPrices, row.original)
})
const checkboxPrice = ref(props.property?.type === 'checkbox' && storedPrices[0]
    ? {type: storedPrices[0].type, amount: storedPrices[0].amount}
    : emptyPrice())

const selectInputId = (row) => 'property-select-value-' + row.key

const focusSelectValue = (row) => nextTick(() => document.getElementById(selectInputId(row))?.focus())

/** Die neue Zeile bekommt den Cursor: so lassen sich mehrere Werte hintereinander eintippen */
const addSelectValue = () => {
    const row = selectRow()
    selectRows.value.push(row)
    focusSelectValue(row)
}

/** Enter in einem Wert springt in die nächste Zeile und legt am Ende eine neue an, statt zu speichern */
const continueAfter = (index, event) => {
    // Enter bestätigt bei Eingabemethoden mit Vorschlagsliste nur das Wort
    if (event?.isComposing) {
        return
    }
    const next = selectRows.value[index + 1]
    if (next) {
        focusSelectValue(next)
    } else if (String(selectRows.value[index]?.value ?? '').trim() !== '') {
        addSelectValue()
    }
}

// Eine Auswahl ohne Zeile wirkt leer: beim Wechsel auf den Typ steht die erste Zeile schon da
watch(currentType, (type) => {
    if (type === 'selection' && selectRows.value.length === 0) {
        selectRows.value.push(selectRow())
    }
})

const removeSelectValue = (row) => {
    const index = selectRows.value.findIndex((entry) => entry.key === row.key)
    selectRows.value = selectRows.value.filter((entry) => entry.key !== row.key)
    // Der Knopf verschwindet mit seiner Zeile: der Cursor geht in die Nachbarzeile statt verloren
    const neighbour = selectRows.value[index] ?? selectRows.value[index - 1]
    if (neighbour) {
        focusSelectValue(neighbour)
    }
}

const usageOf = (value) => Number(props.valueUsage?.[value] ?? 0)

/** Eine gespeicherte Zeile zählt mit ihrem gespeicherten Wert, eine neue mit dem, was gerade in ihr steht */
const rowUsage = (row) => usageOf(row.original ?? String(row.value ?? '').trim())

const duplicates = computed(() => duplicateValues(selectRows.value))
const renames = computed(() => renamesWithUsage(selectRows.value, props.valueUsage))
const removedInUse = computed(() => removedValues(selectRows.value, originalSelectValues, props.valueUsage)
    .filter((removed) => removed.articles > 0))

const unlisted = computed(() => unlistedValues(selectRows.value, originalSelectValues, props.valueUsage))

/** Nimmt einen Wert, den Artikel schon tragen, in die Auswahlliste auf */
const adoptValue = (value) => {
    const row = selectRow(value)
    selectRows.value = [...selectRows.value.filter((entry) => String(entry.value).trim() !== ''), row]
    focusSelectValue(row)
}

const setFlag = (field, checked) => {
    propertyForm[field] = checked
    if (checked && EXCLUSIVE[field]) {
        propertyForm[EXCLUSIVE[field]] = false
    }
}

// Fehler des Servers, die an keinem Feld stehen (etwa zu einzelnen Auswahlwerten oder Kategorien):
// ohne diese Zeile sähe ein abgelehntes Speichern aus, als wäre nichts passiert
const FIELD_ERRORS = ['name', 'tooltip_text', 'type', 'select_values', 'individual_value']
const otherError = computed(() => Object.entries(propertyForm.errors)
    .find(([field]) => !FIELD_ERRORS.includes(field))?.[1] ?? null)

const hasAssignments = computed(() => propertyForm.category_ids.length > 0 || propertyForm.sub_category_ids.length > 0)

/** Was dem Speichern im Weg steht (Übersetzungsschlüssel) oder null */
const blocking = computed(() => blockingReason({
    name: propertyForm.name,
    type: currentType.value,
    rows: selectRows.value,
}))

function addEditProperty() {
    if (blocking.value !== null || propertyForm.processing) {
        return
    }

    const isSelection = currentType.value === 'selection'

    propertyForm.type = currentType.value
    propertyForm.select_values = isSelection ? selectValues(selectRows.value) : []
    propertyForm.select_value_renames = isSelection && props.property ? selectRenames(selectRows.value) : []
    if (!flagAvailable('is_filterable', currentType.value)) {
        propertyForm.is_filterable = false
    }
    // Bei abgeschalteter Preisermittlung gehen keine Preise mit: der Server lässt die gespeicherten stehen
    // und zieht sie bei umbenannten Antworten selbst nach
    propertyForm.transform((data) => {
        if (pricingEnabled.value) {
            return {...data, value_prices: valuePrices(currentType.value, selectRows.value, checkboxPrice.value)}
        }
        const {value_prices: ignored, ...rest} = data
        return rest
    })

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            emit('saved', propertyForm.name)
            emit('close')
        },
    }

    if (props.property) {
        propertyForm.patch(route('inventory-management.settings.properties.update', {inventoryArticleProperty: props.property.id}), options)
    } else {
        propertyForm.post(route('inventory-management.settings.properties.create'), options)
    }
}
</script>
