<template>
    <AppLayout :title="$t('Inventory')">
        <div class="w-full px-10 min-h-screen">
            <!-- Sticky Funktionsleiste über die gesamte Breite — dunkles Toolbar-Band (CI »Bühnenlicht«) -->
            <div class="sticky top-0 z-40 -mx-10 px-10 bg-white pt-3 pb-2">
                <div class="rounded-lg bg-surface-inverse shadow-[inset_0_1px_0_rgba(255,255,255,0.06)] px-4 py-2.5 flex flex-wrap items-end gap-x-4 gap-y-3">
                    <div class="w-72">
                        <!-- Label + Funktions-Tooltip in einer Zeile, Feld darunter — Unterkante fluchtet mit dem Dropdown (items-end) -->
                        <div class="mb-1 flex items-center gap-x-1">
                            <label for="productSearch" class="font-lexend font-medium text-xs text-text-inverse-muted">
                                {{ $t('Search Articles') }}
                            </label>
                            <ToolTipComponent
                                direction="bottom"
                                :tooltip-text="$t('Enter a search term here. It searches within the properties selected in the dropdown next to it.')"
                                icon="IconInfoCircle"
                                icon-size="size-3.5"
                                white-icon
                                classes-button="inline-flex items-center justify-center text-text-inverse-muted hover:text-text-inverse cursor-help"
                            />
                        </div>
                        <BaseInput
                            id="productSearch"
                            v-model="searchArticleInput"
                            input-classes="bg-white/10! border-white/16! text-text-inverse! placeholder:text-text-inverse-muted!"
                        />
                    </div>

                    <div
                        class="w-56"
                        v-tooltip.bottom="{ value: $t('Here you can specify whether to search all properties or only a specific one.'), class: 'aw-tooltip', appendTo: 'body' }"
                    >
                        <ArtworkBaseListbox
                            :model-value="selectedSearchProperty"
                            @update:model-value="onSearchPropertyChange"
                            :items="propertySearchOptions"
                            by="id"
                            option-label="name"
                            :button-class="BAND_LISTBOX_BUTTON_CLASS"
                        />
                    </div>

                    <InventoryScanField on-band @resolved="onScanResolved" />

                    <div class="grow"></div>

                    <div class="flex items-center gap-x-4 h-8">
                        <div class="relative">
                            <ToolTipComponent
                                direction="bottom"
                                :tooltip-text="$t('Opens your product basket. Enable the toggle next to it to add articles by clicking them in the overview; when you are done, open the basket here, make final adjustments and create a material issue from it.')"
                                icon="IconBasket"
                                icon-size="h-5 w-5"
                                white-icon
                                :classes-button="bandIconButtonClasses"
                                @click="showProductBasketModal = true"
                            />
                            <span v-if="basketArticleCount > 0" class="absolute -top-2 -right-2 min-w-5 h-5 px-1 rounded-full bg-accent-50 ring-1 ring-accent-200 text-accent-600 text-xs tabular-nums flex items-center justify-center pointer-events-none">
                                {{ basketArticleCount }}
                            </span>
                        </div>

                        <SwitchIconTooltip
                            v-model="enableAddArticleToBasket"
                            :tooltip-text="$t('Enable this toggle to add articles to your product basket by clicking them in the overview. Then use the basket button next to it to review the basket and create a material issue.')"
                            size="md"
                            icon="IconBasket"
                            on-band
                        />

                        <!-- Menge je Klick im Warenkorb-Modus -->
                        <div
                            v-if="enableAddArticleToBasket"
                            class="w-20"
                            v-tooltip.bottom="{ value: $t('Quantity added to the basket per click.'), class: 'aw-tooltip', appendTo: 'body' }"
                        >
                            <BaseInput
                                id="basketAddQuantity"
                                v-model="basketAddQuantity"
                                type="number"
                                min="1"
                                is-small
                                :aria-label="$t('Quantity per click')"
                                input-classes="bg-white/10! border-white/16! text-text-inverse! placeholder:text-text-inverse-muted!"
                                @focusout="basketAddQuantity = sanitizeBasketQuantity(basketAddQuantity)"
                            />
                        </div>

                        <InventoryLayoutSwitchComponent :grid-layout="gridLayout" on-band @update:gridLayout="updateGridLayout" />

                        <div class="relative">
                            <ToolTipComponent
                                direction="bottom"
                                :tooltip-text="$t('Display settings')"
                                icon="IconSettings"
                                icon-size="h-5 w-5"
                                white-icon
                                :classes-button="bandIconButtonClasses"
                                @click="showDisplaySettingsModal = true"
                            />
                            <span class="absolute flex size-2.5 top-0 right-0 pointer-events-none" v-if="hideArticleImages">
                                <span class="relative inline-flex size-2.5 rounded-full bg-accent-600"></span>
                            </span>
                        </div>

                        <InventoryFilterComponent :filterable-properties="filterableProperties ?? []" on-band />

                        <ToolTipComponent
                            v-if="can('inventory.create_edit') || hasAdminRole()"
                            direction="bottom"
                            :tooltip-text="$t('Add Article')"
                            icon="IconCirclePlus"
                            icon-size="h-5 w-5"
                            white-icon
                            :classes-button="bandIconButtonPrimaryClasses"
                            @click="showAddEditArticleModal = true"
                        />
                    </div>
                </div>

                <!-- Status-Schnellfilter: eine Zeile, direkt klickbar -->
                <div class="mt-2 overflow-x-auto" v-if="Object.keys(props.countsByStatus ?? {}).length">
                    <StatusOverview :counts-by-status="props.countsByStatus" :active-status-id="props.activeStatusId" />
                </div>
            </div>

            <!-- Aktive Filter-Chips -->
            <div class="mt-3">
                <InventoryActiveFilterChips
                    :search="searchArticleInput"
                    :search-property-id="searchPropertyId"
                    :counts-by-status="props.countsByStatus"
                    :active-status-id="props.activeStatusId"
                    @clear-search="onClearSearchChip"
                    @reset="clearSearchLocal"
                />
            </div>

            <div class="pt-4 pb-24 grid grid-cols-1 sm:grid-cols-4 md:grid-cols-6 lg:gap-x-8 lg:grid-cols-8 2xl:flex 2xl:w-full">

                <div class="col-span-full md:col-span-full lg:col-span-2 xl:col-span-2 2xl:max-w-96 2xl:w-96">
                    <InventorySidebarComponent
                        :current-category="props.currentCategory"
                        :articles-count="props.articlesCount"
                        :has-active-filter="props.hasActiveFilter"
                        :categories="props.categories"
                        :link-query="persistentLinkQuery"
                    />
                </div>
                <section aria-labelledby="product-heading" class="col-span-full lg:col-span-6 2xl:w-full">
                    <div class="mb-3" v-if="props.currentCategory?.id">
                        <InventoryBreadcrumbComponent :current-category="props.currentCategory" :current-sub-category="props.currentSubCategory" :link-query="persistentLinkQuery"/>
                    </div>
                    <!-- Trefferzahl, Auswahl der Seite, Sortierung und Export -->
                    <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-2">
                        <label v-if="canSelectArticles && props.articles.data.length > 0" class="inline-flex items-center gap-2 text-xs text-text-muted cursor-pointer select-none">
                            <input type="checkbox"
                                   class="h-4 w-4 shrink-0 cursor-pointer rounded border-border text-accent-600 focus:ring-accent-600"
                                   :checked="allOnPageSelected"
                                   :indeterminate.prop="selectedCount > 0 && !allOnPageSelected"
                                   @change="selectPage($event.target.checked)"/>
                            {{ $t('Select all on this page') }}
                        </label>
                        <span class="text-sm text-text-muted tabular-nums" aria-live="polite">
                            {{ hitCount.filtered
                                ? $t('{count} of {total} articles', { count: hitCount.total, total: hitCount.all })
                                : $t('{count} articles', { count: hitCount.total }) }}
                        </span>
                        <div class="grow"></div>
                        <div class="w-60" v-tooltip.top="{ value: $t('Sort by'), class: 'aw-tooltip', appendTo: 'body' }">
                            <ArtworkBaseListbox
                                :model-value="selectedSort"
                                @update:model-value="onSortChange"
                                :items="sortOptions"
                                by="id"
                                option-label="name"
                                is-small
                            />
                        </div>
                        <BaseUIButton
                            type="button"
                            variant="secondary"
                            icon="IconFileSpreadsheet"
                            label="Excel-Export"
                            use-translation
                            :disabled="props.articles.data.length === 0"
                            @click="exportArticles(false)"
                        />
                    </div>
                    <div v-if="props.articles.data.length > 0">
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5 3xl:grid-cols-8 gap-4 items-stretch" v-if="gridLayout">
                            <div v-for="item in props.articles.data" :key="item.id">
                                <div class="relative h-full rounded-lg" :class="selectedIds[item.id] ? 'ring-2 ring-accent-600' : ''">
                                    <input v-if="canSelectArticles" type="checkbox"
                                           class="absolute top-2 left-2 z-20 h-4 w-4 shrink-0 cursor-pointer rounded border-border text-accent-600 focus:ring-accent-600"
                                           :checked="selectedIds[item.id] === true"
                                           :aria-label="$t('Select')"
                                           @change="toggleSelection(item.id, $event.target.checked)"/>
                                    <div v-if="enableAddArticleToBasket" class="absolute inset-0 bg-text-subtle/30 rounded-lg opacity-0 hover:opacity-100 duration-200 cursor-pointer">
                                        <div class="flex items-center justify-center h-full w-full">
                                            <div class="relative">
                                                <span class="absolute -top-2 -right-2 size-5 rounded-full bg-accent-50 ring-2 ring-white text-accent-600 text-xs flex items-center justify-center">
                                                    {{ findBasketForArticle(item.id) ? findBasketForArticle(item.id).quantity : 0 }}
                                                </span>
                                                <BaseUIButton :label="$t('Add to Basket')" use-translation icon="IconBasketPlus" @click="addArticleToBasket(item.id)" />

                                            </div>
                                        </div>
                                    </div>
                                    <InventorySingleArticleInGrid :item="item" :hide-image="hideArticleImages" :active-status="activeStatus" />
                                </div>
                            </div>
                        </div>
                        <div v-else class="space-y-10">
                            <!-- Loop through each category -->
                            <div v-for="(category, index) in groupedArticles" :key="category.id" class="space-y-3">
                                <!-- Category Header -->
                                <div class="border-b-2 border-border pb-2">
                                    <h2 class="text-xl font-bold text-text">{{ category.name }}</h2>
                                </div>

                                <!--
                                    One table for the WHOLE category so that identical properties line up
                                    vertically across all subcategories. The union of every subcategory's
                                    properties defines a fixed column set (fixed order + fixed widths).
                                    Subcategories become full-width group rows inside this single table;
                                    the whole category scrolls horizontally as one unit when there are many
                                    properties. Articles without a given property show a dash.
                                -->
                                <!--
                                    The category scrolls inside itself (both axes) via max-height + overflow-auto
                                    so that `sticky top-0` on the header has a scroll container to dock to — with
                                    page-level scrolling a sticky header would have no reference point and scroll
                                    away. Short categories simply don't scroll internally.
                                -->
                                <div class="max-h-[75vh] overflow-auto border border-border-subtle rounded-lg">
                                    <!--
                                        NOTE: no `min-w-full` here. With `table-fixed`, a table narrower than
                                        its container would distribute the slack proportionally across ALL
                                        columns, which would break the hardcoded sticky `left` offsets below
                                        (Bild/Name/Menge would render wider than nominal → gaps appear and
                                        scrolling columns bleed through). Letting the table size to the sum of
                                        the fixed column widths keeps the sticky offsets exact.
                                    -->
                                    <table class="w-max table-fixed divide-y divide-border-subtle">
                                        <colgroup>
                                            <col v-if="!hideArticleImages" class="w-20" />
                                            <col class="w-64" />
                                            <col class="w-28" />
                                            <col v-if="activeStatus" class="w-28" />
                                            <col v-for="property in category.unionProperties" :key="property.id" class="w-44" />
                                            <col class="w-24" />
                                        </colgroup>
                                        <thead class="bg-surface-sunken">
                                            <tr class="divide-x divide-border-subtle">
                                                <!-- Corner cells: pinned both top (header) and left (identity columns) -> higher z -->
                                                <th v-if="!hideArticleImages" scope="col" class="sticky top-0 left-0 z-30 bg-surface-sunken py-3.5 pr-4 pl-4 text-center text-sm font-semibold text-text">
                                                    {{ $t('Image') }}
                                                </th>
                                                <th scope="col" class="sticky top-0 z-30 bg-surface-sunken px-4 py-3.5 text-left text-sm font-semibold text-text" :class="hideArticleImages ? 'left-0' : 'left-20'">
                                                    {{ $t('Name') }}
                                                </th>
                                                <th scope="col" class="sticky top-0 z-30 bg-surface-sunken px-4 py-3.5 text-left text-sm font-semibold text-text" :class="hideArticleImages ? 'left-[256px]' : 'left-[336px]'">
                                                    {{ $t('Quantity') }}
                                                </th>
                                                <!-- Statusmenge des aktiven Status-Schnellfilters, direkt neben der Gesamtmenge (sticky wie diese) -->
                                                <th v-if="activeStatus" scope="col" class="sticky top-0 z-30 bg-surface-sunken px-4 py-3.5 text-left text-sm font-semibold text-text" :class="hideArticleImages ? 'left-[368px]' : 'left-[448px]'">
                                                    <span class="flex items-center gap-x-1.5 max-w-full">
                                                        <span class="inline-block size-2.5 rounded-full border shrink-0" :style="activeStatusDotStyle"></span>
                                                        <span class="truncate" :title="activeStatus.name">{{ activeStatus.name }}</span>
                                                    </span>
                                                </th>
                                                <!-- Union of all properties across this category's subcategories (pinned top only) -->
                                                <th scope="col" class="sticky top-0 z-20 bg-surface-sunken px-4 py-3.5 text-left text-sm font-semibold text-text truncate"
                                                    :class="isNumericProperty(property) ? 'text-right' : ''"
                                                    v-for="property in category.unionProperties"
                                                    :key="property.id"
                                                    :title="property?.name">
                                                    {{ property?.name }}
                                                </th>
                                                <th scope="col" class="sticky top-0 z-20 bg-surface-sunken py-3.5 pr-4 pl-4 text-left text-sm font-semibold text-text">
                                                    {{ $t('Actions') }}
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-border-subtle bg-white">
                                            <template v-for="subcategory in category.subcategories" :key="subcategory.id">
                                                <!-- Subcategory group row (spans the full width of the shared table) -->
                                                <tr class="bg-surface-sunken/80">
                                                    <td :colspan="category.unionProperties.length + (hideArticleImages ? 3 : 4) + (activeStatus ? 1 : 0)" class="p-0">
                                                        <div class="sticky left-0 w-fit px-4 py-2 border-l-4 border-accent-600 flex items-center gap-x-2">
                                                            <h3 class="text-sm font-semibold text-text">{{ subcategory.name }}</h3>
                                                            <span class="inline-flex items-center rounded-full bg-border-subtle px-2 py-0.5 text-xs font-medium text-text-muted">
                                                                {{ subcategory.articles.length }}
                                                            </span>
                                                        </div>
                                                    </td>
                                                </tr>
                                                <!-- Article rows share the category-wide column layout -->
                                                <!-- Im Warenkorb-Modus ist die ganze Zeile klickbar und fügt den Artikel hinzu (wie die Karten-Overlays im Raster) -->
                                                <tr v-for="item in subcategory.articles" :key="item?.id"
                                                    class="divide-x divide-border-subtle relative bg-white"
                                                    :class="enableAddArticleToBasket ? 'cursor-pointer hover:bg-accent-50' : 'hover:bg-surface-sunken'"
                                                    @click="enableAddArticleToBasket && addArticleToBasket(item.id)">
                                                    <InventorySingleArticleInTable
                                                        :item="item"
                                                        :column-properties="category.unionProperties"
                                                        :enable-add-article-to-basket="enableAddArticleToBasket"
                                                        :find-basket-for-article="findBasketForArticle"
                                                        :hide-image="hideArticleImages"
                                                        :active-status="activeStatus"
                                                        :selectable="canSelectArticles"
                                                        :selected="selectedIds[item.id] === true"
                                                        @toggle-select="toggleSelection(item.id, $event)"
                                                    />
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <div class="mt-10">
                            <BasePaginator property-name="articles" :entities="articles" />
                        </div>
                    </div>
                    <div v-else>
                        <!-- Bei aktiven Filtern direkt anbieten, sie zurückzusetzen -->
                        <div
                            v-if="props.hasActiveFilter || props.activeStatusId"
                            class="rounded-lg border border-accent-200 bg-accent-50 px-4 py-3 flex flex-wrap items-center justify-between gap-3"
                        >
                            <span class="text-sm text-accent-700">
                                {{ $t('No articles match your search or filters.') }}
                            </span>
                            <BaseUIButton
                                type="button"
                                icon="IconRefresh"
                                label="Reset all filters"
                                use-translation
                                @click="onResetFromEmptyState"
                            />
                        </div>
                        <InventoryEmptyProductsAlertComponent v-else />
                    </div>
                </section>
            </div>

            <AddEditArticleModal
                v-if="showAddEditArticleModal"
                @close="showAddEditArticleModal = false"
                :article="null"
                :category="props.currentCategory"
                :categories="props.categories"
                :properties="props.properties"
                :rooms="props.rooms"
                :manufacturers="props.manufacturers"
            />

            <ArticleDetailModal
                v-if="scannedArticle && !showScannedArticleEdit"
                :article="scannedArticle"
                @close="scannedArticle = null"
                @openArticleEditModal="showScannedArticleEdit = true"
            />
            <AddEditArticleModal
                v-if="scannedArticle && showScannedArticleEdit"
                :article="scannedArticle"
                @close="closeScannedArticle"
            />

            <InventoryBulkBar
                :count="selectedCount"
                :processing="bulkDeleting"
                :can-edit="canEditArticles"
                :can-delete="canDeleteArticles"
                @edit="bulkEditMode = $event"
                :can-print-labels="canEditArticles && scanningEnabled"
                :printing-labels="printingLabels"
                @labels="printSelectedLabels"
                :shop-enabled="shopEnabled"
                @assign-codes="showBulkAssignCodes = true"
                @shop="setShopVisibility"
                @export="exportArticles(true)"
                @delete="showBulkDeleteModal = true"
                @clear="selectedIds = {}"
            />
            <InventoryBulkAssignCodesModal
                v-if="showBulkAssignCodes"
                :article-ids="selectedArticleIds"
                @close="showBulkAssignCodes = false"
            />
            <InventoryBulkEditModal
                v-if="bulkEditMode"
                :mode="bulkEditMode"
                :article-ids="selectedArticleIds"
                :categories="props.categories"
                :tags="props.tags"
                @close="bulkEditMode = null"
                @done="onBulkEditDone"
            />
            <ConfirmDeleteModal
                v-if="showBulkDeleteModal"
                :title="$t('Delete articles')"
                :description="$t('Do you really want to move the {count} selected articles to the trash? Reservations in future material issues stay attached to them.', { count: selectedCount })"
                @closed="showBulkDeleteModal = false"
                @delete="bulkDelete"
            />

            <ProductBasketModal
                v-if="showProductBasketModal"
                @close="closeModalProductBasket"
            />

            <issue-of-material-modal
                v-if="showIssueOfMaterialModal"
                :issue-of-material="!internOrExternIssue"
                :is-extern-or-intern="internOrExternIssue"
                @close="showIssueOfMaterialModal = false"
                :load-article-form-basket="true"
            />

            <ArtworkBaseModal
                v-if="showDisplaySettingsModal"
                modalSize="sm:max-w-lg"
                :title="$t('Display settings')"
                :description="$t('These settings only affect your own view.')"
                @close="showDisplaySettingsModal = false"
            >
                <div class="mt-2">
                    <BaseCheckbox
                        :model-value="hideArticleImages"
                        :label="$t('Hide article images in overview')"
                        :description="$t('Shows more article tiles at once by hiding the images.')"
                        @update:model-value="updateHideArticleImages"
                    />
                </div>
            </ArtworkBaseModal>
        </div>

    </AppLayout>
