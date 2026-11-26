<template>
    <ShopLayout :title="article.name">
        <ShopBand
            :title="article.name"
            :description="[article.category, article.sub_category].filter(Boolean).join(' · ')"
        >
            <template #icon><IconHanger class="size-5" stroke-width="1.5" /></template>
            <template #actions>
                <Link :href="backUrl" class="shop-button shop-button-band">
                    <IconChevronLeft class="size-4" stroke-width="1.5" aria-hidden="true" />
                    <span class="hidden sm:inline">{{ $t('Back to the overview') }}</span>
                    <span class="sm:hidden">{{ $t('Back') }}</span>
                </Link>
            </template>
        </ShopBand>

        <div class="mt-4 grid gap-4 md:grid-cols-2 md:gap-6">
            <!-- Bilder: großes Bild, darunter die Bildleiste; ein Klick vergrößert -->
            <div class="shop-card self-start overflow-hidden p-3">
                <button
                    v-if="activeImage"
                    type="button"
                    class="group relative block aspect-[4/5] w-full cursor-zoom-in overflow-hidden rounded-md bg-surface-sunken md:aspect-auto md:h-[min(70vh,600px)]"
                    :aria-label="$t('Enlarge image')"
                    @click="viewerOpen = true"
                >
                    <img :src="'/storage/' + activeImage.image" :alt="imageAlt(activeImage)" class="size-full object-contain" />
                    <span class="absolute bottom-2.5 right-2.5 inline-flex size-10 items-center justify-center rounded-md border border-border-subtle bg-surface text-text-muted shadow-raised group-hover:text-text">
                        <IconZoomIn class="size-5" stroke-width="1.5" aria-hidden="true" />
                    </span>
                </button>
                <div v-else class="flex aspect-[4/5] w-full items-center justify-center rounded-md bg-surface-sunken text-border md:aspect-auto md:h-[min(70vh,600px)]">
                    <IconHanger class="size-14" stroke-width="1" aria-hidden="true" />
                </div>
                <div v-if="article.images.length > 1" class="mt-3 flex gap-2 overflow-x-auto pb-1">
                    <button
                        v-for="(image, index) in article.images"
                        :key="image.image"
                        type="button"
                        class="relative size-16 shrink-0 overflow-hidden rounded-md border-2 bg-surface-sunken sm:size-[72px]"
                        :class="index === activeIndex ? 'border-[var(--shop-secondary)]' : 'border-transparent hover:border-border'"
                        :aria-label="roleLabel(image) || $t('Show image {number}', { number: index + 1 })"
                        :aria-pressed="index === activeIndex"
                        @click="activeIndex = index"
                    >
                        <img :src="'/storage/' + image.thumbnail" alt="" loading="lazy" class="size-full object-cover" />
                        <!-- Ansicht des Bilds (Vorderseite, Rückseite …), wenn sie gepflegt ist -->
                        <span v-if="roleLabel(image)" class="absolute inset-x-0 bottom-0 truncate bg-black/60 px-1 py-0.5 text-center text-[10px] font-medium leading-tight text-white">
                            {{ roleLabel(image) }}
                        </span>
                    </button>
                </div>
            </div>

            <!-- Angaben rechts daneben, auf dem Smartphone darunter -->
            <div class="space-y-4">
                <div class="shop-card">
                    <div class="shop-card-header flex items-baseline justify-between gap-4">
                        <h2 class="font-lexend text-[15px] font-semibold text-text">{{ $t('Rent') }}</h2>
                        <ShopPrice v-if="article.price" :price="article.price" class="text-lg" />
                    </div>
                    <div class="space-y-4 p-4">
                        <div>
                            <h3 class="shop-overline mb-2">{{ $t('Rental period') }}</h3>
                            <ShopPeriodFields
                                id-prefix="shop-article-period"
                                :start-date="hasExplicitPeriod ? period.start_date : ''"
                                :end-date="hasExplicitPeriod ? period.end_date : ''"
                                clearable
                                @change="onPeriodChange"
                            />
                        </div>
                        <!-- Kalender: zeigt je Tag, ob der Artikel frei ist; ein Tipp auf Tage wählt den Zeitraum -->
                        <div class="border-t border-border-hairline pt-4">
                            <h3 class="shop-overline mb-1">{{ $t('Availability') }}</h3>
                            <ShopAvailabilityCalendar
                                :article-id="article.id"
                                :start-date="hasExplicitPeriod ? period.start_date : ''"
                                :end-date="hasExplicitPeriod ? period.end_date : ''"
                                @change="onPeriodChange"
                            />
                        </div>
                        <div class="transition-opacity duration-150 motion-reduce:transition-none" :class="loading ? 'opacity-50' : ''" aria-live="polite">
                            <ShopAvailability :availability="article.availability" />
                            <p class="mt-1 text-xs text-text-muted">{{ periodHint }}</p>
                        </div>
                        <!-- per Code gescannt: genau dieses Stück geht in den Warenkorb -->
                        <p v-if="scannedPiece" class="rounded-md border border-border-subtle bg-surface-sunken px-3 py-2 text-[13px] text-text">
                            {{ $t('Scanned piece: {name}', { name: scannedPiece.name }) }}
                        </p>
                        <div class="flex flex-wrap items-center gap-3 border-t border-border-hairline pt-4">
                            <ShopQuantityStepper id="shop-article-quantity" v-model="quantity" :label="$t('Quantity')" />
                            <button type="button" class="shop-button shop-button-accent grow px-5!" @click="addToCart">
                                <IconShoppingBagPlus class="size-4" stroke-width="1.75" aria-hidden="true" />
                                {{ $t('Add to cart') }}
                            </button>
                        </div>
                        <p v-if="article.availability.available > 0 && quantity > article.availability.available" class="text-xs text-danger">
                            {{ $t('You are requesting more than is available in this period.') }}
                        </p>
                        <p v-if="inCart > 0" class="flex flex-wrap items-center gap-x-1.5 rounded-md border border-success-border bg-success-surface px-3 py-2 text-[13px] text-success" aria-live="polite">
                            <IconCheck class="size-4 shrink-0" stroke-width="2" aria-hidden="true" />
                            {{ $t('In cart ({count})', { count: inCart }) }}
                            <Link :href="route('shop.cart')" class="ml-auto font-medium underline underline-offset-2">{{ $t('Go to cart') }}</Link>
                        </p>
                        <!-- Vor Ort im Fundus: nach dem Hinzufügen gleich das nächste Stück scannen -->
                        <button v-if="inCart > 0 && scanAvailable" type="button" class="shop-button shop-button-secondary w-full" @click="openScan">
                            <IconScan class="size-4" stroke-width="1.5" aria-hidden="true" />
                            {{ $t('Scan the next code') }}
                        </button>
                    </div>
                </div>

                <div v-if="article.description || article.properties.length" class="shop-card">
                    <div class="shop-card-header">
                        <h2 class="font-lexend text-[15px] font-semibold text-text">{{ $t('Details') }}</h2>
                    </div>
                    <p v-if="article.description" class="whitespace-pre-line break-words p-4 text-sm text-text">{{ article.description }}</p>
                    <dl v-if="article.properties.length" class="divide-y divide-border-hairline text-[13.5px]" :class="article.description ? 'border-t border-border-hairline' : ''">
                        <div v-for="property in article.properties" :key="property.id" class="flex justify-between gap-6 px-4 py-2.5">
                            <dt class="min-w-0 break-words text-text-muted">{{ property.name }}</dt>
                            <dd class="min-w-0 break-words text-right font-medium text-text">{{ displayValue(property) }}</dd>
                        </div>
                    </dl>
                </div>
            </div>
        </div>

        <section v-if="related.length" class="mt-8" :aria-labelledby="'shop-related-heading'">
            <h2 id="shop-related-heading" class="mb-3 font-lexend text-[15px] font-semibold text-text">
                {{ article.sub_category || article.category
                    ? $t('More from {category}', { category: article.sub_category || article.category })
                    : $t('More articles') }}
            </h2>
            <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-4">
                <ShopArticleCard
                    v-for="other in related"
                    :key="other.id"
                    :article="other"
                    :period="hasExplicitPeriod ? period : {}"
                    heading="h3"
                />
            </div>
        </section>

        <ShopImageViewer
            v-if="viewerOpen"
            v-model:index="activeIndex"
            :images="article.images"
            :alt="article.name"
            :captions="article.images.map(roleLabel)"
            @close="viewerOpen = false"
        />
    </ShopLayout>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import { IconCheck, IconChevronLeft, IconHanger, IconScan, IconShoppingBagPlus, IconZoomIn } from '@tabler/icons-vue'
