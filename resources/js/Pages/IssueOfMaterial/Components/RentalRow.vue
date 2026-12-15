<template>
    <!--
        Ausleihe an der Kasse: wer, wann, Stand und der nächste Handgriff als Knopf.
        Tablet: zwei flache Zeilen (Name, Zeitraum, Knopf; darunter Artikel und Zahlung), breit: alles nebeneinander.
    -->
    <div
        class="grid grid-cols-1 gap-x-4 gap-y-1.5 border-b border-border-subtle px-1 py-3 text-sm last:border-b-0 md:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_auto] md:[grid-template-areas:'who_when_action'_'articles_pay_pay'] xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_minmax(0,0.8fr)_auto] xl:[grid-template-areas:'who_when_pay_action'_'articles_when_pay_action']"
        :data-rental-id="rental.id"
    >
        <!-- Ausleiher*in -->
        <div class="min-w-0 md:[grid-area:who]">
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="truncate text-left font-semibold text-text hover:text-accent-700 hover:underline" @click="showEdit = true">
                    {{ rental.external_name || rental.name }}
                </button>
                <span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2 py-0.5 text-[11px] font-medium" :class="badge.classes">
                    <component :is="badge.icon" class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                    {{ $t(badge.label) }}
                </span>
            </div>
            <p class="mt-0.5 truncate text-xs text-text-muted">
                <span class="font-mono tabular-nums">{{ $t('No. {number}', { number: rental.id }) }}</span>
                <template v-if="rental.name && rental.name !== rental.external_name"> · {{ rental.name }}</template>
            </p>
        </div>

        <!-- Artikel -->
        <div class="min-w-0 md:[grid-area:articles]">
            <button type="button" class="flex max-w-full items-center gap-2 text-left" :title="articleSummary" @click="showDetail = true">
                <span class="flex -space-x-2">
                    <span
                        v-for="article in (rental.articles ?? []).slice(0, 4)"
                        :key="article.id"
                        class="grid size-7 place-items-center overflow-hidden rounded-md border-2 border-white bg-surface-sunken text-[10px] font-semibold text-text-subtle shadow-sm"
                    >
                        <img
                            v-if="article.images?.[0]?.image"
                            :src="'/storage/' + (article.images[0].thumbnail || article.images[0].image)"
                            :alt="article.name"
                            loading="lazy"
                            class="size-full object-cover"
                        >
                        <span v-else aria-hidden="true">{{ article.name?.slice(0, 2).toUpperCase() }}</span>
                    </span>
                </span>
                <span class="min-w-0 truncate text-xs text-text-muted">{{ articleSummary }}</span>
            </button>
        </div>

        <!-- Zeitraum und nächster Termin -->
        <div class="min-w-0 text-xs md:[grid-area:when]">
            <p class="tabular-nums text-text" :title="rental.issue_date_formatted + ' – ' + rental.return_date_formatted">
                {{ formatDate(rental.issue_date) }} – {{ formatDate(rental.return_date) }}
            </p>
            <p class="mt-0.5 font-medium" :class="status.kind === 'overdue' || status.kind === 'pickup_missed' ? 'text-danger' : 'text-text-muted'">
                {{ nextStep }}
            </p>
            <p v-if="remindedAt && status.kind === 'overdue'" class="mt-0.5 text-text-muted">
                {{ $t('Reminded on {date}', { date: formatDate(remindedAt) }) }}
            </p>
            <p v-if="rental.signed_at" class="mt-0.5 inline-flex items-center gap-1 text-text-muted">
                <IconSignature class="size-3.5" stroke-width="1.5" aria-hidden="true" />{{ $t('Signed') }}
            </p>
        </div>

        <!-- Preis und Zahlung -->
        <div class="min-w-0 text-xs md:[grid-area:pay]">
            <!-- Tablet: Preis und Zahlung in einer Zeile, breit: Preis oben, Zahlung darunter -->
            <div v-if="rental.pricing || missingPrice" class="flex flex-wrap items-center gap-x-2 gap-y-1 md:justify-end xl:justify-start">
                <p v-if="rental.pricing" class="font-lexend text-sm font-semibold tabular-nums text-text xl:basis-full">{{ formatCurrency(rental.pricing.total) }}</p>
                <!-- Position ohne Preis: etwa aus einer Shop-Anfrage übernommen; ein Klick öffnet die Ausleihe -->
                <button
                    v-if="missingPrice"
                    type="button"
                    class="inline-flex items-center gap-1 whitespace-nowrap rounded-full border border-warning-border bg-warning-surface px-1.5 py-0.5 text-[11px] font-medium text-warning hover:underline pointer-coarse:px-3 pointer-coarse:py-1.5 pointer-coarse:text-xs"
                    :title="$t('{count} position(s) have no price yet.', { count: rental.unpriced_positions })"
                    @click="showEdit = true"
                >
                    <IconAlertTriangle class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                    {{ $t('Price missing') }}
                </button>
                <span
                    v-if="payment.paid_at"
                    class="inline-flex items-center gap-1 whitespace-nowrap rounded-full border border-success-border bg-success-surface px-1.5 py-0.5 text-[11px] font-medium text-success"
                    :title="$t('Paid on {date}', { date: formatDate(payment.paid_at) })"
                >
                    {{ $t('Paid') }}<template v-if="payment.payment_method"> · {{ $t(paymentMethodLabel(payment.payment_method)) }}</template>
                </span>
                <span
                    v-if="paymentNoticeKind === 'open' || paymentNoticeKind === 'credit'"
                    class="inline-flex whitespace-nowrap rounded-full border border-warning-border bg-warning-surface px-1.5 py-0.5 text-[11px] font-medium text-warning"
                    :title="$t('The total has changed since the paid note.')"
                >
                    {{ $t(paymentNoticeKind === 'open' ? 'Still to pay' : 'Credit') }}: {{ formatCurrency(Math.abs(payment.payment_open)) }}
                </span>
                <!-- unbezahlt: Zahlungsart direkt wählen, ohne Umweg über das Menü -->
                <div v-else-if="paymentNoticeKind === 'unpaid' && canWork" class="flex flex-wrap items-center gap-1">
                    <span class="text-[11px] font-medium text-warning">{{ $t('Unpaid') }}:</span>
                    <button
                        v-for="method in PAYMENT_METHODS"
                        :key="method.value"
                        type="button"
                        class="rounded-full border border-border px-2 py-0.5 text-[11px] font-medium text-text hover:border-accent-200 hover:bg-accent-50 hover:text-accent-700 pointer-coarse:px-3 pointer-coarse:py-1.5 pointer-coarse:text-xs"
                        :title="$t('Paid') + ': ' + $t(method.label)"
                        @click="setPayment(true, method.value)"
                    >
                        {{ $t(method.label) }}
                    </button>
                </div>
            </div>
        </div>

        <!-- nächster Handgriff und Menü -->
        <div class="flex items-start justify-end gap-2 md:[grid-area:action]">
            <template v-if="canWork">
                <BaseUIButton
                    v-if="!status.handedOver"
                    type="button"
                    variant="primary"
                    icon="IconHandGrab"
                    label="Hand over"
                    use-translation
                    :processing="busy"
                    :disabled="busy"
                    @click="setHandedOver(true)"
                />
                <BaseUIButton
                    v-else
                    type="button"
                    variant="primary"
                    icon="IconReceiptRefund"
                    label="Take back"
                    use-translation
                    @click="showReturn = true"
                />
            </template>
            <BaseMenu white-menu-background has-no-offset menu-width="w-72">
                <BaseMenuItem white-menu-background :title="$t('View details')" :icon="IconEye" @click="showDetail = true" />
                <BaseMenuItem white-menu-background :title="$t('Edit')" :icon="IconEdit" @click="showEdit = true" />
                <BaseMenuItem white-menu-background :title="$t('Borrowing slip')" :icon="IconPrinter" @click="showPrint = true" />
                <BaseMenuItem v-if="rental.pricing" white-menu-background :title="$t('Statement (PDF)')" :icon="IconReceipt" @click="openStatement" />
                <template v-if="canWork">
                    <BaseMenuItem
                        white-menu-background
                        :title="rental.signed_at ? $t('Signature captured: sign again') : $t('Capture signature')"
                        :icon="IconSignature"
                        @click="showSignature = true"
                    />
                    <BaseMenuItem white-menu-background :title="$t('Move the return date')" :icon="IconCalendarPlus" @click="showExtend = true" />
                    <BaseMenuItem
                        v-if="remindable"
                        white-menu-background
                        :title="remindedAt ? $t('Send reminder again') : $t('Send reminder')"
                        :icon="IconMailForward"
                        @click="sendReminder"
                    />
                    <BaseMenuItem v-if="payment.paid_at" white-menu-background :title="$t('Remove paid note')" :icon="IconCashOff" @click="setPayment(false)" />
                    <BaseMenuItem v-if="status.handedOver" white-menu-background :title="$t('Withdraw handover')" :icon="IconArrowBackUp" @click="setHandedOver(false)" />
                    <BaseMenuItem v-if="!status.handedOver" white-menu-background :title="$t('Cancel reservation')" :icon="IconCalendarX" @click="showCancel = true" />
                    <BaseMenuItem v-else white-menu-background :title="$t('Delete')" :icon="IconTrash" @click="showDelete = true" />
                </template>
            </BaseMenu>
        </div>
    </div>

    <issue-of-material-modal v-if="showEdit" :extern-material-issue="rental" :is-extern-or-intern="true" @close="showEdit = false" />
    <SignatureModal v-if="showSignature" :issue="rental" @close="showSignature = false" />
    <ExtendRentalModal v-if="showExtend" :issue="rental" @close="showExtend = false" />
    <EnterExternalIssueReturnModal
        v-if="showReturn"
        :external-issue="rentalWithPayment"
        @close="showReturn = false"
        @payment-updated="onPaymentUpdated"
        @changed="router.reload({ only: ['rentals', 'stats'] })"
    />
    <ExternalMaterialIssueDetailModal v-if="showDetail" :issue="rental" @close="showDetail = false" />
    <CancelReservationModal v-if="showCancel" :rental="rental" @close="showCancel = false" />
    <ConfirmDeleteModal
        v-if="showDelete"
        :title="$t('Delete rental')"
        :description="$t('The rental is deleted and its articles are free again. This cannot be undone.')"
        @closed="showDelete = false"
        @delete="deleteRental"
    />
    <IssuePdfPreviewModal v-if="showPrint" :print-url="route('extern-issue-of-material.print', rental.id)" @close="showPrint = false" />
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import {
    IconAlertTriangle, IconArrowBackUp, IconCalendarClock, IconCalendarPlus, IconCalendarX, IconCashOff, IconEdit,
    IconEye, IconHandGrab, IconMailForward, IconPackageExport, IconPrinter, IconReceipt, IconSignature, IconTrash,
} from '@tabler/icons-vue'
import BaseMenu from '@/Components/Menu/BaseMenu.vue'
import BaseMenuItem from '@/Components/Menu/BaseMenuItem.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import IssueOfMaterialModal from '@/Pages/IssueOfMaterial/IssueOfMaterialModal.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import EnterExternalIssueReturnModal from '@/Pages/IssueOfMaterial/Components/EnterExternalIssueReturnModal.vue'
import ExtendRentalModal from '@/Pages/IssueOfMaterial/Components/ExtendRentalModal.vue'
import SignatureModal from '@/Pages/IssueOfMaterial/Components/SignatureModal.vue'
import IssuePdfPreviewModal from '@/Pages/IssueOfMaterial/Components/IssuePdfPreviewModal.vue'
import ExternalMaterialIssueDetailModal from '@/Pages/IssueOfMaterial/Components/ExternalMaterialIssueDetailModal.vue'
import CancelReservationModal from '@/Pages/IssueOfMaterial/Components/CancelReservationModal.vue'
import { usePermission } from '@/Composeables/Permission.js'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { useTranslation } from '@/Composeables/Translation.js'
import { failedRequestMessage, showAppToast } from '@/Helper/appToast'
import {
    PAYMENT_METHODS, canRemind, paymentMethodLabel, paymentNotice, priceMissing, rentalStatus, withPayment,
} from '@/Pages/IssueOfMaterial/Components/rentalDeskTools.js'