</template>

<script setup>

import AppLayout from "@/Layouts/AppLayout.vue";
import {router, usePage} from "@inertiajs/vue3"
import BasePaginator from "@/Components/Paginate/BasePaginator.vue";
import InventorySidebarComponent from "@/Pages/Inventory/LayoutComponents/InventorySidebarComponent.vue";
import InventoryBreadcrumbComponent from "@/Pages/Inventory/LayoutComponents/InventoryBreadcrumbComponent.vue";
import InventoryEmptyProductsAlertComponent
    from "@/Pages/Inventory/LayoutComponents/InventoryEmptyProductsAlertComponent.vue";
import InventorySingleArticleInGrid from "@/Pages/Inventory/GridComponents/InventorySingleArticleInGrid.vue";
import {computed, nextTick, onMounted, ref, watch, provide, defineAsyncComponent} from "vue";
import debounce from "lodash.debounce";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import ArtworkBaseListbox from "@/Artwork/Listbox/ArtworkBaseListbox.vue";
import InventoryFilterComponent from "@/Pages/Inventory/LayoutComponents/InventoryFilterComponent.vue";
import InventoryActiveFilterChips from "@/Pages/Inventory/LayoutComponents/InventoryActiveFilterChips.vue";
import {INVENTORY_FILTER_RELOAD_PROPS, useInventoryFilters} from "@/Pages/Inventory/Composables/useInventoryFilters.js";
import InventoryLayoutSwitchComponent from "@/Pages/Inventory/LayoutComponents/InventoryLayoutSwitchComponent.vue";
import InventorySingleArticleInTable from "@/Pages/Inventory/TableComponents/InventorySingleArticleInTable.vue";
import BaseCheckbox from "@/Artwork/Inputs/BaseCheckbox.vue";
import ToolTipComponent from "@/Components/ToolTips/ToolTipComponent.vue";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import {can} from "laravel-permission-to-vuejs";
import {usePermission} from "@/Composeables/Permission.js";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import SwitchIconTooltip from "@/Artwork/Toggles/SwitchIconTooltip.vue";
import ProductBasketModal from "@/Pages/Inventory/ProductBasket/Components/ProductBasketModal.vue";
import StatusOverview from "@/Pages/Inventory/Components/StatusOverview.vue";
import IssueOfMaterialModal from "@/Pages/IssueOfMaterial/IssueOfMaterialModal.vue";
import {useTranslation} from "@/Composeables/Translation.js";
import {useInventoryPropertyDisplay} from "@/Composeables/InventoryPropertyDisplay.js";
import InventoryBulkBar from "@/Pages/Inventory/LayoutComponents/InventoryBulkBar.vue";
const InventoryBulkAssignCodesModal = defineAsyncComponent(() => import("@/Pages/Inventory/Identifiers/InventoryBulkAssignCodesModal.vue"));
import InventoryBulkEditModal from "@/Pages/Inventory/LayoutComponents/InventoryBulkEditModal.vue";
import ConfirmDeleteModal from "@/Layouts/Components/ConfirmDeleteModal.vue";
import axios from "axios";
import {failedRequestMessage, showAppToast, toastValidationFailure} from "@/Helper/appToast";
import InventoryScanField from "@/Pages/Inventory/Identifiers/InventoryScanField.vue";
import {useInventoryIdentifiers} from "@/Pages/Inventory/Identifiers/useInventoryIdentifiers.js";
import {allIssuesSelected, togglePageSelection} from "@/Pages/IssueOfMaterial/Components/issueListTools.js";
import {
    INVENTORY_SORT_OPTIONS,
    findInventorySortOption,
    inventoryExportQuery,
    inventoryHitCount,
    sanitizeBasketQuantity,
} from "@/Pages/Inventory/Composables/inventoryListTools.js";