import ShopLayout from './Layout/ShopLayout.vue'
import ShopBand from './Layout/ShopBand.vue'
import ShopArticleCard from './Components/ShopArticleCard.vue'
import ShopAvailability from './Components/ShopAvailability.vue'
import ShopAvailabilityCalendar from './Components/ShopAvailabilityCalendar.vue'
import ShopImageViewer from './Components/ShopImageViewer.vue'
import ShopPeriodFields from './Components/ShopPeriodFields.vue'
import ShopPrice from './Components/ShopPrice.vue'
import ShopQuantityStepper from './Components/ShopQuantityStepper.vue'
import { useShopCart } from './Composables/useShopCart.js'
import { IMAGE_ROLE_LABELS } from './Composables/shopUi.js'
import { rememberScannedPiece, scannedPieceFor } from './Composables/shopScan.js'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { useTranslation } from '@/Composeables/Translation.js'

defineOptions({ name: 'ShopArticle' })

const props = defineProps({
    article: { type: Object, required: true },
    period: { type: Object, required: true },
    hasExplicitPeriod: { type: Boolean, default: false },
    related: { type: Array, default: () => [] },
})

const $t = useTranslation()
const { formatDate } = useInstanceFormat()
const { add, addPiece, quantityOf, cart, setPeriod } = useShopCart()

