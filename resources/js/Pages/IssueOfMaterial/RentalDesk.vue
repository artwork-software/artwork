<template>
    <AppLayout :title="$t('Rental desk')">
        <div class="artwork-container-fluid">
            <ToolbarHeader
                title="Rental desk"
                description="Requests from the shop, running rentals and returns in one place."
                :icon="IconCashRegister"
                band
            >
                <template #actions>
                    <BaseUIButton on-band hide-icon @click="showLentOverview = true">
                        <component :is="IconListDetails" stroke-width="1" class="size-5" />
                        {{ $t('Lent items') }}
                    </BaseUIButton>
                    <BaseUIButton on-band hide-icon @click="showDayClose = true">
                        <component :is="IconCalculator" stroke-width="1" class="size-5" />
                        {{ $t('Day close') }}
                    </BaseUIButton>
                    <BaseUIButton variant="primary" on-band hide-icon @click="openNewRental">
                        <component :is="IconCirclePlus" stroke-width="1" class="size-5" />
                        {{ $t('New rental') }}
                    </BaseUIButton>
                </template>
            </ToolbarHeader>

            <div class="mb-4">
                <IssueTabs />
            </div>

            <!-- Gerade gespeicherte Ausleihe: Papiere und Bezahlt-Vermerk in einem Schritt -->
            <div v-if="savedRental" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-success-border bg-success-surface px-4 py-3">
                <p class="text-sm font-medium text-success">
                    {{ $t(bannerKind === 'handed_over' ? 'Handed over: {name}' : 'Rental saved: {name}', { name: savedRental.external_name || savedRental.name }) }}
                    <span v-if="!savedRental.handed_over_at" class="ml-1 font-normal">{{ $t('Reserved until pickup.') }}</span>
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    <!-- erst unterschreiben lassen, dann den Leihschein drucken: die Unterschrift steht dann darauf -->
                    <button type="button" class="ui-button" @click="signatureIssue = savedRental">
                        <IconSignature class="size-4" stroke-width="1.5" aria-hidden="true" />
                        {{ savedRental.signed_at ? $t('Signed') : $t('Capture signature') }}
                    </button>
                    <a :href="route('extern-issue-of-material.print', savedRental.id)" target="_blank" rel="noopener" class="ui-button">
                        <IconPrinter class="size-4" stroke-width="1.5" aria-hidden="true" />
                        {{ $t('Borrowing slip') }}
                    </a>
                    <a v-if="savedRental.pricing" :href="route('extern-issue-of-material.statement', savedRental.id)" target="_blank" rel="noopener" class="ui-button">
                        <IconReceipt class="size-4" stroke-width="1.5" aria-hidden="true" />
                        {{ $t('Statement (PDF)') }}
                    </a>
                    <button type="button" class="rounded-md p-1.5 text-success hover:bg-white/50" :aria-label="$t('Close')" @click="savedRentalId = null">
                        <IconX class="size-4" stroke-width="1.5" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <Link
                v-if="returnedUnpaid > 0"
                :href="route('extern-issue-of-material.index', { rental_only: 1, return_state: 'returned' })"
                class="mb-4 flex items-center justify-between gap-3 rounded-lg border border-warning-border bg-warning-surface px-4 py-2.5 text-sm font-medium text-warning hover:underline"
            >
                {{ $t('{count} returned rental(s) are not paid yet.', { count: returnedUnpaid }) }}
                <span class="whitespace-nowrap text-xs">{{ $t('Completed rentals') }} →</span>
            </Link>

            <!-- Kennzahlen des Tages -->
            <dl class="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-6 xl:gap-3">
                <div
                    v-for="tile in tiles"
                    :key="tile.label"
                    class="rounded-lg border bg-surface p-3 shadow-raised xl:p-4"
                    :class="tile.filter && rentalFilter === tile.filter ? 'border-accent-500 ring-1 ring-accent-500' : 'border-border-subtle'"
                >
                    <!-- Kennzahl mit Filter: ein Klick zeigt genau diese Ausleihen -->
                    <component
                        :is="tile.filter ? 'button' : 'div'"
                        :type="tile.filter ? 'button' : undefined"
                        class="block w-full text-left"
                        :aria-pressed="tile.filter ? rentalFilter === tile.filter : undefined"
                        @click="tile.filter && (rentalFilter = rentalFilter === tile.filter ? 'all' : tile.filter)"
                    >
                        <dt class="truncate font-lexend text-[11px] font-semibold uppercase tracking-wide text-text-muted xl:tracking-wider" :title="$t(tile.label)">{{ $t(tile.label) }}</dt>
                        <dd class="mt-0.5 font-lexend text-xl font-semibold tabular-nums xl:mt-1 xl:text-2xl" :class="tile.alert ? 'text-danger' : 'text-text'">{{ tile.value }}</dd>
                    </component>
                </div>
            </dl>

            <!-- Tablet an der Kasse: Scan und Anfragen stehen über der Liste, erst ab breiten Bildschirmen daneben -->
            <div class="grid gap-4 xl:grid-cols-[22rem_1fr]">
                <!-- Linke Spalte: Rückgabe per Scan und offene Anfragen -->
                <div class="grid gap-4 self-start xl:grid-cols-1" :class="scanningEnabled && shopEnabled ? 'md:grid-cols-2' : ''">
                    <section v-if="scanningEnabled" class="rounded-lg border border-border-subtle bg-surface p-4 shadow-raised">
                        <h2 class="font-lexend text-sm font-semibold text-text">{{ $t('Return by scan') }}</h2>
                        <p class="mb-3 mt-0.5 text-xs text-text-muted">
                            {{ $t('Scan a returned piece. If it belongs to exactly one running rental, its return opens directly.') }}
                        </p>
                        <InventoryScanField id="rental-desk-return-scan" :show-label="false" width-class="w-full" @resolved="onReturnScan" />
                        <p v-if="scanFilter" class="mt-2 flex items-center justify-between gap-2 rounded-md border border-border-subtle bg-surface-sunken px-2.5 py-1.5 text-xs text-text">
                            {{ $t('{count} rentals contain {name}', { count: visibleRentals.length, name: scanFilter.name }) }}
                            <button type="button" class="text-accent-600 underline" @click="scanFilter = null">{{ $t('Show all') }}</button>
                        </p>
                    </section>

                    <section v-if="shopEnabled" class="rounded-lg border border-border-subtle bg-surface p-4 shadow-raised">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="font-lexend text-sm font-semibold text-text">
                                {{ $t('Open requests') }}
                                <span v-if="requests.length" class="ml-1 inline-flex min-w-5 items-center justify-center rounded-full bg-accent-500 px-1.5 text-xs font-semibold tabular-nums text-white">{{ requests.length }}</span>
                            </h2>
                            <button type="button" class="text-xs text-accent-600 underline" @click="showShopRequestsModal = true">{{ $t('Manage all') }}</button>
                        </div>
                        <div v-if="requests.length > 3 || requestSearch" class="mt-3">
                            <BaseInput
                                id="rental-desk-request-search"
                                v-model="requestSearch"
                                type="search"
                                :label="$t('Search')"
                                :show-label="false"
                                without-translation
                                :placeholder="$t('Request number or name')"
                            />
                        </div>
                        <div v-if="loadingRequests" class="mt-3 space-y-2 animate-pulse" aria-hidden="true">
                            <div class="h-14 rounded-md bg-surface-sunken"></div>
                            <div class="h-14 rounded-md bg-surface-sunken"></div>
                        </div>
                        <p v-else-if="!visibleRequests.length" class="mt-3 text-sm text-text-muted">
                            {{ requests.length ? $t('No request matches the search.') : $t('There are no open requests.') }}
                        </p>
                        <ul v-else class="mt-3 grid gap-2 xl:grid-cols-1" :class="scanningEnabled ? '' : 'md:grid-cols-2'">
                            <li v-for="request in visibleRequests" :key="request.id" class="rounded-md border border-border-subtle p-2.5">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-text">
                                            <span class="mr-1 rounded bg-surface-sunken px-1 py-0.5 font-mono text-xs font-medium tabular-nums text-text-muted">{{ $t('No. {number}', { number: request.id }) }}</span>
                                            {{ request.name }}
                                        </p>
                                        <p class="text-xs text-text-muted">
                                            {{ formatDate(request.start_date) }} – {{ formatDate(request.end_date) }}
                                            · {{ $t('{count} articles', { count: request.items.length }) }}
                                        </p>
                                        <p v-if="requestHasShortage(request)" class="mt-0.5 flex items-center gap-1 text-xs font-medium text-warning">
                                            <IconAlertTriangle class="size-3.5" stroke-width="2" aria-hidden="true" />
                                            {{ $t('Not everything is available in this period') }}
                                        </p>
                                    </div>
                                    <BaseUIButton type="button" variant="primary" is-small icon="IconArrowRight" label="Take over" use-translation @click="createFromRequest(request)" />
                                </div>
                            </li>
                        </ul>
                    </section>
                </div>

                <!-- Laufende Ausleihen -->
                <section class="min-w-0 rounded-lg border border-border-subtle bg-surface shadow-raised">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle bg-surface-header px-4 py-3">
                        <div class="flex flex-wrap items-center gap-1.5" role="group" :aria-label="$t('Filter')">
                            <button
                                v-for="option in filterOptions"
                                :key="option.value"
                                type="button"
                                class="rounded-full border px-3 py-1 text-xs font-medium transition-colors pointer-coarse:px-3.5 pointer-coarse:py-2"
                                :class="rentalFilter === option.value ? 'border-accent-500 bg-accent-500 text-white' : 'border-border bg-surface text-text-muted hover:bg-surface-sunken'"
                                :aria-pressed="rentalFilter === option.value"
                                @click="rentalFilter = option.value"
                            >
                                {{ $t(option.label) }} <span class="tabular-nums">{{ option.count }}</span>
                            </button>
                        </div>
                        <div class="flex items-center gap-3">
                            <div class="w-56">
                                <BaseInput
                                    id="rental-desk-rental-search"
                                    v-model="rentalSearch"
                                    type="search"
                                    :label="$t('Search')"
                                    :show-label="false"
                                    is-small
                                    without-translation
                                    :placeholder="$t('Name, number or article')"
                                />
                            </div>
                            <Link :href="route('extern-issue-of-material.index', { rental_only: 1, return_state: 'returned' })" class="whitespace-nowrap text-xs text-accent-600 underline">
                                {{ $t('Completed rentals') }}
                            </Link>
                        </div>
                    </div>
                    <div class="px-4">
                        <template v-if="visibleRentals.length">
                            <RentalRow
                                v-for="rental in visibleRentals"
                                :key="rental.id"
                                :rental="rental"
                                :today="today"
                                :auto-open-return="autoReturnIssueId === rental.id"
                                @return-opened="autoReturnIssueId = null"
                                @handed-over="onHandedOver"
                            />
                        </template>
                        <div v-else class="py-8 text-center text-sm text-text-muted">
                            {{ rentals.length ? $t('No rental matches the filter.') : $t('No rental is running at the moment.') }}
                            <button v-if="rentals.length" type="button" class="ml-1 text-accent-600 underline" @click="resetRentalFilter">{{ $t('Show all') }}</button>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <issue-of-material-modal
            v-if="showIssueModal"
            :issue-of-material="null"
            :extern-material-issue="issuePreset"
            :is-extern-or-intern="true"
            @close="closeIssueModal"
            @saved="onRentalSaved"
        />
        <SignatureModal v-if="signatureIssue" :issue="signatureIssue" @close="signatureIssue = null" />
        <DayCloseModal v-if="showDayClose" @close="showDayClose = false" />
        <LentOverviewModal v-if="showLentOverview" @close="showLentOverview = false" />
        <ShopRequestsModal
            v-if="showShopRequestsModal"
            @close="showShopRequestsModal = false"
            @changed="loadRequests"
            @convert="createFromRequest"
        />
    </AppLayout>
