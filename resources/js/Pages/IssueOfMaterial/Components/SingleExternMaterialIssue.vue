<template>
    <div
        ref="rowElement"
        class="group grid grid-cols-12 gap-4 px-2 py-3 text-sm border-b border-border-subtle hover:bg-gradient-to-r hover:from-surface-sunken hover:to-white relative"
        :class="{ 'bg-warning-surface': isDeepLinkTarget }"
    >
        <span class="pointer-events-none absolute left-0 top-0 h-full w-0.5 bg-accent-500/0 transition-all duration-200 group-hover:bg-accent-500/70"></span>

        <!-- Name -->
        <div class="col-span-3 flex items-start gap-2">
            <input v-if="selectable"
                   type="checkbox"
                   class="mt-1 h-4 w-4 shrink-0 cursor-pointer rounded border-border text-accent-600 focus:ring-accent-600"
                   :checked="selected"
                   :aria-label="$t('Select')"
                   @change="$emit('toggle-select', $event.target.checked)"/>
            <div class="min-w-0">
            <button class="text-left text-accent-600 hover:text-accent-700 hover:underline underline-offset-2"
                    @click="showIssueOfMaterialModal = true">
                {{ externMaterialIssue.name }}
            </button>
            <p v-if="externMaterialIssue.return_remarks" class="text-xs text-text-subtle line-clamp-2 mt-0.5">
                {{ externMaterialIssue.return_remarks }}
            </p>
            <div v-if="externMaterialIssue.articles?.length" class="mt-2 flex items-center gap-2">
                <div class="flex -space-x-2" :aria-label="$t('Issued articles')">
                    <div
                        v-for="article in externMaterialIssue.articles.slice(0, 3)"
                        :key="article.id"
                        class="grid size-8 place-items-center overflow-hidden rounded-lg border-2 border-white bg-surface-sunken text-[10px] font-semibold text-text-subtle shadow-sm"
                        :title="article.name"
                    >
                        <img
                            v-if="article.images?.[0]?.image"
                            :src="'/storage/' + (article.images[0].thumbnail || article.images[0].image)"
                            :alt="article.images[0].alt || article.name"
                            loading="lazy"
                            class="size-full object-cover"
                        >
                        <span v-else aria-hidden="true">{{ article.name?.slice(0, 2).toUpperCase() }}</span>
                    </div>
                </div>
                <span class="text-[11px] text-text-subtle">
                    {{ externMaterialIssue.articles.length }} {{ externMaterialIssue.articles.length === 1 ? $t('article') : $t('articles') }}
                </span>
            </div>
        
            </div>
        </div>

        <!-- Materialwert -->
        <div class="col-span-1 text-xs text-text-muted">
            {{ numberFmt(externMaterialIssue.material_value) }}
            <!-- Leihpreis der Ausgabe (mit Rabatten), wenn Preise hinterlegt sind -->
            <span v-if="externMaterialIssue.pricing" class="mt-0.5 block font-medium text-text" :title="$t('Rental price')">
                {{ numberFmt(externMaterialIssue.pricing.total) }}
            </span>
            <!-- Verleih-Arbeitsplatz: Bezahlt-Vermerk (die Zahlung selbst läuft außerhalb von artwork) -->
            <template v-if="rentalEnabled && externMaterialIssue.is_rental">
                <span
                    v-if="payment.paid_at"
                    class="mt-1 inline-flex items-center gap-1 whitespace-nowrap rounded-full border border-success-border bg-success-surface px-1.5 py-0.5 text-[11px] font-medium text-success"
                    :title="$t('Paid on {date}', { date: formatPaidDate(payment.paid_at) })"
                >
                    {{ $t('Paid') }}<template v-if="payment.payment_method"> · {{ $t(paymentMethodLabel(payment.payment_method)) }}</template>
                </span>
                <!-- seit dem Vermerk hat sich die Summe geändert (Gebühr nach der Zahlung, frühere Rückgabe) -->
                <span
                    v-if="paymentNoticeKind === 'open' || paymentNoticeKind === 'credit'"
                    class="mt-1 inline-flex whitespace-nowrap rounded-full border border-warning-border bg-warning-surface px-1.5 py-0.5 text-[11px] font-medium text-warning"
                    :title="$t('The total has changed since the paid note.')"
                >
                    {{ $t(paymentNoticeKind === 'open' ? 'Still to pay' : 'Credit') }}: {{ numberFmt(Math.abs(payment.payment_open)) }}
                </span>
                <span
                    v-else-if="paymentNoticeKind === 'unpaid'"
                    class="mt-1 inline-flex whitespace-nowrap rounded-full border border-warning-border bg-warning-surface px-1.5 py-0.5 text-[11px] font-medium text-warning"
                >
                    {{ $t('Unpaid') }}
                </span>
            </template>
        </div>

        <!-- Zeitraum -->
        <div class="col-span-2 text-xs text-text-muted cursor-pointer hover:text-text" :title="$t('View details')" @click="showIssueOfMaterialDetailModal = true">
            {{ externMaterialIssue.issue_date_formatted }} – {{ externMaterialIssue.return_date_formatted }}
        </div>

        <!-- Issued by -->
        <div class="col-span-1">
            <UserPopoverTooltip :user="externMaterialIssue.issued_by" width="8" height="8" classes="border-2 border-white rounded-full ring-1 ring-accent-200" />
        </div>

        <!-- External name -->
        <div class="col-span-2 min-w-0 text-xs text-text-muted">
            <div class="truncate" :title="externMaterialIssue.external_name || null">{{ externMaterialIssue.external_name || '—' }}</div>
            <Link v-if="externMaterialIssue.project?.id && firstProjectTabId"
                  :href="route('projects.tab', { project: externMaterialIssue.project.id, projectTab: firstProjectTabId })"
                  class="mt-0.5 block truncate text-[11px] text-text-subtle hover:text-accent-700 hover:underline"
                  :title="externMaterialIssue.project.name">
                {{ externMaterialIssue.project.name }}
            </Link>
        </div>

        <!-- Files -->
        <div class="col-span-1 text-xs">
      <span v-if="externMaterialIssue.files?.length"
            class="inline-flex items-center rounded-md bg-info-surface px-1.5 py-0.5 text-info border border-info-border text-[11px]">
        {{ externMaterialIssue.files.length }}
      </span>
            <span v-else class="text-text-subtle">{{ $t('No Files') }}</span>
        </div>

        <!-- Received by -->
        <div class="col-span-1">
            <UserPopoverTooltip v-if="externMaterialIssue.received_by" :user="externMaterialIssue.received_by" width="8" height="8" classes="border-2 border-white rounded-full ring-1 ring-success-border" />
            <span v-else class="text-[11px] text-text-subtle">—</span>
        </div>

        <!-- Status + Aktionen -->
        <div class="col-span-1 flex flex-wrap items-center justify-end gap-2">
      <span v-if="isReturned"
            class="inline-flex items-center gap-1 rounded-md border border-success-border bg-success-surface px-1.5 py-0.5 text-[11px] text-success">
        <component :is="IconCheck" class="size-3.5" />
        {{ $t('Returned') }}
      </span>
      <!-- Externe Ausgaben bleiben bis zur bestätigten Rückgabe reserviert, auch nach dem Rückgabedatum -->
      <span v-else-if="isOverdue"
            :title="$t('The articles stay reserved until the return is entered.')"
            class="inline-flex items-center gap-1 rounded-md border border-danger-border bg-danger-surface px-1.5 py-0.5 text-[11px] text-danger">
        <component :is="IconAlertTriangle" class="size-3.5" />
        {{ $t('Return open – material blocked') }}
      </span>
      <span v-else-if="externMaterialIssue.return_status === 'not_returned'"
            class="inline-flex items-center gap-1 rounded-md border border-danger-border bg-danger-surface px-1.5 py-0.5 text-[11px] text-danger">
        <component :is="IconAlertTriangle" class="size-3.5" />
        {{ $t('Not returned') }}
      </span>
      <!-- Weder zurück noch überfällig: läuft noch -->
      <span v-else
            class="inline-flex items-center gap-1 rounded-md border border-border-subtle bg-surface-sunken px-1.5 py-0.5 text-[11px] text-text-muted">
        {{ $t('Issued') }}
      </span>
      <!-- Sonderartikel nur melden, wenn noch welche offen sind: ein zusätzliches „Erledigt“ neben
           „Rückgabe offen“ widersprach sich -->
      <span v-if="!externMaterialIssue?.special_items_done && externMaterialIssue?.special_items?.length"
            class="inline-flex items-center gap-1 rounded-md border border-danger-border bg-danger-surface px-1.5 py-0.5 text-[11px] text-danger">
        <component :is="IconAlertTriangle" class="size-3.5" />
        {{ $t('Special items open') }}
      </span>

            <div class="flex items-center gap-2">
                <button type="button" class="cursor-pointer" :title="$t('Print')" :aria-label="$t('Print')" @click="printExternal()">
                    <component :is="IconPrinter" class="size-5" stroke-width="1.5" />
                </button>

                <BaseMenu white-menu-background has-no-offset menu-width="w-fit">
                    <BaseMenuItem white-menu-background :title="$t('View details')" :icon="IconEye" @click="showIssueOfMaterialDetailModal = true" />
                    <BaseMenuItem white-menu-background :title="$t('Edit')" :icon="IconEdit" @click="showIssueOfMaterialModal = true" />
                    <BaseMenuItem white-menu-background :title="$t('Move the return date')" :icon="IconCalendarPlus" @click="showExtendModal = true" v-if="!isReturned && canEnterReturn" />
                    <BaseMenuItem white-menu-background :title="$t('Statement (PDF)')" :icon="IconReceipt" @click="openStatement" v-if="externMaterialIssue.pricing" />
                    <BaseMenuItem
                        v-if="rentalEnabled && externMaterialIssue.is_rental && canEnterReturn"
                        white-menu-background
                        :title="externMaterialIssue.signed_at ? $t('Signature captured: sign again') : $t('Capture signature')"
                        :icon="IconSignature"
                        @click="showSignatureModal = true"
                    />
                    <template v-if="rentalEnabled && externMaterialIssue.is_rental && canEnterReturn">
                        <template v-if="!payment.paid_at">
                            <BaseMenuItem
                                v-for="method in PAYMENT_METHODS"
                                :key="method.value"
                                white-menu-background
                                :title="$t('Paid') + ': ' + $t(method.label)"
                                :icon="IconCash"
                                @click="setPayment(true, method.value)"
                            />
                        </template>
                        <BaseMenuItem v-else white-menu-background :title="$t('Remove paid note')" :icon="IconCashOff" @click="setPayment(false)" />
                    </template>
                    <BaseMenuItem white-menu-background :title="$t('Enter return')" :icon="IconReceiptRefund" @click="showEnterExternalIssueReturnModal = true" v-if="!externMaterialIssue.received_by && canEnterReturn" />
                    <BaseMenuItem white-menu-background :title="$t('Special items closed')" :icon="IconCheck" @click="setSpecialItemsDone" v-if="checkIfStatusOrHasAnySpecialItem" />
                    <BaseMenuItem white-menu-background :title="$t('Delete')" :icon="IconTrash" @click="showIssueOfMaterialConfirmDeleteModal = true" />
                </BaseMenu>
            </div>
        </div>
    </div>

    <!-- Edit -->
    <issue-of-material-modal
        v-if="showIssueOfMaterialModal"
        @close="showIssueOfMaterialModal = false"
        :extern-material-issue="externMaterialIssue"
        :is-extern-or-intern="true"
    />

    <SignatureModal v-if="showSignatureModal" :issue="externMaterialIssue" @close="showSignatureModal = false" />
    <ExtendRentalModal v-if="showExtendModal" :issue="externMaterialIssue" @close="showExtendModal = false" />

    <!-- Return -->
    <EnterExternalIssueReturnModal
        v-if="showEnterExternalIssueReturnModal"
        @close="showEnterExternalIssueReturnModal = false"
        :external-issue="externMaterialIssue"
    />

    <!-- Detail -->
    <ExternalMaterialIssueDetailModal
        :issue="externMaterialIssue"
        v-if="showIssueOfMaterialDetailModal"
        @close="showIssueOfMaterialDetailModal = false"
        :detailed-article="detailedArticle"
    />

    <!-- Delete -->
    <ConfirmDeleteModal
        :title="$t('Delete issue of material')"
        :description="$t('Are you sure you want to delete this issue of material?')"
        v-if="showIssueOfMaterialConfirmDeleteModal"
        @closed="showIssueOfMaterialConfirmDeleteModal = false"
        @delete="deleteIssue"
    />

    <!-- Leihschein-Vorschau vor finaler Erstellung (Abnahme MAT-03 Ref. 1.14) -->
    <IssuePdfPreviewModal
        v-if="showPrintPreview"
        :print-url="route('extern-issue-of-material.print', externMaterialIssue.id)"
        @close="showPrintPreview = false"
    />
