<template>
    <ShopLayout>
        <!-- Band mit Titel, Suche und Filter-Knopf. Auf großen Bildschirmen bleibt es unter der Kopfzeile stehen;
             auf dem Smartphone nicht, dort nähme es zu viel vom Bild -->
        <div class="z-20 -mx-4 bg-surface-canvas px-4 pb-3 pt-1 sm:-mx-6 sm:px-6 lg:sticky lg:top-14">
            <ShopBand :title="shop.title" :description="bandDescription">
                <template #icon><IconHanger class="size-5" stroke-width="1.5" /></template>
                <form class="flex items-center gap-2" role="search" @submit.prevent="applyFilters()">
                    <div class="min-w-0 max-w-md grow">
                        <BaseInput
                            id="shop-search"
                            v-model="search"
                            type="search"
                            :label="$t('Search')"
                            :show-label="false"
                            without-translation
                            :placeholder="$t('Search articles …')"
                            :input-classes="SHOP_BAND_INPUT_CLASSES"
                        />
                    </div>
                    <button type="submit" class="shop-button shop-button-accent px-3!" :aria-label="$t('Search')">
                        <IconSearch class="size-[18px]" stroke-width="1.5" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        class="shop-button shop-button-band lg:hidden"
                        :aria-expanded="filtersOpen"
                        aria-controls="shop-filters"
                        @click="filtersOpen = !filtersOpen"
                    >
                        <IconAdjustmentsHorizontal class="size-[18px]" stroke-width="1.5" aria-hidden="true" />
                        {{ $t('Filter') }}
                        <span v-if="filterCount > 0" class="shop-counter">{{ filterCount }}</span>
                    </button>
                </form>
            </ShopBand>
        </div>

        <div class="grid gap-5 lg:grid-cols-[17rem_1fr] lg:gap-6">
            <aside id="shop-filters" class="self-start lg:sticky lg:top-44" :class="filtersOpen ? '' : 'hidden lg:block'">
                <div class="shop-card divide-y divide-border-hairline">
                    <section class="p-4">
                        <h2 class="shop-overline mb-2.5">{{ $t('Rental period') }}</h2>
                        <ShopPeriodFields
                            id-prefix="shop-period"
                            :start-date="filters.start_date ?? ''"
                            :end-date="filters.end_date ?? ''"
                            clearable
                            @change="onPeriodChange"
                        />
                        <p class="mt-2 text-xs text-text-muted">
                            {{ $t('The availability is shown for this period. Without a period it refers to today.') }}
                        </p>
                    </section>

                    <nav v-if="categories.length" class="p-4" :aria-label="$t('Categories')">
                        <h2 class="shop-overline mb-2">{{ $t('Categories') }}</h2>
                        <ul class="space-y-0.5 text-[13.5px]">
                            <li>
                                <button type="button" :class="categoryClass(!filters.category)" :aria-current="!filters.category ? 'true' : undefined" @click="applyFilters({ category: null, sub_category: null })">
                                    {{ $t('All articles') }}
                                </button>
                            </li>
                            <li v-for="category in categories" :key="category.id">
                                <button
                                    type="button"
                                    :class="categoryClass(filters.category === category.id && !filters.sub_category)"
                                    :aria-current="filters.category === category.id && !filters.sub_category ? 'true' : undefined"
                                    @click="applyFilters({ category: category.id, sub_category: null })"
                                >
                                    {{ category.name }}
                                </button>
                                <ul v-if="filters.category === category.id && category.sub_categories.length" class="ml-3 mt-0.5 space-y-0.5 border-l border-border-subtle pl-2">
                                    <li v-for="subCategory in category.sub_categories" :key="subCategory.id">
                                        <button
                                            type="button"
                                            :class="categoryClass(filters.sub_category === subCategory.id)"
                                            :aria-current="filters.sub_category === subCategory.id ? 'true' : undefined"
                                            @click="applyFilters({ category: category.id, sub_category: subCategory.id })"
                                        >
                                            {{ subCategory.name }}
                                        </button>
                                    </li>
                                </ul>
                            </li>
                        </ul>
                    </nav>

                    <section class="flex min-h-11 items-center px-4 py-2 sm:py-3">
                        <BaseCheckbox
                            id="shop-only-available"
                            :model-value="filters.only_available"
                            :label="$t('Only available articles')"
                            @change="applyFilters({ available: $event ? '1' : null })"
                        />
                    </section>

                    <template v-for="property in filterableProperties" :key="property.id">
                        <fieldset v-if="property.kind === 'selection'" class="p-4">
                            <legend class="shop-overline float-left mb-2.5 w-full">{{ property.name }}</legend>
                            <div class="flex clear-both flex-wrap gap-1.5">
                                <button
                                    v-for="value in property.values"
                                    :key="value"
                                    type="button"
                                    class="min-h-11 rounded-full border px-3.5 text-sm font-medium sm:min-h-[26px] sm:px-2.5 sm:text-[11.5px]"
                                    :class="filters.properties[property.id] === value
                                        ? 'shop-selected'
                                        : 'border-border-subtle bg-surface-sunken text-text-muted hover:border-border'"
                                    :aria-pressed="filters.properties[property.id] === value"
                                    @click="toggleProperty(property.id, value)"
                                >
                                    {{ value }}
                                </button>
                            </div>
                        </fieldset>
                        <!-- Zahlenfelder (Maße): Bereich von/bis, die vorhandenen Werte stehen als Anhaltspunkt im Feld -->
                        <fieldset v-else class="p-4">
                            <legend class="shop-overline float-left mb-2.5 w-full">{{ property.name }}</legend>
                            <form class="clear-both flex items-end gap-2" @submit.prevent="applyRange(property)">
                                <BaseInput
                                    :id="'shop-range-min-' + property.id"
                                    v-model="rangeInputs[property.id].min"
                                    inputmode="decimal"
                                    :label="$t('from')"
                                    without-translation
                                    :placeholder="formatNumber(property.min)"
                                    :input-classes="SHOP_INPUT_CLASSES"
                                    @change="applyRange(property)"
                                />
                                <BaseInput
                                    :id="'shop-range-max-' + property.id"
                                    v-model="rangeInputs[property.id].max"
                                    inputmode="decimal"
                                    :label="$t('to')"
                                    without-translation
                                    :placeholder="formatNumber(property.max)"
                                    :input-classes="SHOP_INPUT_CLASSES"
                                    @change="applyRange(property)"
                                />
                                <button type="submit" class="sr-only">{{ $t('Apply') }}</button>
                            </form>
                        </fieldset>
                    </template>

                    <div class="p-4 lg:hidden">
                        <button type="button" class="shop-button shop-button-primary w-full" @click="showResults">
                            {{ $t('Show {count} articles', { count: articles.total }) }}
                        </button>
                    </div>
                </div>
            </aside>

            <section ref="results" class="scroll-mt-16 lg:scroll-mt-48" :aria-busy="loading">
                <div class="mb-3 flex flex-wrap items-center gap-x-2 gap-y-2">
                    <p class="mr-1 text-[13px] text-text-muted tabular-nums" aria-live="polite">
                        {{ articles.total === 1 ? $t('1 article') : $t('{count} articles', { count: articles.total }) }}
                    </p>
                    <!-- Gesetzte Filter als entfernbare Marken: sichtbar, auch wenn die Filter eingeklappt sind -->
                    <button
                        v-for="chip in activeChips"
                        :key="chip.key"
                        type="button"
                        class="shop-selected inline-flex min-h-11 items-center gap-1 rounded-full border pl-3.5 pr-2.5 text-sm font-medium sm:min-h-[26px] sm:pl-2.5 sm:pr-1.5 sm:text-[11.5px]"
                        :aria-label="$t('Remove filter {name}', { name: chip.label })"
                        @click="chip.remove"
                    >
                        {{ chip.label }}
                        <IconX class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                    </button>
                    <button v-if="activeChips.length > 1" type="button" class="shop-link inline-flex min-h-11 items-center text-sm sm:min-h-0 sm:text-xs" @click="resetFilters">
                        {{ $t('Reset filters') }}
                    </button>
                    <!-- Sortierung: zwei Knöpfe statt eines Auswahlfelds, beide Möglichkeiten sind sofort sichtbar -->
                    <div class="ml-auto inline-flex rounded-md border border-border-subtle bg-surface p-0.5" role="group" :aria-label="$t('Sort order')">
                        <button
                            v-for="option in sortOptions"
                            :key="option.value"
                            type="button"
                            class="min-h-10 rounded px-3 text-sm sm:min-h-7 sm:px-2.5 sm:text-xs"
                            :class="filters.sort === option.value ? 'shop-selected font-medium' : 'text-text-muted hover:bg-surface-hover'"
                            :aria-pressed="filters.sort === option.value"
                            @click="applyFilters({ sort: option.value === 'name' ? null : option.value })"
                        >
                            {{ $t(option.label) }}
                        </button>
                    </div>
                </div>

                <!-- Schnellwahl: Eigenschaften, die das Haus dafür markiert hat (z. B. Konfektionsgröße) -->
                <div v-for="property in quickFilters" :key="'quick-' + property.id" class="mb-3 flex items-center gap-2 overflow-x-auto pb-1">
                    <span class="shop-overline shrink-0">{{ property.name }}</span>
                    <button
                        v-for="value in property.values"
                        :key="value"
                        type="button"
                        class="min-h-11 shrink-0 rounded-full border px-3.5 text-sm font-medium sm:min-h-[26px] sm:px-2.5 sm:text-[11.5px]"
                        :class="filters.properties[property.id] === value
                            ? 'shop-selected'
                            : 'border-border-subtle bg-surface text-text-muted hover:border-border'"
                        :aria-pressed="filters.properties[property.id] === value"
                        @click="toggleProperty(property.id, value)"
                    >
                        {{ value }}
                    </button>
                </div>

                <div
                    v-if="articles.data.length"
                    class="grid grid-cols-2 gap-3 transition-opacity duration-150 motion-reduce:transition-none sm:gap-4 md:grid-cols-3 xl:grid-cols-4"
                    :class="loading ? 'opacity-50' : ''"
                >
                    <ShopArticleCard v-for="article in articles.data" :key="article.id" :article="article" :period="filters" />
                </div>
                <div v-else class="rounded-lg border-2 border-dashed border-border px-6 py-10 text-center">
                    <IconHanger class="mx-auto mb-3 size-6 text-text-subtle" stroke-width="1.5" aria-hidden="true" />
                    <h2 class="font-lexend text-[15px] font-semibold text-text">
                        {{ hasActiveFilters ? $t('No articles found for this selection.') : $t('There are no articles in the shop yet.') }}
                    </h2>
                    <button v-if="hasActiveFilters" type="button" class="shop-button shop-button-secondary mt-4" @click="resetFilters">
                        {{ $t('Reset filters') }}
                    </button>
                </div>

                <nav v-if="articles.last_page > 1" class="mt-6 flex items-center justify-between gap-4" :aria-label="$t('Pagination')">
                    <Link v-if="articles.prev_page_url" :href="articles.prev_page_url" class="shop-button shop-button-secondary" @success="scrollToResults">
                        <IconChevronLeft class="size-4" stroke-width="1.5" aria-hidden="true" />
                        {{ $t('Previous') }}
                    </Link>
                    <span v-else></span>
                    <span class="text-[13px] tabular-nums text-text-muted">
                        {{ $t('Page {current} of {last}', { current: articles.current_page, last: articles.last_page }) }}
                    </span>
                    <Link v-if="articles.next_page_url" :href="articles.next_page_url" class="shop-button shop-button-secondary" @success="scrollToResults">
                        {{ $t('Next') }}
                        <IconChevronRight class="size-4" stroke-width="1.5" aria-hidden="true" />
                    </Link>
                    <span v-else></span>
                </nav>
            </section>
        </div>
    </ShopLayout>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import { IconAdjustmentsHorizontal, IconChevronLeft, IconChevronRight, IconHanger, IconSearch, IconX } from '@tabler/icons-vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import ShopLayout from './Layout/ShopLayout.vue'