</template>

<script setup>
import { computed, onMounted, provide, ref, watch } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { IconAlertTriangle, IconCalculator, IconCashRegister, IconCirclePlus, IconListDetails, IconPrinter, IconReceipt, IconSignature, IconX } from '@tabler/icons-vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import ToolbarHeader from '@/Artwork/Toolbar/ToolbarHeader.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import IssueTabs from '@/Pages/IssueOfMaterial/Components/IssueTabs.vue'
import IssueOfMaterialModal from '@/Pages/IssueOfMaterial/IssueOfMaterialModal.vue'
import RentalRow from '@/Pages/IssueOfMaterial/Components/RentalRow.vue'
import LentOverviewModal from '@/Pages/IssueOfMaterial/Components/LentOverviewModal.vue'
import DayCloseModal from '@/Pages/IssueOfMaterial/Components/DayCloseModal.vue'
import SignatureModal from '@/Pages/IssueOfMaterial/Components/SignatureModal.vue'
import ShopRequestsModal from '@/Pages/IssueOfMaterial/Components/ShopRequestsModal.vue'
import InventoryScanField from '@/Pages/Inventory/Identifiers/InventoryScanField.vue'
import { useInventoryIdentifiers } from '@/Pages/Inventory/Identifiers/useInventoryIdentifiers.js'
import { shopRequestToIssue } from '@/Pages/IssueOfMaterial/Components/shopRequestToIssue.js'
import { filterShopRequests } from '@/Pages/IssueOfMaterial/Components/lentOverviewTools.js'
import { emptyRentalIssue, filterRentals, rentalsWithArticle, requestHasShortage } from '@/Pages/IssueOfMaterial/Components/rentalDeskTools.js'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { useTranslation } from '@/Composeables/Translation.js'
import { failedRequestMessage, showAppToast } from '@/Helper/appToast'