</template>

<script setup>
import { createInstanceFormatter } from "@/Helper/instanceFormat.js";
import BaseMenuItem from "@/Components/Menu/BaseMenuItem.vue";
import BaseMenu from "@/Components/Menu/BaseMenu.vue";
import UserPopoverTooltip from "@/Layouts/Components/UserPopoverTooltip.vue";
import IssueOfMaterialModal from "@/Pages/IssueOfMaterial/IssueOfMaterialModal.vue";
import ConfirmDeleteModal from "@/Layouts/Components/ConfirmDeleteModal.vue";
import EnterExternalIssueReturnModal from "@/Pages/IssueOfMaterial/Components/EnterExternalIssueReturnModal.vue";
import ExtendRentalModal from "@/Pages/IssueOfMaterial/Components/ExtendRentalModal.vue";
import SignatureModal from "@/Pages/IssueOfMaterial/Components/SignatureModal.vue";
import IssuePdfPreviewModal from "@/Pages/IssueOfMaterial/Components/IssuePdfPreviewModal.vue";
import ExternalMaterialIssueDetailModal from "@/Pages/IssueOfMaterial/Components/ExternalMaterialIssueDetailModal.vue";
import { IconAlertTriangle, IconCalendarPlus, IconCash, IconCashOff, IconCheck, IconEdit, IconEye, IconPrinter, IconReceipt, IconReceiptRefund, IconSignature, IconTrash } from "@tabler/icons-vue";
import { computed, onMounted, ref, watch } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import { usePermission } from "@/Composeables/Permission.js";
import axios from "axios";
import { failedRequestMessage, showAppToast } from "@/Helper/appToast";
import { PAYMENT_METHODS, paymentMethodLabel, paymentNotice } from "@/Pages/IssueOfMaterial/Components/rentalDeskTools.js";

