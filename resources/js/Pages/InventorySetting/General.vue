<template>
    <InventorySettingsHeader
        :title="$t('General')"
        :description="$t('Define global settings for inventory planning.')"
    >
        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.inventory.general"
            title="How does this area work?"
            :paragraphs="[
                'These settings control the global behavior of all inventory articles.',
                'Every change is saved immediately.',
            ]"
        />
        <div class="rounded-lg bg-surface border border-border-subtle w-full shadow-raised p-5">
            <div class="space-y-6">
                <div>
                    <BaseCheckbox
                        v-model="form.enabled"
                        :label="$t('Detailed articles always with quantity 1')"
                        :description="$t('If this setting is active, the quantity field for detailed articles of items marked as \'single inventory capable\' is hidden. Each detailed article then always has a quantity of 1 and the quantity cannot be adjusted. This is useful when the \'single inventory capable\' property is always used for items that are unique.')"
                        @change="save"
                    />
                </div>
            </div>
        </div>

        <div class="rounded-lg bg-surface border border-border-subtle w-full shadow-raised p-5 mt-4">
            <h3 class="font-lexend font-semibold text-text mb-4">
                {{ $t('Inventory number display') }}
            </h3>
            <div class="space-y-6">
                <div>
                    <BaseCheckbox
                        v-model="displayForm.inventory_show_inventory_number_as_name"
                        :label="$t('Show inventory number as name')"
                        :description="$t('If active, detailed articles display the inventory number instead of the name.')"
                        @change="saveDisplaySettings"
                    />
                </div>
                <div>
                    <BaseInput
                        id="inventory_number_prefix"
                        v-model="displayForm.inventory_number_prefix"
                        :label="$t('Inventory number prefix')"
                        :placeholder="$t('e.g. INV-')"
                        @change="saveDisplaySettings"
                    />
                    <p class="text-xs text-text-subtle mt-1">
                        {{ $t('A prefix displayed before all inventory numbers (e.g. INV-). Does not change stored data.') }}
                    </p>
                </div>
            </div>
        </div>

        <div class="rounded-lg bg-surface border border-border-subtle w-full shadow-raised p-5 mt-4">
            <h3 class="font-lexend font-semibold text-text mb-4">
                {{ $t('Article images') }}
            </h3>
            <div class="space-y-6">
                <div>
                    <BaseInput
                        id="inventory_article_image_max_size_mb"
                        v-model="imageSizeForm.inventory_article_image_max_size_mb"
                        type="number"
                        min="1"
                        max="50"
                        :label="$t('Maximum size per article image (MB)')"
                        @change="saveImageMaxSize"
                    />
                    <p class="text-xs text-text-subtle mt-1">
                        {{ $t('Images larger than this are rejected when uploading article images. Note: the server upload limits (e.g. nginx/PHP) must allow at least this size.') }}
                    </p>
                    <p v-if="imageSizeForm.errors.inventory_article_image_max_size_mb" class="text-xs text-danger mt-1">
                        {{ imageSizeForm.errors.inventory_article_image_max_size_mb }}
                    </p>
                </div>
                <div>
                    <BaseCheckbox
                        :model-value="keepOriginalForm.inventory_article_image_keep_original"
                        :label="$t('Keep original article images')"
                        :description="$t('Article images stay exactly as they were uploaded. If you switch this off, new images are reduced to a longest edge of {0} pixels and compressed after upload, and existing images are processed in the background with the next update. That saves a lot of storage, but cannot be undone: the original files are replaced.', [imageOptimization.max_dimension])"
                        @update:model-value="saveKeepOriginal($event)"
                    />
                </div>
                <ArticleImageOptimization
                    v-if="!keepOriginalForm.inventory_article_image_keep_original"
                    :initial-state="imageOptimization"
                />
            </div>
        </div>

        <div class="rounded-lg bg-surface border border-border-subtle w-full shadow-raised p-5 mt-4">
            <h3 class="font-lexend font-semibold text-text mb-1">
                {{ $t('Codes and labels') }}
            </h3>
            <p class="text-xs text-text-subtle mb-4">
                {{ $t('Articles and single pieces can carry a code. Scanning it finds the article in the inventory, in material issues and on return.') }}
            </p>
            <div class="space-y-6">
                <BaseCheckbox
                    v-for="type in identifierSettings.available_types"
                    :key="type"
                    :model-value="identifierForm.identifier_types_enabled.includes(type)"
                    :label="$t(IDENTIFIER_TYPE_LABELS[type] ?? type)"
                    :description="$t('Enables scan fields, creating codes and printing labels.')"
                    @update:model-value="toggleIdentifierType(type, $event)"
                />

                <div class="max-w-md">
                    <label class="mb-1 block font-lexend text-xs font-medium text-[#3F424A]">
                        {{ $t('Content of new codes') }}
                    </label>
                    <ArtworkBaseListbox
                        :model-value="selectedContentMode"
                        :items="contentModeOptions"
                        by="id"
                        option-label="name"
                        @update:model-value="onContentModeChange"
                    />
                    <p class="text-xs text-text-subtle mt-1">
                        {{ $t('With link: a phone camera opens the article directly. ID only: smaller code, readable with the scanner in artwork. The choice can be changed for each code.') }}
                    </p>
                </div>

                <BaseCheckbox
                    v-model="identifierForm.identifier_auto_generate"
                    :label="$t('Give new articles a code automatically')"
                    :description="$t('A new article, or each of its single pieces, gets a code when it is created. Labels are then printed from the article or for a selection.')"
                    @change="saveIdentifierSettings"
                />

                <div>
                    <h4 class="font-lexend text-sm font-semibold text-text mb-2">{{ $t('Label layout') }}</h4>
                    <!-- Vorlage gängiger Formate: füllt die Maße, die sich danach frei anpassen lassen -->
                    <div class="max-w-md mb-4">
                        <label class="mb-1 block font-lexend text-xs font-medium text-[#3F424A]">{{ $t('Template') }}</label>
                        <ArtworkBaseListbox
                            :model-value="selectedLabelPreset"
                            :items="labelPresetOptions"
                            by="id"
                            option-label="name"
                            @update:model-value="onLabelPresetChange"
                        />
                        <p class="text-xs text-text-subtle mt-1">
                            {{ $t('Printing runs through the print dialog of your computer. Choose the paper size of the label there and switch off scaling ("actual size").') }}
                        </p>
                    </div>
                    <div class="max-w-md mb-4">
                        <ArtworkBaseListbox
                            :model-value="selectedLabelMode"
                            :items="labelModeOptions"
                            by="id"
                            option-label="name"
                            @update:model-value="onLabelModeChange"
                        />
                        <p class="text-xs text-text-subtle mt-1">
                            {{ $t('Sheet: several labels on an A4 page. Single label: one label per page in the label size, as roll printers expect it.') }}
                        </p>
                    </div>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 max-w-3xl">
                        <BaseInput
                            v-for="field in visibleLabelFields"
                            :id="'label_layout_' + field.key"
                            :key="field.key"
                            v-model="identifierForm.label_layout[field.key]"
                            type="number"
                            :step="field.step"
                            min="0"
                            :label="field.label"
                            :error="identifierForm.errors['label_layout.' + field.key] ?? ''"
                            @change="saveIdentifierSettings"
                        />
                    </div>
                    <div class="mt-4 space-y-3">
                        <BaseCheckbox
                            v-model="identifierForm.label_layout.show_name"
                            :label="$t('Print article name on the label')"
                            @change="saveIdentifierSettings"
                        />
                        <BaseCheckbox
                            v-model="identifierForm.label_layout.show_inventory_number"
                            :label="$t('Print inventory number on the label')"
                            @change="saveIdentifierSettings"
                        />
                    </div>
                    <p v-if="identifierForm.errors.label_layout" class="text-xs text-danger mt-2">
                        {{ identifierForm.errors.label_layout }}
                    </p>
                </div>
            </div>
        </div>

        <div class="rounded-lg bg-surface border border-border-subtle w-full shadow-raised p-5 mt-4">
            <h3 class="font-lexend font-semibold text-text mb-1">
                {{ $t('Rental prices') }}
            </h3>
            <p class="text-xs text-text-subtle mb-4">
                {{ $t('Prices are stored on the answers of properties with fixed answers (selection, checkbox) in the property settings. The article price is the sum of these amounts; percentages apply to that sum.') }}
            </p>
            <div class="space-y-6">
                <BaseCheckbox
                    v-model="pricingForm.pricing_enabled"
                    :label="$t('Use rental prices')"
                    :description="$t('Shows prices on articles and adds prices, discounts and totals to external material issues and the loan slip.')"
                    @change="savePricingSettings"
                />

                <template v-if="pricingForm.pricing_enabled">
                    <div class="max-w-md">
                        <label class="mb-1 block font-lexend text-xs font-medium text-[#3F424A]">
                            {{ $t('Prices apply') }}
                        </label>
                        <ArtworkBaseListbox
                            :model-value="selectedPriceMode"
                            :items="priceModeOptions"
                            by="id"
                            option-label="name"
                            @update:model-value="onPriceModeChange"
                        />
                        <p class="text-xs text-text-subtle mt-1">
                            {{ $t('Default for new external material issues. It can be switched in each issue.') }}
                        </p>
                    </div>

                    <div class="max-w-3xl">
                        <BaseTextarea
                            id="statement_note"
                            v-model="pricingForm.statement_note"
                            :label="$t('Note below the sum of the statement (optional)')"
                            :maxlength="1000"
                            @focusout="savePricingSettings"
                        />
                        <p class="mt-1 text-xs text-text-subtle">
                            {{ $t('For example "All prices include 19 % VAT" or the terms of payment. The statement is a PDF per external material issue, without invoice number.') }}
                        </p>
                    </div>
                    <div>
                        <h4 class="font-lexend text-sm font-semibold text-text mb-1">{{ $t('Discount templates') }}</h4>
                        <p class="text-xs text-text-subtle mb-3">
                            {{ $t('Templates appear as tags in the external material issue and are applied with one click, per item or for the whole issue.') }}
                        </p>
                        <div class="space-y-2">
                            <div
                                v-for="(template, index) in pricingForm.discount_templates"
                                :key="template.id ?? 'new-' + index"
                                class="flex flex-wrap items-end gap-2"
                            >
                                <div class="w-64">
                                    <BaseInput
                                        :id="'discount_template_name_' + index"
                                        v-model="template.name"
                                        label="Name"
                                        :error="pricingForm.errors['discount_templates.' + index + '.name'] ?? ''"
                                    />
                                </div>
                                <PropertyValuePriceInput
                                    :id="'discount_template_value_' + index"
                                    :model-value="{ type: template.type, amount: template.value }"
                                    :label="$t('Value')"
                                    @update:model-value="template.type = $event.type; template.value = $event.amount"
                                />
                                <BaseUIButton
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    icon="IconX"
                                    label="Remove"
                                    use-translation
                                    @click="removeDiscountTemplate(index)"
                                />
                                <p v-if="pricingForm.errors['discount_templates.' + index + '.value']" class="basis-full text-xs text-danger">
                                    {{ pricingForm.errors['discount_templates.' + index + '.value'] }}
                                </p>
                            </div>
                        </div>
                        <div class="mt-3 flex items-center gap-2">
                            <BaseUIButton
                                type="button"
                                variant="ghost"
                                size="sm"
                                icon="IconCirclePlus"
                                label="Add discount template"
                                use-translation
                                @click="pricingForm.discount_templates.push({ id: null, name: '', type: 'percent', value: '' })"
                            />
                            <BaseUIButton
                                type="button"
                                variant="primary"
                                size="sm"
                                icon="IconDeviceFloppy"
                                label="Save discount templates"
                                use-translation
                                :processing="pricingForm.processing"
                                @click="savePricingSettings"
                            />
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <div class="rounded-lg bg-surface border border-border-subtle w-full shadow-raised p-5 mt-4">
            <h3 class="font-lexend font-semibold text-text mb-1">
                {{ $t('Rental desk') }}
            </h3>
            <p class="text-xs text-text-subtle mb-4">
                {{ $t('For houses that lend from a fundus: a page for the desk with the requests from the shop, the running rentals and the return by scan. External material issues can be marked as rental and carry a paid note. Switched off, the external material issue works exactly as before.') }}
            </p>
            <BaseCheckbox
                v-model="rentalForm.rental_desk_enabled"
                :label="$t('Enable rental desk')"
                :description="$t('Adds the page Rental desk to the material issues. Codes, rental prices and the public shop are switched on separately on this page.')"
                @change="saveRentalSettings"
            />
            <!-- CRM-Felder für E-Mail und Telefon: füllen die Ausleihe beim Verknüpfen und den neuen Funduskontakt -->
            <div v-if="rentalForm.rental_desk_enabled && rentalSettings.crm_properties.length" class="mt-4 grid max-w-3xl grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label class="mb-1 block font-lexend text-xs font-medium text-[#3F424A]">{{ $t('CRM field for the e-mail of customers') }}</label>
                    <SearchableSelect
                        v-model="rentalForm.rental_crm_email_property_id"
                        :options="rentalSettings.crm_properties"
                        :empty-option="{ label: 'Not linked', value: null }"
                        @update:model-value="saveRentalSettings"
                    />
                </div>
                <div>
                    <label class="mb-1 block font-lexend text-xs font-medium text-[#3F424A]">{{ $t('CRM field for the phone number of customers') }}</label>
                    <SearchableSelect
                        v-model="rentalForm.rental_crm_phone_property_id"
                        :options="rentalSettings.crm_properties"
                        :empty-option="{ label: 'Not linked', value: null }"
                        @update:model-value="saveRentalSettings"
                    />
                </div>
                <div>
                    <label class="mb-1 block font-lexend text-xs font-medium text-[#3F424A]">{{ $t('CRM field for the address of customers') }}</label>
                    <SearchableSelect
                        v-model="rentalForm.rental_crm_address_property_id"
                        :options="rentalSettings.crm_properties"
                        :empty-option="{ label: 'Not linked', value: null }"
                        @update:model-value="saveRentalSettings"
                    />
                </div>
                <p class="text-xs text-text-subtle md:col-span-2">
                    {{ $t('When a rental is linked to a CRM contact, e-mail, phone and address are taken from these fields. A new fundus customer gets them filled from the rental.') }}
                </p>
            </div>
            <div v-if="rentalForm.rental_desk_enabled" class="mt-4">
                <BaseCheckbox
                    v-model="rentalForm.rental_customer_reminders"
                    :label="$t('Remind borrowers by e-mail')"
                    :description="$t('One day before the return date and once when a rental is overdue. Only for rentals with an e-mail address.')"
                    @change="saveRentalSettings"
                />
            </div>
            <div v-if="rentalForm.rental_desk_enabled" class="mt-4 max-w-md">
                <BaseInput
                    id="rental-auto-cancel-days"
                    v-model="rentalForm.rental_auto_cancel_days"
                    type="number"
                    :label="$t('Cancel reservations that were not picked up after (days)')"
                    without-translation
                    @focusout="saveRentalSettings"
                />
                <p class="mt-1 text-xs text-text-subtle">
                    {{ $t('0 switches this off. Counted from the pickup date. The articles are free again; a request from the shop counts as declined. Paid reservations stay.') }}
                </p>
            </div>
        </div>

        <div class="rounded-lg bg-surface border border-border-subtle w-full shadow-raised p-5 mt-4">
            <h3 class="font-lexend font-semibold text-text mb-1">
                {{ $t('Public shop') }}
            </h3>
            <p class="text-xs text-text-subtle mb-4">
                {{ $t('A public page without login on which people outside your house see articles, collect them in a cart and send a request. Only categories and properties that are released for the shop are visible.') }}
            </p>
            <div class="space-y-6">
                <BaseCheckbox
                    v-model="shopForm.shop_enabled"
                    :label="$t('Enable public shop')"
                    :description="$t('While switched off, the shop address does not exist for visitors.')"
                    @change="saveShopSettings"
                />

                <template v-if="shopForm.shop_enabled">
                    <BaseCheckbox
                        v-model="shopForm.shop_as_start_page"
                        :label="$t('Shop as start page for visitors')"
                        :description="$t('Whoever opens {0} without being signed in lands in the shop instead of on the sign-in page. Devices on which someone has signed in before still get the sign-in page. The shop footer then shows a link to the staff sign-in, and the sign-in page points to the shop.', [shopSettings.start_url])"
                        @change="saveShopSettings"
                    />
                    <p class="text-sm text-text">
                        {{ $t('Address of the shop') }}:
                        <a :href="shopSettings.shop_url" target="_blank" rel="noopener" class="text-accent-600 underline">{{ shopSettings.shop_url }}</a>
                    </p>

                    <BaseAlertComponent
                        v-if="shopSettings.released_category_count === 0"
                        type="warning"
                        class="!mb-0 max-w-3xl"
                        :message="$t('No category is released for the shop yet, so the shop shows no articles. Release categories under Categories & Subcategories and properties under Properties.')"
                    />
                    <p v-else class="text-xs text-text-subtle">
                        {{ $t('{count} categories are released for the shop.', { count: shopSettings.released_category_count }) }}
                    </p>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 max-w-3xl">
                        <BaseInput
                            id="shop_title"
                            v-model="shopForm.shop_title"
                            :label="$t('Title of the shop')"
                            without-translation
                            :placeholder="$t('Empty: name of your house')"
                            :error="shopForm.errors.shop_title ?? ''"
                            @change="saveShopSettings"
                        />
                        <div>
                            <label class="mb-1 block font-lexend text-xs font-medium text-[#3F424A]">{{ $t('Font') }}</label>
                            <ArtworkBaseListbox
                                :model-value="selectedShopFont"
                                :items="shopFontOptions"
                                by="id"
                                option-label="name"
                                @update:model-value="onShopFontChange"
                            />
                        </div>
                        <ShopColorInput
                            id="shop_primary_color"
                            v-model="shopForm.shop_primary_color"
                            :label="$t('Primary colour')"
                            :error="shopForm.errors.shop_primary_color ?? ''"
                            @change="saveShopSettings"
                        />
                        <ShopColorInput
                            id="shop_secondary_color"
                            v-model="shopForm.shop_secondary_color"
                            :label="$t('Secondary colour')"
                            :error="shopForm.errors.shop_secondary_color ?? ''"
                            @change="saveShopSettings"
                        />
                    </div>
                    <div class="max-w-3xl">
                        <BaseTextarea
                            id="shop_intro_text"
                            v-model="shopForm.shop_intro_text"
                            :label="$t('Introduction above the articles (optional)')"
                            @focusout="saveShopSettings"
                        />
                    </div>
                    <div class="max-w-3xl">
                        <BaseTextarea
                            id="shop_request_note"
                            v-model="shopForm.shop_request_note"
                            :label="$t('Notes on requests (optional)')"
                            :maxlength="2000"
                            @focusout="saveShopSettings"
                        />
                        <p class="mt-1 text-xs text-text-subtle">
                            {{ $t('For example pick-up times, deposit or rental conditions. The text is shown above the request form and is part of the e-mails to requesters.') }}
                        </p>
                    </div>
                    <!-- Vorschau: zeigt Farben, Schrift und Texte sofort, auch vor dem Speichern -->
                    <ShopPreview
                        class="max-w-3xl"
                        :title="shopForm.shop_title || shopSettings.default_title"
                        :intro-text="shopForm.shop_intro_text"
                        :primary-color="shopForm.shop_primary_color"
                        :secondary-color="shopForm.shop_secondary_color"
                        :font-family="shopSettings.font_families[shopForm.shop_font] ?? ''"
                    />
                    <div class="max-w-xs">
                        <BaseInput
                            id="shop_request_retention_days"
                            v-model="shopForm.shop_request_retention_days"
                            type="number"
                            min="0"
                            max="3650"
                            :label="$t('Delete handled requests after (days)')"
                            without-translation
                            :error="shopForm.errors.shop_request_retention_days ?? ''"
                            @change="saveShopSettings"
                        />
                        <p class="mt-1 text-xs text-text-subtle">
                            {{ $t('Handled requests are deleted with their contact data after this period. 0 keeps them permanently.') }}
                        </p>
                    </div>
                    <p class="text-xs text-text-subtle">
                        {{ $t('The logo comes from the branding settings. Imprint and privacy links come from the general settings.') }}
                    </p>
                </template>
            </div>
        </div>
    </InventorySettingsHeader>
</template>

<script setup>

import InventorySettingsHeader from "@/Pages/InventorySetting/Components/InventorySettingsHeader.vue";
import SettingsGuideBanner from "@/Artwork/Guide/SettingsGuideBanner.vue";
import BaseCheckbox from "@/Artwork/Inputs/BaseCheckbox.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import ArtworkBaseListbox from "@/Artwork/Listbox/ArtworkBaseListbox.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import BaseAlertComponent from "@/Components/Alerts/BaseAlertComponent.vue";
import BaseTextarea from "@/Artwork/Inputs/BaseTextarea.vue";
import ShopColorInput from "@/Pages/InventorySetting/Components/ShopColorInput.vue";
import ShopPreview from "@/Pages/InventorySetting/Components/ShopPreview.vue";
import SearchableSelect from "@/Artwork/Listbox/SearchableSelect.vue";
import { LABEL_PRESETS, applyLabelPreset, matchingLabelPreset } from "@/Pages/InventorySetting/Components/labelPresets.js";
import PropertyValuePriceInput from "@/Pages/InventorySetting/Components/PropertyValuePriceInput.vue";
import ArticleImageOptimization from "@/Pages/InventorySetting/Components/ArticleImageOptimization.vue";
import {useForm} from "@inertiajs/vue3";
import {computed} from "vue";
import {useTranslation} from "@/Composeables/Translation.js";

const props = defineProps({
    inventoryDetailedArticlesAlwaysQuantityOne: {
        type: Boolean,
        default: false
    },
    inventoryShowInventoryNumberAsName: {
        type: Boolean,
        default: false
    },
    inventoryNumberPrefix: {
        type: String,
        default: ''
    },
    inventoryArticleImageMaxSizeMb: {
        type: Number,
        default: 10
    },
    inventoryArticleImageKeepOriginal: {
        type: Boolean,
        default: true
    },
    imageOptimization: {
        type: Object,
        required: true
    },
    identifierSettings: {
        type: Object,
        required: true
    },
    pricingSettings: {
        type: Object,
        required: true
    },
    rentalSettings: {
        type: Object,
        required: true,
    },
    shopSettings: {
        type: Object,
        required: true
    }
})

const form = useForm({
    enabled: props.inventoryDetailedArticlesAlwaysQuantityOne
})

const displayForm = useForm({
    inventory_show_inventory_number_as_name: props.inventoryShowInventoryNumberAsName,
    inventory_number_prefix: props.inventoryNumberPrefix
})

const save = (value) => {
    form.enabled = value
    form.patch(route('inventory-management.settings.general.update-detailed-articles-always-quantity-one'), {
        preserveScroll: true
    })
}

const saveDisplaySettings = () => {
    displayForm.patch(route('inventory-management.settings.general.update-inventory-display-settings'), {
        preserveScroll: true
    })
}

const imageSizeForm = useForm({
    inventory_article_image_max_size_mb: props.inventoryArticleImageMaxSizeMb
})

const saveImageMaxSize = () => {
    imageSizeForm.patch(route('inventory-management.settings.general.update-article-image-max-size'), {
        preserveScroll: true
    })
}

const keepOriginalForm = useForm({
    inventory_article_image_keep_original: props.inventoryArticleImageKeepOriginal
})

const saveKeepOriginal = (keepOriginal) => {
    keepOriginalForm.inventory_article_image_keep_original = keepOriginal
    keepOriginalForm.patch(route('inventory-management.settings.general.update-article-image-keep-original'), {
        preserveScroll: true
    })
}

/**
 * Kennungen und Etiketten
 */
const $t = useTranslation()
const IDENTIFIER_TYPE_LABELS = { data_matrix: 'Data Matrix codes' }

const identifierForm = useForm({
    identifier_types_enabled: [...props.identifierSettings.identifier_types_enabled],
    identifier_default_content_mode: props.identifierSettings.identifier_default_content_mode,
    identifier_auto_generate: props.identifierSettings.identifier_auto_generate,
    label_layout: { ...props.identifierSettings.label_layout },
})

const saveIdentifierSettings = () => {
    identifierForm.patch(route('inventory-management.settings.general.update-identifiers'), {
        preserveScroll: true
    })
}

const toggleIdentifierType = (type, enabled) => {
    const types = identifierForm.identifier_types_enabled.filter((candidate) => candidate !== type)
    identifierForm.identifier_types_enabled = enabled ? [...types, type] : types
    saveIdentifierSettings()
}

const contentModeOptions = computed(() => [
    { id: 'url', name: $t('With link to the article') },
    { id: 'plain', name: $t('ID only') },
])
const selectedContentMode = computed(() => contentModeOptions.value
    .find((option) => option.id === identifierForm.identifier_default_content_mode))
const onContentModeChange = (option) => {
    identifierForm.identifier_default_content_mode = option.id
    saveIdentifierSettings()
}

const labelModeOptions = computed(() => [
    { id: 'sheet', name: $t('A4 sheet') },
    { id: 'single', name: $t('Single label') },
])
const selectedLabelMode = computed(() => labelModeOptions.value
    .find((option) => option.id === identifierForm.label_layout.mode))
const onLabelModeChange = (option) => {
    identifierForm.label_layout.mode = option.id
    saveIdentifierSettings()
}

const labelPresetOptions = computed(() => [
    { id: 'custom', name: $t('Own measures') },
    ...LABEL_PRESETS.map((preset) => ({ id: preset.id, name: $t(preset.name) })),
])
const selectedLabelPreset = computed(() => labelPresetOptions.value
    .find((option) => option.id === (matchingLabelPreset(identifierForm.label_layout)?.id ?? 'custom')))
const onLabelPresetChange = (option) => {
    if (option.id === 'custom') {
        return
    }
    identifierForm.label_layout = applyLabelPreset(identifierForm.label_layout, option.id)
    saveIdentifierSettings()
}

const LABEL_FIELDS = [
    { key: 'label_width_mm', label: 'Label width (mm)', step: 0.1, sheetOnly: false },
    { key: 'label_height_mm', label: 'Label height (mm)', step: 0.1, sheetOnly: false },
    { key: 'columns', label: 'Columns', step: 1, sheetOnly: true },
    { key: 'rows', label: 'Rows', step: 1, sheetOnly: true },
    { key: 'page_margin_top_mm', label: 'Top margin (mm)', step: 0.1, sheetOnly: true },
    { key: 'page_margin_left_mm', label: 'Left margin (mm)', step: 0.1, sheetOnly: true },
    { key: 'gap_x_mm', label: 'Horizontal gap (mm)', step: 0.1, sheetOnly: true },
    { key: 'gap_y_mm', label: 'Vertical gap (mm)', step: 0.1, sheetOnly: true },
]
const visibleLabelFields = computed(() => LABEL_FIELDS
    .filter((field) => !field.sheetOnly || identifierForm.label_layout.mode === 'sheet'))

/**
 * Verleihpreise
 */
const pricingForm = useForm({
    pricing_enabled: props.pricingSettings.pricing_enabled,
    price_mode: props.pricingSettings.price_mode,
    discount_templates: props.pricingSettings.discount_templates.map((template) => ({ ...template })),
    statement_note: props.pricingSettings.statement_note ?? '',
})

const savePricingSettings = () => {
    pricingForm.patch(route('inventory-management.settings.general.update-pricing'), {
        preserveScroll: true
    })
}

const priceModeOptions = computed(() => [
    { id: 'flat', name: $t('Flat per rental') },
    { id: 'per_day', name: $t('Per day') },
])
const selectedPriceMode = computed(() => priceModeOptions.value
    .find((option) => option.id === pricingForm.price_mode))
const onPriceModeChange = (option) => {
    pricingForm.price_mode = option.id
    savePricingSettings()
}

const removeDiscountTemplate = (index) => {
    pricingForm.discount_templates.splice(index, 1)
    savePricingSettings()
}

/**
 * Verleih-Arbeitsplatz
 */
const rentalForm = useForm({
    rental_desk_enabled: props.rentalSettings.rental_desk_enabled,
    rental_customer_reminders: props.rentalSettings.rental_customer_reminders,
    rental_auto_cancel_days: props.rentalSettings.rental_auto_cancel_days ?? 0,
    rental_crm_email_property_id: props.rentalSettings.rental_crm_email_property_id,
    rental_crm_phone_property_id: props.rentalSettings.rental_crm_phone_property_id,
    rental_crm_address_property_id: props.rentalSettings.rental_crm_address_property_id,
})
const saveRentalSettings = () => {
    rentalForm.patch(route('inventory-management.settings.general.update-rental'), { preserveScroll: true })
}

/**
 * Öffentlicher Shop
 */
const shopForm = useForm({
    shop_enabled: props.shopSettings.shop_enabled,
    shop_as_start_page: props.shopSettings.shop_as_start_page,
    shop_title: props.shopSettings.shop_title,
    shop_intro_text: props.shopSettings.shop_intro_text,
    shop_primary_color: props.shopSettings.shop_primary_color,
    shop_secondary_color: props.shopSettings.shop_secondary_color,
    shop_font: props.shopSettings.shop_font,
    shop_request_retention_days: props.shopSettings.shop_request_retention_days,
    shop_request_note: props.shopSettings.shop_request_note,
})

const saveShopSettings = () => {
    shopForm.patch(route('inventory-management.settings.general.update-shop'), {
        preserveScroll: true
    })
}

const SHOP_FONT_LABELS = {
    default: 'Standard font of artwork',
    sans: 'Sans-serif (system font)',
    serif: 'Serif',
    rounded: 'Rounded',
    mono: 'Monospace',
}
const shopFontOptions = computed(() => props.shopSettings.available_fonts
    .map((font) => ({ id: font, name: $t(SHOP_FONT_LABELS[font] ?? font) })))
const selectedShopFont = computed(() => shopFontOptions.value.find((option) => option.id === shopForm.shop_font))
const onShopFontChange = (option) => {
    shopForm.shop_font = option.id
    saveShopSettings()
}
</script>
