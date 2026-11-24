<template>
    <ArtworkBaseModal
        :title="$t('Requests from the shop')"
        :description="$t('Open requests from the public shop. A request reserves nothing until an issue is created from it.')"
        modal-size="sm:max-w-3xl"
        @close="$emit('close')"
    >
        <div v-if="loading" class="space-y-3 animate-pulse" aria-hidden="true">
            <div class="h-24 rounded-lg bg-surface-sunken"></div>
            <div class="h-24 rounded-lg bg-surface-sunken"></div>
        </div>

        <BaseAlertComponent v-else-if="!requests.length" type="info" message="There are no open requests." use-translation />

        <ul v-else class="space-y-4">
            <li v-for="request in requests" :key="request.id" class="rounded-lg border border-border-subtle bg-surface p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-semibold text-text">
                            {{ request.name }}
                            <span v-if="request.organization" class="font-normal text-text-muted">· {{ request.organization }}</span>
                        </p>
                        <p class="text-sm text-text-muted">
                            <a :href="'mailto:' + request.email" class="underline">{{ request.email }}</a>
                            <template v-if="request.phone"> · {{ request.phone }}</template>
                        </p>
                        <p class="mt-1 text-sm text-text">
                            {{ formatDate(request.start_date) }} – {{ formatDate(request.end_date) }}
                            <span class="text-text-subtle">· {{ $t('received on {date}', { date: formatDate(request.created_at) }) }}</span>
                        </p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <BaseUIButton
                            type="button"
                            variant="ghost"
                            is-small
                            icon="IconX"
                            label="Decline"
                            use-translation
                            :disabled="busy"
                            @click="requestToDecline = request"
                        />
                        <BaseUIButton
                            type="button"
                            variant="primary"
                            is-small
                            icon="IconArrowRight"
                            label="Create issue"
                            use-translation
                            :disabled="busy"
                            @click="$emit('convert', request)"
                        />
                    </div>
                </div>

                <p v-if="request.message" class="mt-3 whitespace-pre-line rounded-md bg-surface-sunken p-3 text-sm text-text">{{ request.message }}</p>

                <ul class="mt-3 divide-y divide-border-subtle text-sm">
                    <li v-for="item in request.items" :key="item.article.id" class="flex items-center justify-between gap-3 py-1.5">
                        <span class="min-w-0 truncate">
                            {{ item.article.name }}
                            <span v-if="item.is_trashed" class="ml-1 text-xs text-danger">{{ $t('in the trash') }}</span>
                        </span>
                        <span class="shrink-0 tabular-nums text-text-muted">
                            {{ item.quantity }} ×
                            <template v-if="item.unit_price !== null">{{ formatCurrency(item.unit_price) }}</template>
                        </span>
                    </li>
                </ul>
            </li>
        </ul>

        <ConfirmDeleteModal
            v-if="requestToDecline"
            :title="$t('Decline request')"
            :description="$t('The request from {name} is removed from the open requests. The person is not informed automatically.', { name: requestToDecline.name })"
            z-index="999999"
            @closed="requestToDecline = null"
            @delete="decline"
        />
    </ArtworkBaseModal>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import axios from 'axios'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseAlertComponent from '@/Components/Alerts/BaseAlertComponent.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { failedRequestMessage, showAppToast } from '@/Helper/appToast'

defineOptions({ name: 'ShopRequestsModal' })

const emit = defineEmits(['close', 'convert', 'changed'])
const { formatCurrency, formatDate } = useInstanceFormat()

const loading = ref(true)
const busy = ref(false)
const requests = ref([])
const requestToDecline = ref(null)

const load = async () => {
    try {
        const { data } = await axios.get(route('inventory.shop-requests.index'))
        requests.value = data.requests
    } catch (error) {
        showAppToast('error', failedRequestMessage(error, 'The requests could not be loaded.'))
    } finally {
        loading.value = false
    }
}

const decline = async () => {
    const request = requestToDecline.value
    requestToDecline.value = null
    busy.value = true
    try {
        await axios.post(route('inventory.shop-requests.decline', request.id))
        await load()
        emit('changed')
    } finally {
        busy.value = false
    }
}

onMounted(load)
</script>
