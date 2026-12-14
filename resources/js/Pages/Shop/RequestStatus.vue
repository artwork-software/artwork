<template>
    <ShopLayout :title="$t('Your request')">
        <ShopBand :title="$t('Request no. {number}', { number: request.number })" :description="request.name">
            <template #icon><IconClipboardCheck class="size-5" stroke-width="1.5" /></template>
        </ShopBand>

        <div class="mx-auto mt-4 max-w-2xl space-y-4">
            <div class="shop-card p-4" aria-live="polite">
                <BaseChip :variant="state.variant">{{ $t(state.label) }}</BaseChip>
                <p class="mt-2 text-sm text-text">{{ $t(state.text) }}</p>
                <p v-if="request.status === 'declined' && request.decline_reason" class="mt-2 whitespace-pre-line rounded-md border border-border-subtle bg-surface-sunken p-3 text-sm text-text">{{ request.decline_reason }}</p>
            </div>

            <div class="shop-card">
                <div class="shop-card-header">
                    <h2 class="font-lexend text-[15px] font-semibold text-text">{{ $t('Details') }}</h2>
                </div>
                <dl class="divide-y divide-border-hairline text-[13.5px]">
                    <div class="flex justify-between gap-6 px-4 py-2.5">
                        <dt class="text-text-muted">{{ request.rental ? $t('Rental period') : $t('Requested period') }}</dt>
                        <dd class="text-right font-medium text-text">{{ formatDate(period.start) }} – {{ formatDate(period.end) }}</dd>
                    </div>
                    <div class="flex justify-between gap-6 px-4 py-2.5">
                        <dt class="text-text-muted">{{ $t('Sent on') }}</dt>
                        <dd class="text-right font-medium text-text">{{ formatDate(request.created_at) }}</dd>
                    </div>
                </dl>
                <ul class="divide-y divide-border-hairline border-t border-border-hairline text-sm">
                    <li v-for="item in request.items" :key="item.name" class="flex items-center justify-between gap-3 px-4 py-2.5">
                        <span class="min-w-0 break-words text-text">{{ item.name }}</span>
                        <span class="shrink-0 tabular-nums text-text-muted">{{ item.quantity }} ×</span>
                    </li>
                </ul>
            </div>

            <p v-if="note" class="shop-card whitespace-pre-line break-words p-4 text-[13px] text-text">{{ note }}</p>

            <Link :href="route('shop.index')" class="shop-button shop-button-secondary">{{ $t('Back to the overview') }}</Link>
        </div>
    </ShopLayout>
</template>

<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { IconClipboardCheck } from '@tabler/icons-vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import ShopLayout from './Layout/ShopLayout.vue'
import ShopBand from './Layout/ShopBand.vue'
import { requestState } from './Composables/shopUi.js'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'

defineOptions({ name: 'ShopRequestStatus' })

const props = defineProps({
    request: { type: Object, required: true },
    note: { type: String, default: '' },
})

const { formatDate } = useInstanceFormat()
const state = computed(() => requestState(props.request))
// nach der Zusage gilt der Zeitraum der Ausleihe
const period = computed(() => (props.request.rental
    ? { start: props.request.rental.issue_date, end: props.request.rental.return_date }
    : { start: props.request.start_date, end: props.request.end_date }))
</script>