const $t = useTranslation()
const { getArticlePropertyDefinitions } = useInventoryPropertyDisplay()
const { hasAdminRole } = usePermission(usePage().props)

const props = defineProps({
    categories: {
        type: Object,
        required: true
    },
    currentCategory: {
        type: Object,
        required: false,
        default: []
    },
    currentSubCategory: {
        type: Object,
        required: false,
        default: []
    },
    articles: {
        type: Object,
        required: true
    },
    articlesCount: {
        type: Number,
        required: true
    },
    hasActiveFilter: {
        type: Boolean,
        required: false,
        default: false
    },
    filterableProperties: {
        type: Object,
        required: true
    },
    properties: {
        type: Object,
        required: true
    },
    rooms: {
        type: Object,
        required: true
    },
    manufacturers: {
        type: Object,
        required: true
    },
    statuses: {
        type: Object,
        required: true
    },
    countsByStatus: {
        type: Object,
        required: true
    },
    activeStatusId: {
        type: Number,
        required: false,
        default: null
    },
    productBaskets: {
        type: Object,
        required: false,
        default: () => ({})
    },
    tagGroups: {
        type: Object,
        required: false,
        default: () => ({})
    },
    tags: {
        type: Object,
        required: false,
        default: () => ({})
    },
    inventoryGridLayout: {
        type: Boolean,
        required: false,
        default: true
    },
    inventoryHideImages: {
        type: Boolean,
        required: false,
        default: false
    }
})