defineOptions({ name: 'RentalDesk', components: { IssueOfMaterialModal } })

const props = defineProps({
    rentals: { type: Array, required: true },
    stats: { type: Object, required: true },
    returnedUnpaid: { type: Number, default: null },
    materialSets: { type: [Object, Array], required: true },
    first_project_tab_id: { type: [Number, String], default: null },
})

// der Ausgabe-Dialog erwartet die Material-Sets über provide (wie auf der Seite der externen Ausgaben)
provide('materialSets', props.materialSets)

const $t = useTranslation()
const page = usePage()
const { formatDate } = useInstanceFormat()
const { scanningEnabled } = useInventoryIdentifiers()
const shopEnabled = computed(() => !!page.props.inventoryShopEnabled)

// Datum des Rechners der Kasse (nicht UTC): daran hängen "heute abholbereit" und "überfällig"
const localIsoDate = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
const today = localIsoDate(new Date())

const tiles = computed(() => [
    { label: 'Reserved', value: props.stats.reserved, filter: 'reserved' },
    { label: 'Handed over', value: props.stats.active - props.stats.reserved, filter: 'lent' },
    { label: 'Due back today', value: props.stats.due_today },
    { label: 'Overdue', value: props.stats.overdue, alert: props.stats.overdue > 0, filter: 'overdue' },
    ...(props.stats.unpaid !== null ? [
        { label: 'Unpaid', value: props.stats.unpaid },
        { label: 'Rest open', value: props.stats.rest_open },
    ] : []),
])