import ShopBand from './Layout/ShopBand.vue'
import ShopArticleCard from './Components/ShopArticleCard.vue'
import ShopPeriodFields from './Components/ShopPeriodFields.vue'
import { useShopCart } from './Composables/useShopCart.js'
import { SHOP_BAND_INPUT_CLASSES, SHOP_INPUT_CLASSES, activeFilterCount, normalizeRange, rangeLabel } from './Composables/shopUi.js'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { useTranslation } from '@/Composeables/Translation.js'

defineOptions({ name: 'ShopCatalog' })

const props = defineProps({
    articles: { type: Object, required: true },
    categories: { type: Array, required: true },
    filterableProperties: { type: Array, required: true },
    filters: { type: Object, required: true },
    period: { type: Object, required: true },
})

const $t = useTranslation()
const { formatDate, formatNumber: formatInstanceNumber } = useInstanceFormat()
// Maße nur mit den Nachkommastellen, die sie haben: 96 statt 96,00, aber 112,5
const formatNumber = (value) => formatInstanceNumber(value, Math.min(2, (String(Number(value)).split('.')[1] ?? '').length))
const shop = computed(() => usePage().props.shop)
const { cart, setPeriod } = useShopCart()

const search = ref(props.filters.search ?? '')
const filtersOpen = ref(false)
const loading = ref(false)
const results = ref(null)