provide('properties', props.properties)
provide('rooms', props.rooms)
provide('manufacturers', props.manufacturers)
provide('categories', props.categories)
provide('statuses', props.statuses)

// provide tag groups and tags for articles
provide('tagGroups', props.tagGroups)
provide('tags', props.tags)



// Bausteine des dunklen Toolbar-Bands (CI »Bühnenlicht«, Spec §3):
// 30px-Icon-Kacheln weiß-transluzent, Primäraktion als Accent-Kachel,
// Eingabefelder/Listbox-Trigger weiß-transluzent mit hellem Text.
const bandIconButtonClasses =
    'select-none size-[30px] inline-flex items-center justify-center rounded-md bg-white/8 hover:bg-white/16 ' +
    'text-text-inverse transition-[background-color] duration-150 ease-out cursor-pointer';
const bandIconButtonPrimaryClasses =
    'select-none size-[30px] inline-flex items-center justify-center rounded-md bg-accent-500 hover:bg-accent-600 ' +
    'text-text-inverse transition-[background-color] duration-150 ease-out cursor-pointer';
// Listbox-Trigger im Band (Panel bleibt hell); Chevron-Icon hat intern text-text-muted -> per Child-Selektor aufhellen.
const BAND_LISTBOX_BUTTON_CLASS =
    'w-full h-8 flex items-center justify-between text-left rounded-md border px-3 text-sm font-normal ' +
    'bg-white/10 border-white/16 text-text-inverse ' +
    'focus:outline-none focus:ring-1 focus:ring-accent-500 [&_svg]:text-text-inverse!';