defineOptions({ name: 'RentalRow', components: { IssueOfMaterialModal } })

const props = defineProps({
    rental: { type: Object, required: true },
    /** heutiges Datum (JJJJ-MM-TT) */
    today: { type: String, required: true },
    /** Rückgabe direkt öffnen (Scan hat genau diese Ausleihe gefunden) */
    autoOpenReturn: { type: Boolean, default: false },
})
const emit = defineEmits(['return-opened', 'handed-over'])

const $t = useTranslation()
const { formatCurrency, formatDate } = useInstanceFormat()
const { can, hasAdminRole } = usePermission(usePage().props)
const canWork = computed(() => hasAdminRole() || can('inventory.disposition | inventory.rental'))

const showEdit = ref(false)
const showDetail = ref(false)
const showSignature = ref(false)
const showExtend = ref(false)
const showReturn = ref(false)
const showCancel = ref(false)
const showDelete = ref(false)
const showPrint = ref(false)
const busy = ref(false)

watch(() => props.autoOpenReturn, (open) => {
    if (!open) {
        return
    }
    if (canWork.value) {
        showReturn.value = true
    }
    emit('return-opened')
}, { flush: 'post' })

const status = computed(() => rentalStatus(props.rental, props.today))
const BADGES = {
    reserved: { label: 'Reserved', icon: IconCalendarClock, classes: 'border-info-border bg-info-surface text-info' },
    pickup_today: { label: 'Pickup today', icon: IconCalendarClock, classes: 'border-accent-200 bg-accent-50 text-accent-700' },
    pickup_missed: { label: 'Not collected', icon: IconAlertTriangle, classes: 'border-warning-border bg-warning-surface text-warning' },
    lent: { label: 'Handed over', icon: IconPackageExport, classes: 'border-border-subtle bg-surface-sunken text-text-muted' },
    due_today: { label: 'Due back today', icon: IconPackageExport, classes: 'border-accent-200 bg-accent-50 text-accent-700' },
    overdue: { label: 'Overdue', icon: IconAlertTriangle, classes: 'border-danger-border bg-danger-surface text-danger' },
}
const badge = computed(() => BADGES[status.value.kind])
const nextStep = computed(() => {
    const { kind, days } = status.value
    const count = Math.abs(days ?? 0)
    switch (kind) {
        case 'reserved': return count === 1 ? $t('Pickup tomorrow') : $t('Pickup in {count} days', { count })
        case 'pickup_today': return $t('Ready for pickup today')
        case 'pickup_missed': return count === 1 ? $t('Pickup was due yesterday') : $t('Pickup was due {count} days ago', { count })
        case 'lent': return count === 1 ? $t('Return tomorrow') : $t('Return in {count} days', { count })
        case 'due_today': return $t('Return is due today')
        default: return count === 1 ? $t('Overdue since yesterday') : $t('Overdue for {count} days', { count })
    }
})
const articleSummary = computed(() => (props.rental.articles ?? [])
    .map((article) => `${article.pivot?.quantity ?? 1} × ${article.name}`)
    .join(', ') || $t('No articles'))