// Zurück/Vor im Browser ändert die Filter ohne neues Laden der Seite: Suchfeld nachführen
watch(() => props.filters.search, (value) => { search.value = value ?? '' })

const currentQuery = (changes = {}) => {
    const merged = {
        search: search.value.trim(),
        category: props.filters.category,
        sub_category: props.filters.sub_category,
        start_date: props.filters.start_date,
        end_date: props.filters.end_date,
        properties: { ...props.filters.properties },
        ranges: { ...props.filters.ranges },
        sort: props.filters.sort === 'name' ? null : props.filters.sort,
        available: props.filters.only_available ? '1' : null,
        ...changes,
    }
    // leere Werte nicht in die Adresse schreiben
    return Object.fromEntries(Object.entries(merged).filter(([, value]) => {
        if (value && typeof value === 'object') {
            return Object.keys(value).length > 0
        }
        return value !== null && value !== undefined && value !== ''
    }))
}

const applyFilters = (changes = {}) => {
    router.get(route('shop.index'), currentQuery(changes), { preserveScroll: true, preserveState: true, replace: true })
}

const onPeriodChange = ({ start_date: startDate, end_date: endDate }) => {
    setPeriod(startDate, endDate)
    applyFilters({ start_date: startDate, end_date: endDate })
}

const toggleProperty = (propertyId, value) => {
    const properties = { ...props.filters.properties }
    if (properties[propertyId] === value) {
        delete properties[propertyId]
    } else {
        properties[propertyId] = value
    }
    applyFilters({ properties })
}