const gridLayout = ref(props.inventoryGridLayout)
const hideArticleImages = ref(props.inventoryHideImages)
const enableAddArticleToBasket = ref(false)
const basketAddQuantity = ref(1)
const showProductBasketModal = ref(false)
const showIssueOfMaterialModal = ref(false)
const internOrExternIssue = ref(false)
const showAddEditArticleModal = ref(false);
const showDisplaySettingsModal = ref(false);

const { resetAllFilters, appliedFilters, appliedTagIds, activePresetId } = useInventoryFilters()

/**
 * Sortierung der Übersicht (lebt wie Suche und Status in der URL).
 */
const sortOptions = computed(() => INVENTORY_SORT_OPTIONS.map((option) => ({ ...option, name: $t(option.name) })))
const currentSort = ref({
    // ohne Parameter ist urlParameters ein leeres Array: .sort wäre dann dessen eingebaute Methode
    sort: typeof usePage().props?.urlParameters?.sort === 'string' ? usePage().props.urlParameters.sort : null,
    direction: usePage().props?.urlParameters?.direction ?? null,
})
const selectedSort = computed(() => {
    const option = findInventorySortOption(currentSort.value.sort, currentSort.value.direction)
    return sortOptions.value.find((candidate) => candidate.id === option.id)
})
const onSortChange = (option) => {
    currentSort.value = { sort: option?.sort ?? null, direction: option?.direction ?? null }
    router.reload({
        data: { sort: currentSort.value.sort, direction: currentSort.value.direction, page: 1 },
        preserveScroll: true,
        only: INVENTORY_FILTER_RELOAD_PROPS,
    })
}

