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
                    {{ $t('Rental saved: {name}', { name: savedRental.external_name || savedRental.name }) }}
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

            <!-- Kennzahlen des Tages -->
            <dl class="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
                <div v-for="tile in tiles" :key="tile.label" class="rounded-lg border border-border-subtle bg-surface p-4 shadow-raised">
                    <dt class="font-lexend text-[11px] font-semibold uppercase tracking-wider text-text-muted">{{ $t(tile.label) }}</dt>
                    <dd class="mt-1 font-lexend text-2xl font-semibold tabular-nums" :class="tile.alert ? 'text-danger' : 'text-text'">{{ tile.value }}</dd>
                </div>
            </dl>

            <!-- Tablet an der Kasse: Scan und Anfragen stehen über der Liste, erst ab breiten Bildschirmen daneben -->
            <div class="grid gap-4 xl:grid-cols-[22rem_1fr]">
                <!-- Linke Spalte: Rückgabe per Scan und offene Anfragen -->
                <div class="grid gap-4 self-start md:grid-cols-2 xl:grid-cols-1">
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
                        <ul v-else class="mt-3 space-y-2">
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
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border-subtle bg-surface-header px-4 py-3">
                        <h2 class="font-lexend text-sm font-semibold text-text">{{ $t('Running rentals') }}</h2>
                        <p class="text-xs text-text-muted">{{ $t('Earliest return first. Returned rentals are in the external material issue book.') }}</p>
                    </div>
                    <div class="px-4">
                        <template v-if="visibleRentals.length">
                            <SingleExternMaterialIssue
                                v-for="rental in visibleRentals"
                                :key="rental.id"
                                :extern-material-issue="rental"
                                :first-project-tab-id="first_project_tab_id"
                                :auto-open-return="autoReturnIssueId === rental.id"
                                @return-opened="autoReturnIssueId = null"
                            />
                        </template>
                        <div v-else class="py-8 text-center text-sm text-text-muted">
                            {{ $t('No rental is running at the moment.') }}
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
import { usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { IconAlertTriangle, IconCalculator, IconCashRegister, IconCirclePlus, IconListDetails, IconPrinter, IconReceipt, IconSignature, IconX } from '@tabler/icons-vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import ToolbarHeader from '@/Artwork/Toolbar/ToolbarHeader.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import IssueTabs from '@/Pages/IssueOfMaterial/Components/IssueTabs.vue'
import IssueOfMaterialModal from '@/Pages/IssueOfMaterial/IssueOfMaterialModal.vue'
import SingleExternMaterialIssue from '@/Pages/IssueOfMaterial/Components/SingleExternMaterialIssue.vue'
import LentOverviewModal from '@/Pages/IssueOfMaterial/Components/LentOverviewModal.vue'
import DayCloseModal from '@/Pages/IssueOfMaterial/Components/DayCloseModal.vue'
import SignatureModal from '@/Pages/IssueOfMaterial/Components/SignatureModal.vue'
import ShopRequestsModal from '@/Pages/IssueOfMaterial/Components/ShopRequestsModal.vue'
import InventoryScanField from '@/Pages/Inventory/Identifiers/InventoryScanField.vue'
import { useInventoryIdentifiers } from '@/Pages/Inventory/Identifiers/useInventoryIdentifiers.js'
import { shopRequestToIssue } from '@/Pages/IssueOfMaterial/Components/shopRequestToIssue.js'
import { filterShopRequests } from '@/Pages/IssueOfMaterial/Components/lentOverviewTools.js'
import { emptyRentalIssue, rentalsWithArticle, requestHasShortage } from '@/Pages/IssueOfMaterial/Components/rentalDeskTools.js'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { useTranslation } from '@/Composeables/Translation.js'
import { failedRequestMessage, showAppToast } from '@/Helper/appToast'

defineOptions({ name: 'RentalDesk', components: { IssueOfMaterialModal } })

const props = defineProps({
    rentals: { type: Array, required: true },
    stats: { type: Object, required: true },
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

const tiles = computed(() => [
    { label: 'Running rentals', value: props.stats.active },
    { label: 'Due back today', value: props.stats.due_today },
    { label: 'Overdue', value: props.stats.overdue, alert: props.stats.overdue > 0 },
    ...(props.stats.unpaid !== null ? [{ label: 'Not paid yet', value: props.stats.unpaid }] : []),
])

/**
 * Rückgabe per Scan: genau eine Ausleihe mit dem Stück öffnet ihre Rückgabe, mehrere werden gefiltert gezeigt.
 */
const scanFilter = ref(null)
const autoReturnIssueId = ref(null)
const visibleRentals = computed(() => (scanFilter.value
    ? rentalsWithArticle(props.rentals, scanFilter.value.id)
    : props.rentals))
const onReturnScan = (resolved) => {
    const matches = rentalsWithArticle(props.rentals, resolved.article.id)
    scanFilter.value = null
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
const savedRental = computed(() => props.rentals.find((rental) => rental.id === savedRentalId.value) ?? null)
const onRentalSaved = () => {
    loadRequests()
    const before = knownRentalIds
    // die Seite lädt ihre Ausleihen nach dem Speichern neu
    const stop = watch(() => props.rentals, (rentals) => {
        const added = rentals.find((rental) => !before.has(rental.id))
        if (added) {
            savedRentalId.value = added.id
        }
        knownRentalIds = new Set(rentals.map((rental) => rental.id))
        stop()
    })
}

const closeIssueModal = () => {
    showIssueModal.value = false
    issuePreset.value = undefined
}
</script>