// Zahlenfilter: Eingaben je Eigenschaft; Zurück/Vor im Browser und entfernte Marken führen die Felder nach
const rangeInputs = reactive({})
const syncRangeInputs = () => {
    for (const property of props.filterableProperties) {
        if (property.kind === 'range') {
            const range = props.filters.ranges[property.id] ?? {}
            rangeInputs[property.id] = { min: range.min ?? '', max: range.max ?? '' }
        }
    }
}
syncRangeInputs()
watch(() => [props.filters.ranges, props.filterableProperties], syncRangeInputs)

const applyRange = (property) => {
    const ranges = { ...props.filters.ranges }
    const range = normalizeRange(rangeInputs[property.id].min, rangeInputs[property.id].max)
    if (range) {
        ranges[property.id] = range
    } else {
        delete ranges[property.id]
    }
    // unverändert (z. B. Feld nur verlassen): nicht neu laden
    if (JSON.stringify(ranges) !== JSON.stringify(props.filters.ranges)) {
        applyFilters({ ranges })
    } else {
        syncRangeInputs()
    }
}
const removeRange = (propertyId) => {
    const ranges = { ...props.filters.ranges }
    delete ranges[propertyId]
    applyFilters({ ranges })
}

const sortOptions = [
    { value: 'name', label: 'A to Z' },
    { value: 'newest', label: 'Newest first' },
]