// "23 von 138 Artikeln", sobald Suche, Filter, Status oder Kategorie die Liste einschränken
const hitCount = computed(() => inventoryHitCount(props.articles?.total, props.articlesCount))

/**
 * Mehrfachauswahl mit Sammelaktionen. Die Auswahl bleibt über Seiten- und Filterwechsel erhalten.
 */
const canEditArticles = computed(() => can('inventory.create_edit') || hasAdminRole())
const canDeleteArticles = computed(() => can('inventory.delete') || hasAdminRole())
const canSelectArticles = computed(() => canEditArticles.value || canDeleteArticles.value)
const selectedIds = ref({})
const selectedArticleIds = computed(() => Object.keys(selectedIds.value).map(Number))
const selectedCount = computed(() => selectedArticleIds.value.length)
const allOnPageSelected = computed(() => allIssuesSelected(props.articles?.data, selectedIds.value))
const toggleSelection = (id, checked) => {
    if (checked) {
        selectedIds.value[id] = true
    } else {
        delete selectedIds.value[id]
    }
}
const selectPage = (checked) => {
    selectedIds.value = togglePageSelection(props.articles?.data, selectedIds.value, checked)
}

/**
 * Scan in der Übersicht und Link aus einem Code (?open_article=…): öffnet das Artikel-Detail,
 * auch wenn der Artikel nicht auf der geladenen Seite steht.
 */
const { scanningEnabled, printLabels } = useInventoryIdentifiers()
const scannedArticle = ref(null)
const showScannedArticleEdit = ref(false)
const openArticleById = async (articleId) => {
    try {
        const { data } = await axios.get(route('inventory.articles.detail', articleId))
        showScannedArticleEdit.value = false
        scannedArticle.value = data
    } catch (error) {
        showAppToast('error', failedRequestMessage(error, 'The article could not be opened.'))
    }
}
const onScanResolved = (resolved) => openArticleById(resolved.article.id)
const closeScannedArticle = () => {
    showScannedArticleEdit.value = false
    scannedArticle.value = null
}
onMounted(() => {
    const articleId = Number(usePage().props?.urlParameters?.open_article)
    if (Number.isInteger(articleId) && articleId > 0) {
        openArticleById(articleId)
    }
})

const printingLabels = ref(false)
const printSelectedLabels = async () => {
    printingLabels.value = true
    try {
        await printLabels({ article_ids: selectedArticleIds.value })
    } catch (error) {
        showAppToast('error', $t('The labels could not be created.'))
    } finally {
        printingLabels.value = false
    }
}

const reloadAfterBulkChange = () => {
    selectedIds.value = {}
    router.reload({ only: [...INVENTORY_FILTER_RELOAD_PROPS, 'articlesCount'], preserveScroll: true })
}

// Vorhandene Codes der Reihe nach zuordnen; die Auswahl bleibt für den Etikettendruck danach stehen
const showBulkAssignCodes = ref(false)

