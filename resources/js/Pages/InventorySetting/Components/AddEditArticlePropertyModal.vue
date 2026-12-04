<template>
    <ArtworkBaseModal
        :title="property ? 'Edit article property' : 'Add article property'"
        modal-size="sm:max-w-2xl"
        @close="$emit('close')"
    >
        <form id="articlePropertyForm" @submit.prevent="addEditProperty">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                <div class="col-span-full">
                    <BaseInput
                        id="property-name"
                        v-model="propertyForm.name"
                        label="Name"
                        required
                        :error="propertyForm.errors.name"
                    />
                </div>

                <div class="col-span-full">
                    <BaseTextarea
                        id="property-tooltip-text"
                        v-model="propertyForm.tooltip_text"
                        label="Tooltip text"
                    />
                </div>

                <div v-if="!isSpecialProperty" class="col-span-full">
                    <ArtworkBaseListbox
                        v-model="selectedType"
                        :items="types"
                        by="type"
                        option-key="type"
                        option-label="name"
                        use-translations
                        label="Select a data type"
                    />
                </div>

                <div v-if="selectedType?.type === 'selection'" class="col-span-full space-y-2">
                    <div
                        v-for="(value, index) in propertyForm.select_values"
                        :key="index"
                        class="flex items-end gap-2"
                    >
                        <BaseInput
                            :id="'property-select-value-' + index"
                            v-model="propertyForm.select_values[index]"
                            :label="$t('Selection value {index}', {index: index + 1})"
                            without-translation
                        />
                        <PropertyValuePriceInput
                            v-if="pricingEnabled"
                            :id="'property-select-price-' + index"
                            v-model="selectionPrices[index]"
                            class="shrink-0"
                        />
                        <BaseUIButton
                            variant="ghost"
                            size="sm"
                            icon="IconX"
                            label="Remove"
                            class="shrink-0"
                            @click="removeSelectValue(index)"
                        />
                    </div>

                    <div class="flex items-center justify-between gap-4">
                        <p v-if="pricingEnabled" class="text-xs text-text-subtle">
                            {{ $t('Rental price per answer: a fixed amount or a percentage, positive or negative. Amounts of all properties are added up, percentages apply to that sum. Leave empty for no price.') }}
                        </p>
                        <BaseUIButton
                            variant="ghost"
                            size="sm"
                            icon="IconCirclePlus"
                            label="Selection Add value"
                            class="ml-auto shrink-0"
                            @click="addSelectValue"
                        />
                    </div>
                </div>

                <div v-if="pricingEnabled && selectedType?.type === 'checkbox'" class="col-span-full">
                    <PropertyValuePriceInput
                        id="property-checkbox-price"
                        v-model="checkboxPrice"
                        :label="$t('Rental price when checked')"
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('A fixed amount or a percentage, positive or negative. Leave empty for no price.') }}
                    </p>
                </div>

                <div
                    v-for="option in checkboxOptions"
                    :key="option.field"
                    class="col-span-2 flex items-center gap-2"
                >
                    <BaseCheckbox
                        :id="'property-' + option.field"
                        v-model="propertyForm[option.field]"
                        :label="$t(option.label)"
                    />
                    <ToolTipComponent
                        icon="IconInfoCircle"
                        icon-size="size-4"
                        :tooltip-text="$t(option.tooltip)"
                        direction="right"
                    />
                </div>
            </div>
        </form>

        <template #footer>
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
                :disabled="propertyForm.processing || checkIfPropertyHasValues"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed, ref} from 'vue'
import {useForm, usePage} from '@inertiajs/vue3'
import PropertyValuePriceInput from '@/Pages/InventorySetting/Components/PropertyValuePriceInput.vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseTextarea from '@/Artwork/Inputs/BaseTextarea.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import ToolTipComponent from '@/Components/ToolTips/ToolTipComponent.vue'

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