const quickFilters = computed(() => props.filterableProperties
    .filter((property) => property.kind === 'selection' && property.quick && property.values.length))

const filterCount = computed(() => activeFilterCount(props.filters))
const hasActiveFilters = computed(() => filterCount.value > 0 || !!props.filters.search)

const resetFilters = () => {
    search.value = ''
    setPeriod('', '')
    applyFilters({
        search: '', category: null, sub_category: null, properties: {}, ranges: {}, available: null,
        start_date: null, end_date: null,
    })
}

const activeChips = computed(() => {
    const chips = []
    if (props.filters.search) {
        chips.push({
            key: 'search',
            label: '„' + props.filters.search + '“',
            remove: () => { search.value = ''; applyFilters({ search: '' }) },
        })
    }
    if (props.filters.start_date) {
        chips.push({
            key: 'period',
            label: props.filters.start_date === props.filters.end_date
                ? formatDate(props.filters.start_date)
                : formatDate(props.filters.start_date) + ' – ' + formatDate(props.filters.end_date),
            remove: () => onPeriodChange({ start_date: '', end_date: '' }),
        })
    }
    const category = props.categories.find((candidate) => candidate.id === props.filters.category)
    if (category) {
        const subCategory = category.sub_categories.find((candidate) => candidate.id === props.filters.sub_category)
        chips.push({
            key: 'category',
            label: subCategory ? category.name + ' · ' + subCategory.name : category.name,
            remove: () => applyFilters({ category: null, sub_category: null }),
        })
    }
    if (props.filters.only_available) {
        chips.push({
            key: 'available',
            label: $t('Only available articles'),
            remove: () => applyFilters({ available: null }),
        })
    }
    for (const property of props.filterableProperties) {
        const value = props.filters.properties[property.id]
        if (value !== undefined) {
            chips.push({
                key: 'property-' + property.id,
                label: property.name + ': ' + value,
                remove: () => toggleProperty(property.id, value),
            })
        }
        const range = props.filters.ranges[property.id]
        if (range) {
            chips.push({
                key: 'range-' + property.id,
                label: property.name + ': ' + rangeLabel(range, formatNumber, { from: $t('from'), to: $t('to') }),
                remove: () => removeRange(property.id),
            })
        }
    }
    return chips
})

const categoryClass = (active) => [
    'flex min-h-11 w-full items-center rounded-md border px-2.5 text-left sm:min-h-8',
    active ? 'shop-selected font-medium' : 'border-transparent text-text hover:bg-surface-hover',
]

// Zeile unter dem Titel im Band: die Einleitung aus den Einstellungen, sonst ein kurzer Hinweis zum Ablauf
const bandDescription = computed(() => shop.value.intro_text
    || $t('Browse the articles, collect them in the cart and send a request.'))

const scrollToResults = () => results.value?.scrollIntoView({ block: 'start' })
const showResults = () => {
    filtersOpen.value = false
    scrollToResults()
}

// Rückweg von der Artikelseite: dieselbe Auswahl und Seite wie zuvor
const rememberCatalogUrl = () => {
    try {
        window.sessionStorage.setItem('artwork-shop-catalog-url', window.location.pathname + window.location.search)
    } catch (error) {
        // ohne Speicher führt der Rückweg zur ungefilterten Übersicht
    }
}

let removeStartListener = null
let removeFinishListener = null
onMounted(() => {
    removeStartListener = router.on('start', () => { loading.value = true })
    removeFinishListener = router.on('finish', () => {
        loading.value = false
        rememberCatalogUrl()
    })
    rememberCatalogUrl()

    if (props.filters.start_date) {
        // ein Zeitraum aus der Adresse (geteilter Link) gilt ab jetzt auch für den Warenkorb
        setPeriod(props.filters.start_date, props.filters.end_date)
    } else if (cart.value.start_date) {
        // der im Warenkorb gemerkte Zeitraum gilt für den ganzen Shop, auch ohne Angabe in der Adresse
        applyFilters({ start_date: cart.value.start_date, end_date: cart.value.end_date ?? cart.value.start_date })
    }
})
onBeforeUnmount(() => {
    removeStartListener?.()
    removeFinishListener?.()
})
</script>