// Auswahl im öffentlichen Shop zeigen oder ausblenden (die Freigabe der Kategorie bleibt Voraussetzung)
const shopEnabled = computed(() => !!usePage().props.inventoryShopEnabled)
const setShopVisibility = async (visible) => {
    try {
        const { data } = await axios.post(route('inventory-management.articles.bulk-update'), {
            ids: selectedArticleIds.value,
            action: visible ? 'show_in_shop' : 'hide_in_shop',
        })
        showAppToast('success', visible
            ? $t('{count} articles are shown in the shop.', { count: data.updated })
            : $t('{count} articles are hidden in the shop.', { count: data.updated }))
        reloadAfterBulkChange()
    } catch (error) {
        showAppToast('error', failedRequestMessage(error))
    }
}

const bulkEditMode = ref(null)
const onBulkEditDone = () => {
    bulkEditMode.value = null
    reloadAfterBulkChange()
}

const showBulkDeleteModal = ref(false)
const bulkDeleting = ref(false)
const bulkDelete = () => {
    if (bulkDeleting.value) return
    bulkDeleting.value = true
    showBulkDeleteModal.value = false
    axios.post(route('inventory-management.articles.bulk-delete'), { ids: selectedArticleIds.value })
        .then(reloadAfterBulkChange)
        .catch(toastValidationFailure)
        .finally(() => {
            bulkDeleting.value = false
        })
}

// Excel-Export: gefilterte Liste oder nur die Auswahl
const exportArticles = (onlySelection) => {
    window.location.href = route('inventory.articles.export', inventoryExportQuery({
        selectedIds: onlySelection ? selectedArticleIds.value : [],
        categoryId: props.currentCategory?.id ?? null,
        subCategoryId: props.currentSubCategory?.id ?? null,
        search: searchArticleInput.value,
        searchPropertyId: searchPropertyId.value,
        statusId: props.activeStatusId,
        filters: appliedFilters.value,
        tagIds: appliedTagIds.value,
        presetId: activePresetId.value,
        sort: currentSort.value.sort,
        direction: currentSort.value.direction,
    }))
}

// Aktiver Status-Schnellfilter inkl. Name/Farbe (aus countsByStatus) — steuert
// die zusätzliche Statusmengen-Spalte (Liste) bzw. -Zeile (Raster).
const activeStatus = computed(() => {
    if (!props.activeStatusId) {
        return null
    }
    const row = props.countsByStatus?.[props.activeStatusId] ?? props.countsByStatus?.[String(props.activeStatusId)]
    return {
        id: props.activeStatusId,
        name: row?.name ?? $t('Status'),
        color: row?.color ?? null,
    }
})

const activeStatusDotStyle = computed(() => {
    const base = activeStatus.value?.color || '#6B7280'
    return { backgroundColor: base + '55', borderColor: base }
})

/**
 * Suche (+ optionaler Eigenschafts-Scope) in der Funktionsleiste.
 */
const searchArticleInput = ref(usePage().props?.urlParameters?.search ?? '')
const searchPropertyId = ref(
    usePage().props?.urlParameters?.search_property_id
        ? Number(usePage().props.urlParameters.search_property_id)
        : null
)

const propertySearchOptions = computed(() => [
    { id: null, name: $t('All properties') },
    ...(props.properties ?? []),
])
const selectedSearchProperty = computed(() =>
    propertySearchOptions.value.find((p) => p.id === searchPropertyId.value) ?? propertySearchOptions.value[0]
)
const onSearchPropertyChange = (value) => {
    searchPropertyId.value = (value && typeof value === 'object') ? (value.id ?? null) : (value ?? null)
}

// Status und Suche leben nur in der URL (nicht im serverseitigen Filter-State).
// Damit sie beim Kategoriewechsel aktiv bleiben, bekommen Sidebar- und
// Breadcrumb-Links sie als Query-Parameter mit.
const persistentLinkQuery = computed(() => {
    const query = {}
    if (props.activeStatusId) query.status_id = props.activeStatusId
    if ((searchArticleInput.value ?? '').trim() !== '') query.search = searchArticleInput.value
    if (searchPropertyId.value) query.search_property_id = searchPropertyId.value
    if (currentSort.value.sort) {
        query.sort = currentSort.value.sort
        query.direction = currentSort.value.direction
    }
    return query
})

// Programmatischen Wechsel (Reset/Chip-Entfernung) vom User-Tippen
// unterscheiden, damit kein doppelter Reload ausgelöst wird.
let suppressSearchWatch = false

const debouncedSearch = debounce(() => {
    router.reload({
        data: {
            search: searchArticleInput.value,
            search_property_id: searchPropertyId.value,
            // neue Suche beginnt auf Seite 1, sonst bleibt die Liste auf einer hinteren Seite leer
            page: 1,
        },
        preserveScroll: true,
        only: INVENTORY_FILTER_RELOAD_PROPS,
    })
}, 500)

watch([searchArticleInput, searchPropertyId], () => {
    if (suppressSearchWatch) return
    debouncedSearch()
})

const clearSearchLocal = () => {
    suppressSearchWatch = true
    searchArticleInput.value = ''
    searchPropertyId.value = null
    nextTick(() => {
        suppressSearchWatch = false
    })
    debouncedSearch.cancel()
}

