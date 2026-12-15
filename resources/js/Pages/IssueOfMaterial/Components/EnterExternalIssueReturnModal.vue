<template>
    <ArtworkBaseModal
        :title="isRental ? 'Take back rental' : 'Enter return'"
        :description="isRental ? 'Check the returned items and close the rental.' : 'Enter the return of an external material issue'"
        @close="$emit('close')"
    >
        <!-- Verleih: bei der Rückgabe an offene Beträge erinnern, solange die Person noch am Tresen steht -->
        <p v-if="openAmountNotice" class="mb-4 rounded-md border border-warning-border bg-warning-surface p-3 text-sm text-warning" role="alert">
            {{ openAmountNotice }}
        </p>
        <!-- Zustand je Stück: wer nicht einsatzbereit zurückkommt, zählt bis zur Freigabe nicht als verfügbar -->
        <div v-if="positions.length" class="mb-4">
            <h3 class="font-lexend text-sm font-semibold text-text">{{ $t('Condition of the returned items') }}</h3>
            <p class="mb-2 text-xs text-text-muted">
                {{ $t('Leave it at the ready status if everything is fine. Any other status takes the item out of the available stock until it is set back.') }}
            </p>
            <ul class="divide-y divide-border-subtle rounded-lg border border-border-subtle">
                <li v-for="row in rows" :key="row.key" class="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                    <span class="min-w-0 text-sm text-text">
                        <span class="font-medium">{{ row.label }}</span>
                        <span v-if="row.detail" class="ml-1.5 font-mono text-xs text-text-subtle">{{ row.detail }}</span>
                        <span v-if="row.quantity > 1" class="ml-1.5 text-xs text-text-muted tabular-nums">{{ row.quantity }} ×</span>
                    </span>
                    <p v-if="!row.selectable" class="max-w-56 shrink-0 text-right text-xs text-text-muted">
                        {{ $t('No single piece was recorded. Set the status at the piece in the inventory.') }}
                    </p>
                    <div v-else class="w-48 shrink-0">
                        <SearchableSelect
                            v-model="conditions[row.key]"
                            :options="statuses"
                            :search-threshold="99"
                        />
                    </div>
                </li>
            </ul>
        </div>

        <BaseTextarea id="return_remarks" label="Defects after return" v-model="externalIssueForm.return_remarks" :placeholder="$t('Enter return remarks')" />

        <div class="flex items-center justify-between mt-4">
            <BaseUIButton is-cancel-button :label="$t('Cancel')" @click="$emit('close')"/>
            <BaseUIButton is-add-button @click="submit" :label="$t('Save')" :disabled="externalIssueForm.processing"/>
        </div>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import axios from "axios";
import { toastValidationErrors } from "@/Helper/appToast";

import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import BaseTextarea from "@/Artwork/Inputs/BaseTextarea.vue";
import {useForm} from "@inertiajs/vue3";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import SearchableSelect from "@/Artwork/Listbox/SearchableSelect.vue";
import { changedConditions, returnRows } from "@/Pages/IssueOfMaterial/Components/returnConditions.js";
import { paymentNotice } from "@/Pages/IssueOfMaterial/Components/rentalDeskTools.js";
import { useInstanceFormat } from "@/Composeables/InstanceFormat.js";
import { useTranslation } from "@/Composeables/Translation.js";

const props = defineProps({
    externalIssue: {
        type: Object,
        required: false,
        default: () => ({
            material_value: 0.00,
            issue_date: '',
            return_date: '',
            return_remarks: '',
            external_name: '',
            external_address: '',
            external_email: '',
            external_phone: '',
            files: [],
            articles: [],
            special_items: [],
        })
    },
})

const emits = defineEmits(['close'])

const $t = useTranslation()
const { formatCurrency } = useInstanceFormat()
const isRental = computed(() => !!props.externalIssue.is_rental)
const openAmountNotice = computed(() => {
    if (!isRental.value || !props.externalIssue.pricing) {
        return ''
    }
    const kind = paymentNotice(props.externalIssue, props.externalIssue.pricing.total)
    if (kind === 'unpaid') {
        return $t('Not paid yet: {amount}', { amount: formatCurrency(props.externalIssue.pricing.total) })
    }
    if (kind === 'open') {
        return $t('Still to pay: {amount}', { amount: formatCurrency(props.externalIssue.payment_open) })
    }

    return ''
})

const externalIssueForm = useForm({
    return_remarks: props.externalIssue.return_remarks,
    conditions: [],
})

// Positionen mit ihren Einzelstücken und die wählbaren Status; lädt nach, der Dialog ist sofort bedienbar
const positions = ref([])
const statuses = ref([])
const defaultStatusId = ref(null)
const conditions = reactive({})
const rows = computed(() => returnRows(positions.value))

onMounted(async () => {
    try {
        const { data } = await axios.get(route('extern-issue-of-material.return-options', props.externalIssue.id))
        statuses.value = data.statuses
        defaultStatusId.value = data.default_status_id
        for (const row of returnRows(data.positions)) {
            conditions[row.key] = data.default_status_id
        }
        positions.value = data.positions
    } catch (error) {
        // ohne die Angaben bleibt es bei der Rückgabe mit Bemerkung wie bisher
    }
})

const submit = () => {
    externalIssueForm.conditions = changedConditions(rows.value, conditions, defaultStatusId.value)
    externalIssueForm.post(route('extern-issue-of-material.return', props.externalIssue.id), {
        onSuccess: () => {
            emits('close')
        },
        onError: (errors) => toastValidationErrors(errors),
    })
}
</script>