/** Liste der Ausleihen: Stand und Suche */
const rentalFilter = ref('all')
const rentalSearch = ref('')
const countFor = (filter) => filterRentals(props.rentals, { filter, today }).length
const filterOptions = computed(() => [
    { value: 'all', label: 'All', count: props.rentals.length },
    { value: 'today', label: 'Today', count: countFor('today') },
    { value: 'reserved', label: 'Reserved', count: countFor('reserved') },
    { value: 'lent', label: 'Handed over', count: countFor('lent') },
    { value: 'overdue', label: 'Overdue', count: countFor('overdue') },
])
const resetRentalFilter = () => {
    rentalFilter.value = 'all'
    rentalSearch.value = ''
    scanFilter.value = null
}

/**
 * Rückgabe per Scan: genau eine Ausleihe mit dem Stück öffnet ihre Rückgabe, mehrere werden gefiltert gezeigt.
 */
const scanFilter = ref(null)
const autoReturnIssueId = ref(null)
const visibleRentals = computed(() => filterRentals(
    scanFilter.value ? rentalsWithArticle(props.rentals, scanFilter.value.id) : props.rentals,
    { filter: rentalFilter.value, search: rentalSearch.value, today }
))
const onReturnScan = (resolved) => {
    const matches = rentalsWithArticle(props.rentals, resolved.article.id)
    scanFilter.value = null
    // der Scan sucht in allen Ausleihen, nicht nur in den gerade gefilterten
    rentalFilter.value = 'all'
    rentalSearch.value = ''
    if (!matches.length) {
        showAppToast('error', $t('{name} is not part of a running rental.', { name: resolved.article.name }))
        return
    }
    if (matches.length === 1) {
        autoReturnIssueId.value = matches[0].id
        return
    }
    scanFilter.value = { id: resolved.article.id, name: resolved.article.name }
}