const props = defineProps({
    externMaterialIssue: {
        type: Object,
        default: () => ({
            id: null,
            material_value: 0.0,
            name: '',
            issue_date: '',
            return_date: '',
            issue_date_formatted: '',
            return_date_formatted: '',
            return_remarks: '',
            external_name: '',
            files: [],
            articles: [],
            special_items: [],
            special_items_done: false,
            issued_by: null,
            received_by: null
        })
    },
    detailedArticle: Object,
    // Auswahlkästchen nur auf der Listenseite mit Sammelleiste, nicht im Projekt-Tab
    selectable: { type: Boolean, default: false },
    selected: { type: Boolean, default: false },
    firstProjectTabId: { type: [Number, String], default: null },
    // Rückgabe direkt öffnen (Scan auf der Listenseite hat genau diese Ausgabe gefunden)
    autoOpenReturn: { type: Boolean, default: false }
});

const emit = defineEmits(['toggle-select', 'return-opened']);

const showIssueOfMaterialModal = ref(false);
const showIssueOfMaterialConfirmDeleteModal = ref(false);
const showEnterExternalIssueReturnModal = ref(false);
const showExtendModal = ref(false);
const showSignatureModal = ref(false);
const showIssueOfMaterialDetailModal = ref(false);

// Spiegelt ExternalIssueController::authorizeReturnHandling — sonst endet der Submit in einem stummen 403
const { can, hasAdminRole } = usePermission(usePage().props);
watch(() => props.autoOpenReturn, (open) => {
    if (!open) {
        return;
    }
    if (!props.externMaterialIssue.received_by && canEnterReturn.value) {
        showEnterExternalIssueReturnModal.value = true;
    }
    emit('return-opened');
}, { flush: 'post' });
const canEnterReturn = computed(() => {
    const currentUserId = usePage().props.auth?.user?.id ?? usePage().props.user?.id ?? null;
    return hasAdminRole()
        || can('inventory.disposition')
        || (!!props.externMaterialIssue.is_rental && can('inventory.rental'))
        || (currentUserId != null && String(props.externMaterialIssue.issued_by?.id) === String(currentUserId));
});