const activeIndex = ref(0)
const activeImage = computed(() => props.article.images[activeIndex.value] ?? null)
const viewerOpen = ref(false)
const quantity = ref(1)
const loading = ref(false)
const inCart = computed(() => quantityOf(props.article.id))

const periodHint = computed(() => {
    if (!props.hasExplicitPeriod) {
        return $t('As of today. Choose a period to check other dates.')
    }
    return props.period.start_date === props.period.end_date
        ? $t('For {date}.', { date: formatDate(props.period.start_date) })
        : $t('For the period {start} to {end}.', { start: formatDate(props.period.start_date), end: formatDate(props.period.end_date) })
})

const roleLabel = (image) => (image.role && IMAGE_ROLE_LABELS[image.role] ? $t(IMAGE_ROLE_LABELS[image.role]) : '')
const imageAlt = (image) => (roleLabel(image) ? props.article.name + ', ' + roleLabel(image) : props.article.name)

const scanAvailable = computed(() => (usePage().props.shop?.scan_types ?? []).length > 0)
const openScan = () => window.dispatchEvent(new CustomEvent('shop:open-scan'))

// zuletzt gescanntes Einzelstück dieses Artikels (aus dem Scan-Dialog)
const scannedPiece = ref(scannedPieceFor(props.article.id))

const addToCart = () => {
    if (scannedPiece.value) {
        // das gescannte Stück zählt als eines; eine höhere Menge kommt obendrauf
        addPiece(props.article.id, scannedPiece.value)
        if (quantity.value > 1) {
            add(props.article.id, quantity.value - 1)
        }
        rememberScannedPiece(props.article.id, null)
        scannedPiece.value = null
    } else {
        add(props.article.id, quantity.value)
    }
    quantity.value = 1
}

// Der Zeitraum gilt für den ganzen Shop: hier gewählt, wird er im Warenkorb und in der Übersicht weiterverwendet
const loadPeriod = (startDate, endDate) => {
    router.get(
        route('shop.articles.show', props.article.id),
        startDate ? { start_date: startDate, end_date: endDate } : {},
        { preserveScroll: true, preserveState: true, replace: true, only: ['article', 'related', 'period', 'hasExplicitPeriod'] }
    )
}
const onPeriodChange = ({ start_date: startDate, end_date: endDate }) => {
    setPeriod(startDate, endDate)
    loadPeriod(startDate, endDate)
}

// Rückweg in die Übersicht mit derselben Auswahl und Seite wie zuvor
const backUrl = computed(() => {
    try {
        const remembered = window.sessionStorage.getItem('artwork-shop-catalog-url')
        if (remembered && remembered.startsWith(new URL(route('shop.index')).pathname)) {
            return remembered
        }
    } catch (error) {
        // ohne Speicher geht es zur ungefilterten Übersicht
    }
    return route('shop.index')
})

const displayValue = (property) => {
    if (property.type === 'checkbox') {
        return property.value ? $t('Yes') : $t('No')
    }
    return property.type === 'date' ? formatDate(property.value) : property.value
}

let removeStartListener = null
let removeFinishListener = null
onMounted(() => {
    removeStartListener = router.on('start', () => { loading.value = true })
    removeFinishListener = router.on('finish', () => { loading.value = false })

    if (props.hasExplicitPeriod) {
        // Der Zeitraum aus der Adresse (aus der Übersicht oder einem geteilten Link) gilt ab jetzt auch für
        // den Warenkorb, sonst zeigte die Seite einen anderen Zeitraum als die Anfrage sendet
        setPeriod(props.period.start_date, props.period.end_date)
    } else if (cart.value.start_date) {
        // direkt geöffnet (z. B. per Scan): den bereits gewählten Zeitraum anwenden
        loadPeriod(cart.value.start_date, cart.value.end_date ?? cart.value.start_date)
    }
})
onBeforeUnmount(() => {
    removeStartListener?.()
    removeFinishListener?.()
})
</script>