const checkboxOptions = [
    {field: 'is_filterable', label: 'Filterable', tooltip: 'Should it be possible to filter by this property?'},
    {field: 'show_in_list', label: 'Show in article overview', tooltip: 'Should this property be shown in the article overview?'},
    {field: 'show_in_shop', label: 'Show in the public shop', tooltip: 'Should this property be visible to customers on the article page of the public shop? Internal information should stay switched off.'},
    {field: 'shop_quick_filter', label: 'Quick filter in the public shop', tooltip: 'Shows the answers of this selection as buttons directly above the articles of the shop, for example the clothing size. It needs "Filterable" and "Show in the public shop".'},
    {field: 'is_required', label: 'Value required', tooltip: 'Does this value have to be provided when creating an article?'},
    {
        field: 'across_articles',
        label: 'across all articles',
        tooltip: 'Only relevant for single inventory capable articles. A property with this active will always be set for all articles and is made for properties that are the same for all articles.',
    },
    {
        field: 'individual_value',
        label: 'individual value',
        tooltip: 'If active, this property will not be duplicated when duplicating an article and individual values can not be edited with multiedit-functions. This is useful for properties like serial numbers that should be unique for each article.',
    },
]

// Raum und Hersteller sind Sondereigenschaften: ihr Typ ist fest
const isSpecialProperty = computed(() => props.property?.type === 'room' || props.property?.type === 'manufacturer')

const selectedType = ref(props.property
    ? (types.find(type => type.type === props.property.type) || {type: props.property.type, name: props.property.type})
    : types[0])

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
    select_values: Array.isArray(props.property?.select_values) ? [...props.property.select_values] : [],
    value_prices: [],
})

/**
 * Verleihpreise je Antwort. Die Preise laufen parallel zu select_values (gleicher Index) und werden
 * erst beim Speichern zur Liste { value, type, amount } zusammengesetzt.
 */
const pricingEnabled = computed(() => usePage().props.inventoryPricing?.enabled ?? false)
const emptyPrice = () => ({type: 'amount', amount: ''})
const storedPrices = Array.isArray(props.property?.value_prices) ? props.property.value_prices : []
const priceFor = (value) => {
    const stored = storedPrices.find((rule) => String(rule.value) === String(value))
    return stored ? {type: stored.type, amount: stored.amount} : emptyPrice()
}
const selectionPrices = ref(propertyForm.select_values.map(priceFor))
const checkboxPrice = ref(storedPrices[0] ? {type: storedPrices[0].type, amount: storedPrices[0].amount} : emptyPrice())

const addSelectValue = () => {
    propertyForm.select_values.push('')
    selectionPrices.value.push(emptyPrice())
}
const removeSelectValue = (index) => {
    propertyForm.select_values.splice(index, 1)
    selectionPrices.value.splice(index, 1)
}
const hasAmount = (price) => price && price.amount !== '' && price.amount !== null && !Number.isNaN(Number(price.amount))
const buildValuePrices = (type) => {
    if (type === 'checkbox') {
        return hasAmount(checkboxPrice.value)
            ? [{value: '1', type: checkboxPrice.value.type, amount: Number(checkboxPrice.value.amount)}]
            : []
    }
    if (type !== 'selection') {
        return []
    }
    return propertyForm.select_values
        .map((value, index) => ({value, price: selectionPrices.value[index]}))
        .filter(({value, price}) => String(value ?? '').trim() !== '' && hasAmount(price))
        .map(({value, price}) => ({value, type: price.type, amount: Number(price.amount)}))
}

function addEditProperty() {
    if (checkIfPropertyHasValues.value || propertyForm.processing) {
        return
    }

    propertyForm.type = isSpecialProperty.value ? props.property.type : selectedType.value?.type
    // Bei abgeschalteter Preisermittlung bleiben gespeicherte Preise unangetastet
    propertyForm.value_prices = pricingEnabled.value ? buildValuePrices(propertyForm.type) : storedPrices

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

const checkIfPropertyHasValues = computed(() => {
    if (String(propertyForm.name ?? '').trim() === '') {
        return true
    }

    // Sondereigenschaften brauchen nur einen Namen
    if (isSpecialProperty.value) {
        return false
    }

    // Auswahlfelder brauchen mindestens einen Wert
    return selectedType.value?.type === 'selection'
        && (propertyForm.select_values.length === 0 || propertyForm.select_values[0] === '')
})
</script>