// Deep-Link aus der Rückgabe-Erinnerung: Backend springt auf die richtige
// Seite, hier wird die Zeile hervorgehoben und in den Sichtbereich gescrollt.
const rowElement = ref(null);
const isDeepLinkTarget = computed(
    () => String(usePage().props.urlParameters?.issue ?? '') === String(props.externMaterialIssue.id)
);
onMounted(() => {
    if (isDeepLinkTarget.value) {
        rowElement.value?.scrollIntoView({ block: 'center' });
    }
});

const numberFmt = (v) => {
    // vorher: props.locale/props.currency – beide Props gab es nicht
    return createInstanceFormatter(usePage().props.instanceFormat).formatCurrency(v);
}

const deleteIssue = () => {
    router.delete(route('extern-issue-of-material.destroy', props.externMaterialIssue.id), {
        preserveState: true, preserveScroll: true,
        onSuccess: () => { showIssueOfMaterialModal.value = false; }
    });
};

const setSpecialItemsDone = () => {
    router.post(route('extern-issue-of-material.set-special-items-done', props.externMaterialIssue.id), {}, {
        preserveState: true, preserveScroll: true
    });
};

const checkIfStatusOrHasAnySpecialItem = computed(() => {
    const hasSpecialItems = props.externMaterialIssue?.special_items?.length > 0;
    const isIncomplete = !props.externMaterialIssue?.special_items_done;
    return hasSpecialItems && isIncomplete;
});

