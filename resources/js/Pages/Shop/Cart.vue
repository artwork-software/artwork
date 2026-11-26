<template>
    <ShopLayout :title="$t('Cart')">
        <ShopBand :title="$t('Cart')" :description="$t('Check your selection and send the request.')">
            <template #icon><IconShoppingBag class="size-5" stroke-width="1.5" /></template>
            <template #actions>
                <Link :href="route('shop.index')" class="shop-button shop-button-band">
                    <IconPlus class="size-4" stroke-width="1.5" aria-hidden="true" />
                    <span class="hidden sm:inline">{{ $t('Add more articles') }}</span>
                    <span class="sm:hidden">{{ $t('Articles') }}</span>
                </Link>
            </template>
        </ShopBand>

        <div v-if="loading" class="mt-4 space-y-3 animate-pulse" aria-hidden="true">
            <div class="h-24 rounded-lg bg-border-hairline"></div>
            <div class="h-24 rounded-lg bg-border-hairline"></div>
        </div>

        <div v-else-if="loadFailed" class="mt-4 rounded-lg border-2 border-dashed border-border px-6 py-10 text-center">
            <h2 class="font-lexend text-[15px] font-semibold text-text">{{ $t('The cart could not be loaded.') }}</h2>
            <button type="button" class="shop-button shop-button-secondary mt-4" @click="loadArticles()">{{ $t('Try again') }}</button>
        </div>

        <div v-else-if="!rows.length" class="mt-4 rounded-lg border-2 border-dashed border-border px-6 py-10 text-center">
            <IconShoppingBag class="mx-auto mb-3 size-6 text-text-subtle" stroke-width="1.5" aria-hidden="true" />
            <h2 class="font-lexend text-[15px] font-semibold text-text">{{ $t('Your cart is empty.') }}</h2>
            <Link :href="route('shop.index')" class="shop-button shop-button-primary mt-4">{{ $t('Browse articles') }}</Link>
        </div>

        <div v-else class="mt-4 grid gap-4 lg:grid-cols-[1fr_24rem] lg:gap-6">
            <section class="shop-card self-start" :aria-label="$t('Articles in the cart')">
                <div class="shop-card-header flex items-center justify-between gap-3">
                    <h2 class="font-lexend text-[15px] font-semibold text-text">{{ $t('Articles') }}</h2>
                    <span class="text-xs tabular-nums text-text-muted">{{ rows.length }}</span>
                </div>
                <ul class="divide-y divide-border-hairline">
                    <li v-for="row in rows" :key="row.article.id" class="flex gap-3 p-4">
                        <Link :href="route('shop.articles.show', row.article.id)" class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-md bg-surface-sunken text-border sm:size-20" tabindex="-1" aria-hidden="true">
                            <img v-if="row.article.images.length" :src="'/storage/' + row.article.images[0].thumbnail" alt="" class="size-full object-cover" />
                            <IconHanger v-else class="size-7" stroke-width="1" />
                        </Link>
                        <div class="min-w-0 grow">
                            <div class="flex items-start justify-between gap-2">
                                <Link :href="route('shop.articles.show', row.article.id)" class="min-w-0 break-words font-lexend text-[15px] font-semibold leading-snug text-text hover:underline">
                                    {{ row.article.name }}
                                </Link>
                                <button
                                    type="button"
                                    class="-mr-2 -mt-2 inline-flex size-11 shrink-0 items-center justify-center rounded-md text-text-subtle hover:bg-danger-surface hover:text-danger"
                                    :aria-label="$t('Remove {name} from cart', { name: row.article.name })"
                                    @click="remove(row.article.id)"
                                >
                                    <IconTrash class="size-[18px]" stroke-width="1.5" aria-hidden="true" />
                                </button>
                            </div>
                            <div class="-mt-1.5"><ShopPrice :price="row.article.price" /></div>
                            <!-- im Fundus gescannte Einzelstücke dieses Artikels -->
                            <p v-if="row.pieces.length" class="mt-1 text-xs text-text-muted">
                                {{ $t('Scanned: {pieces}', { pieces: row.pieces.map((piece) => piece.name).join(', ') }) }}
                            </p>
                            <div class="mt-1.5 transition-opacity duration-150 motion-reduce:transition-none" :class="refreshing ? 'opacity-50' : ''">
                                <ShopAvailability :availability="row.article.availability" />
                            </div>
                            <p v-if="row.article.availability.available > 0 && row.quantity > row.article.availability.available" class="mt-1 text-xs text-danger">
                                {{ $t('You are requesting more than is available in this period.') }}
                            </p>
                            <div class="mt-3">
                                <ShopQuantityStepper
                                    :id="'shop-cart-quantity-' + row.article.id"
                                    :model-value="row.quantity"
                                    :label="$t('Quantity of {name}', { name: row.article.name })"
                                    @update:model-value="setQuantity(row.article.id, $event)"
                                />
                            </div>
                        </div>
                    </li>
                </ul>
                <div class="border-t border-border-subtle px-4 py-3">
                    <button type="button" class="shop-link inline-flex min-h-11 items-center gap-1.5 text-sm sm:min-h-0" @click="copyShareLink">
                        <IconShare class="size-4" stroke-width="1.5" aria-hidden="true" />
                        {{ shareCopied ? $t('Link copied') : $t('Copy a link to this selection') }}
                    </button>
                    <p class="text-xs text-text-muted">{{ $t('Whoever opens the link gets these articles in their own cart, for example to check the selection together.') }}</p>
                </div>
                <div class="rounded-b-lg border-t border-border-subtle bg-surface-sunken p-4">
                    <p v-if="needsPeriodForEstimate" class="text-[13px] text-text-muted">
                        {{ $t('Choose the rental period to see the estimated price.') }}
                    </p>
                    <p v-if="estimate !== null" class="flex items-baseline justify-between gap-4">
                        <span class="text-[13.5px] text-text">{{ $t('Estimated rental price') }}</span>
                        <span class="font-lexend text-lg font-semibold tabular-nums text-text">{{ formatCurrency(estimate) }}</span>
                    </p>
                    <p v-if="estimate !== null && unpricedCount > 0" class="mt-1 text-xs text-text-muted">
                        {{ unpricedCount === 1
                            ? $t('One article has no listed price and is not included.')
                            : $t('{count} articles have no listed price and are not included.', { count: unpricedCount }) }}
                    </p>
                    <p class="text-xs text-text-muted" :class="estimate !== null || needsPeriodForEstimate ? 'mt-2' : ''">
                        {{ $t('The request is not binding and does not reserve the articles. You will receive a reply with the final price.') }}
                    </p>
                </div>
            </section>

            <form ref="formElement" class="shop-card self-start" novalidate @submit.prevent="submit">
                <div class="shop-card-header">
                    <h2 class="font-lexend text-[15px] font-semibold text-text">{{ $t('Send request') }}</h2>
                </div>
                <div class="space-y-4 p-4">
                    <div
                        v-if="errorSummary.length"
                        ref="errorBox"
                        class="rounded-md border border-danger-border bg-danger-surface p-3 text-[13px] text-danger"
                        role="alert"
                        tabindex="-1"
                    >
                        <p class="font-semibold">{{ $t('Please check your details:') }}</p>
                        <ul class="mt-1 list-disc pl-5">
                            <li v-for="message in errorSummary" :key="message">{{ message }}</li>
                        </ul>
                    </div>

                    <!-- Hinweise des Hauses (Abholung, Kaution …) aus den Einstellungen -->
                    <p v-if="shop.request_note" class="whitespace-pre-line break-words rounded-md border border-border-subtle bg-surface-sunken p-3 text-[13px] text-text">{{ shop.request_note }}</p>

                    <div>
                        <h3 class="shop-overline mb-2">{{ $t('Rental period') }}</h3>
                        <ShopPeriodFields
                            id-prefix="shop-request-period"
                            :start-date="form.start_date"
                            :end-date="form.end_date"
                            required
                            :start-error="form.errors.start_date ?? ''"
                            :end-error="form.errors.end_date ?? ''"
                            @change="onPeriodChange"
                        />
                    </div>
                    <h3 class="shop-overline border-t border-border-hairline pt-4">{{ $t('Contact') }}</h3>
                    <BaseInput id="shop-request-name" v-model="form.name" required autocomplete="name" :label="$t('Name')" without-translation :input-classes="SHOP_INPUT_CLASSES" :error="form.errors.name ?? ''" />
                    <BaseInput id="shop-request-email" v-model="form.email" type="email" inputmode="email" autocomplete="email" :label="$t('Email (optional, for the confirmation)')" without-translation :input-classes="SHOP_INPUT_CLASSES" :error="form.errors.email ?? ''" />
                    <BaseInput id="shop-request-phone" v-model="form.phone" type="tel" inputmode="tel" autocomplete="tel" :label="$t('Phone number (optional)')" without-translation :input-classes="SHOP_INPUT_CLASSES" :error="form.errors.phone ?? ''" />
                    <BaseInput id="shop-request-organization" v-model="form.organization" autocomplete="organization" :label="$t('Organisation (optional)')" without-translation :input-classes="SHOP_INPUT_CLASSES" :error="form.errors.organization ?? ''" />
                    <BaseTextarea id="shop-request-message" v-model="form.message" :label="$t('Message (optional)')" class="[&_textarea]:text-base! sm:[&_textarea]:text-sm!" />

                    <BaseCheckbox
                        id="shop-request-remember"
                        v-model="rememberContact"
                        :label="$t('Remember my contact details on this device')"
                        :description="$t('They are stored only in this browser and filled in for the next request.')"
                    />

                    <!-- Für Menschen unsichtbar und ohne Namen, der Autofill anlockt; ausgefüllt wird es nur von Bots -->
                    <div class="absolute -left-[9999px] size-px overflow-hidden" aria-hidden="true">
                        <label for="shop-request-check">{{ $t('Please leave this field empty') }}</label>
                        <input id="shop-request-check" v-model="form.website" type="text" tabindex="-1" autocomplete="off" />
                    </div>
                </div>
                <div class="rounded-b-lg border-t border-border-subtle bg-surface-sunken p-4">
                    <button type="submit" class="shop-button shop-button-accent w-full" :disabled="form.processing">
                        <IconSend class="size-4" stroke-width="1.5" aria-hidden="true" />
                        {{ form.processing ? $t('Sending …') : $t('Send request') }}
                    </button>
                    <p class="mt-2 text-xs text-text-muted">
                        {{ $t('Your details are used to process this request.') }}
                        <a v-if="shop.privacy_link" :href="shop.privacy_link" class="shop-link" rel="noopener">{{ $t('Privacy Policy') }}</a>
                    </p>
                </div>
            </form>
        </div>
    </ShopLayout>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { Link, useForm, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { IconHanger, IconPlus, IconSend, IconShare, IconShoppingBag, IconTrash } from '@tabler/icons-vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseTextarea from '@/Artwork/Inputs/BaseTextarea.vue'
import ShopLayout from './Layout/ShopLayout.vue'
import ShopBand from './Layout/ShopBand.vue'
import ShopAvailability from './Components/ShopAvailability.vue'
import ShopPeriodFields from './Components/ShopPeriodFields.vue'
import ShopPrice from './Components/ShopPrice.vue'
import ShopQuantityStepper from './Components/ShopQuantityStepper.vue'
import { useShopCart } from './Composables/useShopCart.js'
import { decodeCartLink, encodeCartLink } from './Composables/shopCart.js'
import { SHOP_INPUT_CLASSES } from './Composables/shopUi.js'
import { loadContact, storeContact } from './Composables/shopContact.js'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { useTranslation } from '@/Composeables/Translation.js'
import { rentalDays } from '@/Pages/Inventory/Pricing/inventoryPricing.js'

defineOptions({ name: 'ShopCart' })

const $t = useTranslation()
const shop = computed(() => usePage().props.shop)
const { formatCurrency } = useInstanceFormat()
const { cart, items, setQuantity, remove, setPeriod, clear, piecesOf, mergeShared } = useShopCart()

const loading = ref(true)
const refreshing = ref(false)
const loadFailed = ref(false)
const articles = ref([])
const tooManyRequests = ref(false)
const sessionRenewed = ref(false)
const clientErrors = ref([])
const formElement = ref(null)
const errorBox = ref(null)

// Kontaktangaben der letzten Anfrage, wenn die Person sie auf diesem Gerät merken ließ
const rememberedContact = typeof window === 'undefined' ? null : loadContact(window.localStorage)
const rememberContact = ref(rememberedContact !== null)

const form = useForm({
    name: rememberedContact?.name ?? '',
    email: rememberedContact?.email ?? '',
    phone: rememberedContact?.phone ?? '',
    organization: rememberedContact?.organization ?? '',
    message: '',
    start_date: cart.value.start_date ?? '',
    end_date: cart.value.end_date ?? '',
    website: '',
    items: [],
})

// Nur Artikel, die der Shop (noch) zeigt; andere fallen stillschweigend aus dem Warenkorb
const rows = computed(() => items.value
    .map((item) => ({
        quantity: item.quantity,
        pieces: piecesOf(item.id),
        article: articles.value.find((article) => article.id === item.id),
    }))
    .filter((row) => row.article))

// Tagespreise ergeben erst mit einem Zeitraum eine Summe
const needsPeriodForEstimate = computed(() => !form.start_date
    && rows.value.some((row) => row.article.price?.mode === 'per_day'))

const estimate = computed(() => {
    const priced = rows.value.filter((row) => row.article.price)
    if (!priced.length || needsPeriodForEstimate.value) {
        return null
    }
    return priced.reduce((sum, row) => sum + row.article.price.amount * row.quantity
        * rentalDays(row.article.price.mode, form.start_date, form.end_date), 0)
})

const unpricedCount = computed(() => rows.value.filter((row) => !row.article.price).length)

// Alle Meldungen gesammelt über dem Formular: auf dem Smartphone liegt das fehlerhafte Feld oft außerhalb des Bildes
const errorSummary = computed(() => {
    const messages = [...clientErrors.value]
    if (form.errors.items) {
        messages.push(form.errors.items)
    }
    if (tooManyRequests.value) {
        messages.push($t('Too many requests were sent from your connection. Please try again later.'))
    }
    if (sessionRenewed.value) {
        messages.push($t('The page was open for a long time. Please send the request again.'))
    }
    for (const [field, message] of Object.entries(form.errors)) {
        if (field !== 'items' && !messages.includes(message)) {
            messages.push(message)
        }
    }
    return messages
})

let loadSequence = 0
const loadArticles = async (retried = false) => {
    const ids = items.value.map((item) => item.id)
    loadFailed.value = false
    if (!ids.length) {
        articles.value = []
        loading.value = false
        return
    }
    const sequence = ++loadSequence
    refreshing.value = true
    try {
        const { data } = await axios.post(route('shop.cart.items'), {
            ids,
            start_date: form.start_date || null,
            end_date: form.end_date || form.start_date || null,
        })
        // eine ältere Antwort darf eine neuere nicht überschreiben (schnelle Datumswechsel)
        if (sequence !== loadSequence) {
            return
        }
        articles.value = data.articles
        // Artikel, die es im Shop nicht mehr gibt, aus dem Warenkorb nehmen
        ids.filter((id) => !data.articles.some((article) => article.id === id)).forEach((id) => remove(id))
    } catch (error) {
        // abgelaufene Sitzung: die Antwort hat bereits ein frisches Token gesetzt, ein zweiter Versuch gelingt
        if (error?.response?.status === 419 && !retried) {
            return loadArticles(true)
        }
        if (sequence === loadSequence && !articles.value.length) {
            loadFailed.value = true
        }
    } finally {
        if (sequence === loadSequence) {
            loading.value = false
            refreshing.value = false
        }
    }
}

const onPeriodChange = ({ start_date: startDate, end_date: endDate }) => {
    form.start_date = startDate
    form.end_date = endDate
    form.clearErrors('start_date', 'end_date')
    setPeriod(startDate, endDate)
    loadArticles()
}

const showErrors = async () => {
    await nextTick()
    errorBox.value?.focus()
    errorBox.value?.scrollIntoView({ block: 'center' })
}

const validateLocally = () => {
    const messages = []
    if (!form.start_date || !form.end_date) {
        messages.push($t('Please choose the rental period.'))
    }
    if (!form.name.trim()) {
        messages.push($t('Please enter your name.'))
    }
    // die E-Mail ist freiwillig; wer eine angibt, soll sich nicht vertippen
    if (form.email.trim() && !/^\S+@\S+\.\S+$/.test(form.email.trim())) {
        messages.push($t('Please enter a valid email address.'))
    }
    clientErrors.value = messages
    return messages.length === 0
}

const submit = () => {
    tooManyRequests.value = false
    sessionRenewed.value = false
    form.clearErrors()
    if (!validateLocally()) {
        showErrors()
        return
    }
    form.transform((data) => ({ ...data, items: rows.value.map((row) => ({
        id: row.article.id,
        quantity: row.quantity,
        pieces: row.pieces.map((piece) => piece.id),
    })) }))
        .post(route('shop.requests.store'), {
            preserveScroll: true,
            onSuccess: () => {
                storeContact(window.localStorage, form, rememberContact.value)
                clear()
            },
            onError: showErrors,
        })
}

// Auswahl als Link weitergeben; der Zeitraum und gescannte Stücke bleiben beim Absender
const shareCopied = ref(false)
const copyShareLink = async () => {
    const url = route('shop.cart') + '?items=' + encodeCartLink(cart.value)
    try {
        await navigator.clipboard.writeText(url)
    } catch (error) {
        window.prompt($t('Copy this link:'), url)
    }
    shareCopied.value = true
    setTimeout(() => { shareCopied.value = false }, 3000)
}

const onTooManyRequests = () => {
    tooManyRequests.value = true
    showErrors()
}

const onSessionRenewed = () => {
    sessionRenewed.value = true
    showErrors()
}

onMounted(() => {
    // geteilter Link: Artikel übernehmen. Vorhandene Mengen bleiben, wenn sie größer sind; erneutes Laden
    // der Seite verdoppelt deshalb nichts.
    const shared = new URLSearchParams(window.location.search).get('items')
    if (shared) {
        mergeShared(decodeCartLink(shared))
    }
    window.addEventListener('shop:too-many-requests', onTooManyRequests)
    window.addEventListener('shop:session-renewed', onSessionRenewed)
    loadArticles()
})
onBeforeUnmount(() => {
    window.removeEventListener('shop:too-many-requests', onTooManyRequests)
    window.removeEventListener('shop:session-renewed', onSessionRenewed)
})
</script>