/**
 * Offene Anfragen aus dem Shop
 */
const requests = ref([])
const loadingRequests = ref(false)
const requestSearch = ref('')
const visibleRequests = computed(() => filterShopRequests(requests.value, requestSearch.value))
const loadRequests = async () => {
    if (!shopEnabled.value) {
        return
    }
    loadingRequests.value = requests.value.length === 0
    try {
        const { data } = await axios.get(route('inventory.shop-requests.index'))
        requests.value = data.requests
    } catch (error) {
        showAppToast('error', failedRequestMessage(error, 'The requests could not be loaded.'))
    } finally {
        loadingRequests.value = false
    }
}
onMounted(loadRequests)

/**
 * Neue Ausleihe: leer oder aus einer Anfrage vorbelegt. An der Kasse zählt sie immer zum Verleih.
 */
const showIssueModal = ref(false)
const issuePreset = ref(undefined)
const showLentOverview = ref(false)
const showShopRequestsModal = ref(false)
const openNewRental = () => {
    issuePreset.value = emptyRentalIssue()
    showIssueModal.value = true
}
// Einstieg aus dem CRM-Kontakt (?contact=ID): neue Ausleihe, Kontakt schon verknüpft
onMounted(() => {
    const contactId = Number(new URLSearchParams(window.location.search).get('contact'))
    if (contactId > 0 && page.props.inventoryRentalCrm) {
        issuePreset.value = {
            ...emptyRentalIssue(),
            crm_contact_id: contactId,
            // Name und Kontaktdaten holt der Dialog aus dem CRM
            crm_contact: { id: contactId, display_name: '' },
        }
        showIssueModal.value = true
        // Adresse ohne den Kontakt: sonst öffnet sich der Dialog nach dem Speichern oder Neuladen erneut
        router.replace({ url: window.location.pathname, preserveState: true, preserveScroll: true })
    }
})
const createFromRequest = (request) => {
    issuePreset.value = { ...shopRequestToIssue(request, $t('Shop request')), is_rental: true }
    showShopRequestsModal.value = false
    showIssueModal.value = true
}
// Nach dem Speichern: die neue Ausleihe ist die, die es vorher nicht gab. Für sie stehen Leihschein und
// Abrechnung direkt bereit.
const showDayClose = ref(false)
const signatureIssue = ref(null)
const savedRentalId = ref(null)
let knownRentalIds = new Set(props.rentals.map((rental) => rental.id))
const bannerKind = ref('saved')
const savedRental = computed(() => {
    const rental = props.rentals.find((entry) => entry.id === savedRentalId.value) ?? null
    // Ausgabe wieder zurückgenommen: die Leiste "Ausgegeben" stimmt nicht mehr
    return rental && bannerKind.value === 'handed_over' && !rental.handed_over_at ? null : rental
})
// nach der Übergabe stehen Unterschrift, Leihschein und Abrechnung direkt bereit
const onHandedOver = (rentalId) => {
    bannerKind.value = 'handed_over'
    savedRentalId.value = rentalId
}
const onRentalSaved = () => {
    loadRequests()
    const before = knownRentalIds
    const showAdded = (rentals) => {
        const added = rentals.find((rental) => !before.has(rental.id))
        if (added) {
            bannerKind.value = 'saved'
            savedRentalId.value = added.id
        }
        knownRentalIds = new Set(rentals.map((rental) => rental.id))

        return !!added
    }
    // die Ausleihen sind nach dem Speichern meist schon neu geladen; sonst auf das Nachladen warten
    if (showAdded(props.rentals)) {
        return
    }
    const stop = watch(() => props.rentals, (rentals) => {
        showAdded(rentals)
        stop()
    })
}

const closeIssueModal = () => {
    showIssueModal.value = false
    issuePreset.value = undefined
}
</script>