// Zurückgegeben: ausdrücklicher Status oder eine eingetragene annehmende Person (ältere Rückgaben
// haben keinen Status, wurden aber angenommen)
const isReturned = computed(() => {
    // counts_as_returned: Backend-Regel (ExternalIssue), dieselbe wie Verfügbarkeit und Filter
    if (typeof props.externMaterialIssue.counts_as_returned === 'boolean') {
        return props.externMaterialIssue.counts_as_returned;
    }
    return props.externMaterialIssue.return_status === 'returned' || Boolean(props.externMaterialIssue.received_by);
});

const isOverdue = computed(() => {
    // overdue_unreturned: Backend-Flag (ExternalIssue), gleiche Regel wie die Reservierung
    if (typeof props.externMaterialIssue.overdue_unreturned === 'boolean') {
        return props.externMaterialIssue.overdue_unreturned;
    }

    // counts_as_returned: dieselbe Regel wie Verfügbarkeit und Filter (Status, „Erhalten von“, Altbestand)
    if (props.externMaterialIssue.counts_as_returned || props.externMaterialIssue.received_by || !props.externMaterialIssue.return_date) {
        return false;
    }

    // return_date kommt als ISO-Instant ("2026-07-30T00:00:00.000000Z") — erst auf
    // das reine Datum kürzen, sonst entsteht "…ZT23:59:59" = Invalid Date.
    const returnDay = String(props.externMaterialIssue.return_date).slice(0, 10);
    const returnDate = new Date(`${returnDay}T23:59:59`);
    return returnDate.getTime() < Date.now();
});

// Erst Vorschau, final erstellt+angehängt wird im Modal (Abnahme MAT-03 Ref. 1.14)
const showPrintPreview = ref(false);
// Verleih-Arbeitsplatz: Bezahlt-Vermerk setzen oder zurücknehmen; die Zeile zeigt ihn sofort
const rentalEnabled = computed(() => !!usePage().props.inventoryRentalEnabled);
const payment = ref({
    paid_at: props.externMaterialIssue.paid_at ?? null,
    payment_method: props.externMaterialIssue.payment_method ?? null,
    payment_open: props.externMaterialIssue.payment_open ?? null,
});
watch(
    () => [props.externMaterialIssue.paid_at, props.externMaterialIssue.payment_method, props.externMaterialIssue.payment_open],
    ([paidAt, method, open]) => {
        payment.value = { paid_at: paidAt ?? null, payment_method: method ?? null, payment_open: open ?? null };
    }
);
const paymentNoticeKind = computed(() => paymentNotice(payment.value, props.externMaterialIssue.pricing?.total));
const formatPaidDate = (value) => createInstanceFormatter(usePage().props.instanceFormat).formatDate(value);
const setPayment = async (paid, method = null) => {
    try {
        const { data } = await axios.post(route('extern-issue-of-material.payment', props.externMaterialIssue.id), {
            paid,
            payment_method: method,
        });
        payment.value = data;
        router.reload({ only: ['stats'] });
    } catch (error) {
        showAppToast('error', failedRequestMessage(error));
    }
};

// Abrechnung der Ausleihe als PDF in einem neuen Tab (wird nicht an die Ausgabe gehängt)
const openStatement = () => {
    window.open(route('extern-issue-of-material.statement', props.externMaterialIssue.id), '_blank', 'noopener');
};

const printExternal = () => {
    showPrintPreview.value = true;
};
</script>

<style scoped>
/* utilities only */
</style>