// Such-Chip in der Chips-Zeile entfernt -> lokal leeren + Suche zurücksetzen
const onClearSearchChip = () => {
    clearSearchLocal()
    router.reload({
        data: { search: '', search_property_id: null, page: 1 },
        preserveScroll: true,
        only: INVENTORY_FILTER_RELOAD_PROPS,
    })
}

// Reset-Button im Leer-Zustand: alles zurücksetzen (Filter, Tags, Preset,
// Suche, Status) und die lokalen Suchfelder leeren.
const onResetFromEmptyState = () => {
    clearSearchLocal()
    resetAllFilters()
}

const ArticleDetailModal = defineAsyncComponent({
    loader: () => import('@/Pages/Inventory/Components/Article/Modals/ArticleDetailModal.vue'),
})

const AddEditArticleModal = defineAsyncComponent({
    loader: () => import('@/Pages/Inventory/Components/Article/Modals/AddEditArticleModal.vue'),
})

const updateGridLayout = (value) => {
    gridLayout.value = value

    // Persist the preference to the backend
    router.post(route('inventory.update-grid-layout'), {
        inventory_grid_layout: value
    }, {
        preserveScroll: true,
        preserveState: true
    })
}

const updateHideArticleImages = (value) => {
    hideArticleImages.value = value

    // Persist the per-user preference to the backend
    router.post(route('inventory.update-hide-images'), {
        inventory_hide_images: value
    }, {
        preserveScroll: true,
        preserveState: true
    })
}


// Stable, global property order (by id) so union columns keep a consistent order
// across every subcategory of a category. Unknown properties are appended.
const propertyOrderIndex = computed(() => {
    const map = new Map()
    ;(props.properties ?? []).forEach((property, index) => map.set(property.id, index))
    return map
})

const isNumericProperty = (property) => property?.type === 'number' || property?.type === 'year'

// Group articles by category and subcategory for the new list view
const groupedArticles = computed(() => {
    const grouped = {}

    props.articles.data.forEach((article) => {
        const categoryId = article.category?.id || 'no-category'
        const categoryName = article.category?.name || $t('Without Category')
        const subCategoryId = article.sub_category?.id || 'no-subcategory'
        const subCategoryName = article.sub_category?.name || $t('Without Subcategory')

        if (!grouped[categoryId]) {
            grouped[categoryId] = {
                id: categoryId,
                name: categoryName,
                subcategories: {}
            }
        }

        if (!grouped[categoryId].subcategories[subCategoryId]) {
            // Columns come from the category AND subcategory definitions — a
            // subcategory extends its category's properties, it does not replace
            // them. Only properties flagged "Show in article overview"
            // (show_in_list) become columns, mirroring the grid view.
            const definedProperties = [
                ...(article.category?.properties ?? []),
                ...(article.sub_category?.properties ?? []),
            ].filter((property) => property.show_in_list)
            const byId = new Map(definedProperties.map((property) => [property.id, property]))
            grouped[categoryId].subcategories[subCategoryId] = {
                id: subCategoryId,
                name: subCategoryName,
                articles: [],
                properties: [...byId.values()]
            }
        }

        const subcategoryGroup = grouped[categoryId].subcategories[subCategoryId]

        // Also add overview-flagged properties the article carries itself (like the
        // grid view does), so values without a category assignment still get a column.
        for (const property of getArticlePropertyDefinitions(article)) {
            if (property.show_in_list && !subcategoryGroup.properties.some((p) => p.id === property.id)) {
                subcategoryGroup.properties.push(property)
            }
        }

        subcategoryGroup.articles.push(article)
    })

    // Build one shared, ordered column set (union) per category so that identical
    // properties end up in the same column across all its subcategories.
    const orderIndex = propertyOrderIndex.value
    const rank = (property) => (orderIndex.has(property.id) ? orderIndex.get(property.id) : Number.MAX_SAFE_INTEGER)

    Object.values(grouped).forEach((category) => {
        const union = new Map()
        Object.values(category.subcategories).forEach((subcategory) => {
            subcategory.properties.forEach((property) => {
                if (!union.has(property.id)) {
                    union.set(property.id, property)
                }
            })
        })

        category.unionProperties = [...union.values()].sort((a, b) => {
            const rankDiff = rank(a) - rank(b)
            return rankDiff !== 0 ? rankDiff : (a.name || '').localeCompare(b.name || '')
        })
    })

    return grouped
})

const addArticleToBasket = (articleId) => {
    // add article to basket
    router.post(route('inventory.basket.add'), {
        article_id: articleId,
        quantity: sanitizeBasketQuantity(basketAddQuantity.value)
    }, {
        preserveScroll: true,
        // Seitenzustand behalten: der Warenkorb-Modus bleibt an, mehrere Artikel lassen sich nacheinander anklicken
        preserveState: true,
    })
}

const basketArticleCount = computed(() => props.productBaskets?.basket_articles?.length ?? 0)

const findBasketForArticle = (articleId) => {
    if (!props.productBaskets || !props.productBaskets.basket_articles) {
        return null;
    }

    return props.productBaskets.basket_articles.find(basketArticle => basketArticle.article_id === articleId) || null;
}

const closeModalProductBasket = (payload) => {
    showProductBasketModal.value = false;

    if(payload) {
        if (payload.createIssue) {
            internOrExternIssue.value = payload.internOrExternIssue;
            showIssueOfMaterialModal.value = true;
        }
    }
}
</script>

<style scoped>

</style>