/** Bezahlt-Vermerk: die Zeile zeigt ihn sofort */
const payment = ref({
    paid_at: props.rental.paid_at ?? null,
    payment_method: props.rental.payment_method ?? null,
    payment_open: props.rental.payment_open ?? null,
})
watch(
    () => [props.rental.paid_at, props.rental.payment_method, props.rental.payment_open],
    ([paidAt, method, open]) => {
        payment.value = { paid_at: paidAt ?? null, payment_method: method ?? null, payment_open: open ?? null }
    }
)
const paymentNoticeKind = computed(() => paymentNotice(payment.value, props.rental.pricing?.total))
/** Der Rückgabe-Dialog bekommt den Zahlungsstand der Zeile, sonst meldet er nach einem frischen Bezahlt-Vermerk noch „nicht bezahlt“ */
const rentalWithPayment = computed(() => withPayment(props.rental, payment.value))
const missingPrice = computed(() => priceMissing(props.rental, payment.value))
const onPaymentUpdated = (data) => {
    payment.value = data
    router.reload({ only: ['stats'] })
}

/** Überfällige anmahnen: die Zeile zeigt danach, wann zuletzt erinnert wurde */
const remindedAt = ref(props.rental.customer_overdue_notice_sent_at ?? null)
watch(() => props.rental.customer_overdue_notice_sent_at, (value) => { remindedAt.value = value ?? null })
const remindable = computed(() => canRemind(props.rental, props.today))
const sendReminder = async () => {
    try {
        const { data } = await axios.post(route('extern-issue-of-material.remind', props.rental.id))
        remindedAt.value = data.customer_overdue_notice_sent_at
        showAppToast('success', $t('The reminder was sent to {email}.', { email: props.rental.external_email }))
    } catch (error) {
        showAppToast('error', failedRequestMessage(error))
    }
}
const setPayment = async (paid, method = null) => {
    try {
        const { data } = await axios.post(route('extern-issue-of-material.payment', props.rental.id), { paid, payment_method: method })
        payment.value = data
        router.reload({ only: ['stats'] })
    } catch (error) {
        showAppToast('error', failedRequestMessage(error))
    }
}

/** Übergabe an die ausleihende Person eintragen oder zurücknehmen */
const setHandedOver = async (handedOver) => {
    busy.value = true
    try {
        await axios.post(route('extern-issue-of-material.hand-over', props.rental.id), { handed_over: handedOver })
        if (handedOver) {
            emit('handed-over', props.rental.id)
        }
        router.reload({ only: ['rentals', 'stats'] })
    } catch (error) {
        showAppToast('error', failedRequestMessage(error))
    } finally {
        busy.value = false
    }
}

const openStatement = () => {
    window.open(route('extern-issue-of-material.statement', props.rental.id), '_blank', 'noopener')
}
const deleteRental = () => {
    router.delete(route('extern-issue-of-material.destroy', props.rental.id), { preserveState: true, preserveScroll: true })
}
</script>
