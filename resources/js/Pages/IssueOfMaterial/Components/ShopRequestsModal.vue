<template>
    <ArtworkBaseModal
        :title="$t('Requests from the shop')"
        :description="$t('Open requests from the public shop. A request reserves nothing until an issue is created from it.')"
        modal-size="sm:max-w-3xl"
        @close="$emit('close')"
    >
        <div class="mb-4 inline-flex rounded-lg border border-border-subtle bg-surface p-0.5" role="tablist">
            <button
                v-for="option in views"
                :key="option.value"
                type="button"
                role="tab"
                class="rounded-md px-3 py-1 text-sm"
                :class="view === option.value ? 'bg-accent-50 font-semibold text-accent-700' : 'text-text-muted hover:bg-surface-sunken'"
                :aria-selected="view === option.value"
                @click="switchView(option.value)"
            >
                {{ $t(option.label) }}
            </button>
        </div>

        <!-- An der Kasse: Anfrage nach Nummer oder Name finden -->
        <div v-if="requests.length > 3 || search" class="mb-4 max-w-xs">
            <BaseInput
                id="shop-requests-search"
                v-model="search"
                type="search"
                :label="$t('Search')"
                :show-label="false"
                without-translation
                :placeholder="$t('Request number or name')"
            />
        </div>

        <div v-if="loading" class="space-y-3 animate-pulse" aria-hidden="true">
            <div class="h-24 rounded-lg bg-surface-sunken"></div>
            <div class="h-24 rounded-lg bg-surface-sunken"></div>
        </div>

        <BaseAlertComponent
            v-else-if="!requests.length"
            type="info"
            :message="view === 'open' ? 'There are no open requests.' : 'No request has been handled yet.'"
            use-translation
        />

        <ul v-else class="space-y-4">
            <li v-if="!visibleRequests.length" class="text-sm text-text-muted">{{ $t('No request matches the search.') }}</li>
            <li v-for="request in visibleRequests" :key="request.id" class="rounded-lg border border-border-subtle bg-surface p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-semibold text-text">
                            <span class="mr-1.5 rounded-md bg-surface-sunken px-1.5 py-0.5 font-mono text-xs font-medium tabular-nums text-text-muted">{{ $t('No. {number}', { number: request.id }) }}</span>
                            {{ request.name }}
                            <span v-if="request.organization" class="font-normal text-text-muted">· {{ request.organization }}</span>
                        </p>
                        <p class="text-sm text-text-muted">
                            <a v-if="request.email" :href="'mailto:' + request.email" class="underline">{{ request.email }}</a>
                            <span v-else>{{ $t('no e-mail address') }}</span>
                            <template v-if="request.phone"> · {{ request.phone }}</template>
                        </p>
                        <p class="mt-1 text-sm text-text">
                            {{ formatDate(request.start_date) }} – {{ formatDate(request.end_date) }}
                            <span class="text-text-subtle">· {{ $t('received on {date}', { date: formatDate(request.created_at) }) }}</span>
                        </p>
                    </div>

                    <div v-if="request.status === 'open'" class="flex shrink-0 gap-2">
                        <BaseUIButton
                            type="button"
                            variant="ghost"
                            is-small
                            icon="IconX"
                            label="Decline"
                            use-translation
                            :disabled="busy"
                            @click="startDecline(request)"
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
                    <div v-else class="shrink-0 text-right text-sm">
                        <BaseChip :variant="request.status === 'converted' ? 'success' : 'neutral'">
                            {{ request.status === 'converted' ? $t('Issue created') : $t('Request declined') }}
                        </BaseChip>
                        <p class="mt-1 text-xs text-text-subtle">
                            {{ formatDate(request.handled_at) }}<template v-if="request.handled_by"> · {{ request.handled_by }}</template>
                        </p>
                        <button
                            v-if="request.status === 'declined'"
                            type="button"
                            class="mt-1 block w-full text-right text-accent-600 underline disabled:opacity-50"
                            :disabled="busy"
                            @click="reopen(request)"
                        >
                            {{ $t('Reopen request') }}
                        </button>
                        <a
                            v-if="request.external_issue"
                            :href="route('extern-issue-of-material.index', { issue: request.external_issue.id })"
                            class="mt-1 inline-block text-accent-600 underline"
                        >
                            {{ request.external_issue.name }}
                        </a>
                    </div>
                </div>

                <!-- Ablehnen: Begründung und Mail an die anfragende Person, direkt an der Anfrage -->
                <form
                    v-if="declining?.id === request.id"
                    class="mt-3 space-y-3 rounded-md border border-border-subtle bg-surface-sunken p-3"
                    @submit.prevent="decline"
                >
                    <BaseCheckbox
                        v-if="request.email"
                        :id="'shop-request-decline-notify-' + request.id"
                        v-model="declineForm.notify"
                        :label="$t('Inform {email} by e-mail', { email: request.email })"
                    />
                    <BaseTextarea
                        :id="'shop-request-decline-reason-' + request.id"
                        v-model="declineForm.reason"
                        label="Reason (optional)"
                        :maxlength="2000"
                        rows="3"
                    />
                    <p class="text-xs text-text-muted">
                        {{ declineForm.notify && request.email
                            ? $t('The reason is part of the e-mail and stays visible in the archive.')
                            : $t('The person is not informed. The reason stays visible in the archive.') }}
                    </p>
                    <div class="flex justify-end gap-2">
                        <BaseUIButton type="button" variant="ghost" is-small hide-icon label="Cancel" use-translation :disabled="busy" @click="declining = null" />
                        <BaseUIButton type="submit" variant="danger" is-small icon="IconX" label="Decline request" use-translation :processing="busy" :disabled="busy" />
                    </div>
                </form>

                <p v-if="request.message" class="mt-3 whitespace-pre-line rounded-md bg-surface-sunken p-3 text-sm text-text">{{ request.message }}</p>
                <p v-if="request.decline_reason" class="mt-3 whitespace-pre-line rounded-md border border-border-subtle p-3 text-sm text-text">
                    <span class="block text-xs font-semibold text-text-muted">{{ $t('Reason for declining') }}</span>
                    {{ request.decline_reason }}
                </p>

                <ul class="mt-3 divide-y divide-border-subtle text-sm">
                    <li v-for="item in request.items" :key="item.article.id" class="flex items-center justify-between gap-3 py-1.5">
                        <span class="min-w-0 truncate">
                            {{ item.article.name }}
                            <span v-if="item.is_trashed" class="ml-1 text-xs text-danger">{{ $t('in the trash') }}</span>
                            <!-- Engpass im angefragten Zeitraum: vor dem Übernehmen sichtbar -->
                            <span
                                v-else-if="item.available !== null && item.available !== undefined && item.available < item.quantity"
                                class="ml-1 inline-flex items-center gap-1 rounded-full border border-warning-border bg-warning-surface px-1.5 py-0.5 text-xs font-medium text-warning"
                            >
                                <IconAlertTriangle class="size-3" stroke-width="2" aria-hidden="true" />
                                {{ item.available === 0 ? $t('not available in this period') : $t('only {count} available in this period', { count: item.available }) }}
                            </span>
                        </span>
                        <span class="shrink-0 tabular-nums text-text-muted">
                            {{ item.quantity }} ×
                            <template v-if="item.unit_price !== null">{{ formatCurrency(item.unit_price) }}</template>
                        </span>
                    </li>
                </ul>
            </li>
        </ul>

        <div v-if="view === 'handled' && !loading" class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-text-muted">
                {{ retentionDays > 0
                    ? $t('Handled requests and their contact data are deleted automatically after {days} days.', { days: retentionDays })
                    : $t('Handled requests are kept until they are deleted manually. A retention period can be set in the inventory settings.') }}
            </p>
            <BaseUIButton
                v-if="hasMore"
                type="button"
                variant="ghost"
                is-small
                hide-icon
                label="Load more"
                use-translation
                :processing="loadingMore"
                :disabled="loadingMore"
                @click="loadMore"
            />
        </div>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import axios from 'axios'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseAlertComponent from '@/Components/Alerts/BaseAlertComponent.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import { filterShopRequests } from './lentOverviewTools.js'
import BaseTextarea from '@/Artwork/Inputs/BaseTextarea.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { failedRequestMessage, showAppToast } from '@/Helper/appToast'
import { useTranslation } from '@/Composeables/Translation.js'
import { IconAlertTriangle } from '@tabler/icons-vue'

defineOptions({ name: 'ShopRequestsModal' })

const emit = defineEmits(['close', 'convert', 'changed'])
const { formatCurrency, formatDate } = useInstanceFormat()
const $t = useTranslation()

const views = [
    { value: 'open', label: 'Open' },
    { value: 'handled', label: 'Handled' },
]

const view = ref('open')
const loading = ref(true)
const loadingMore = ref(false)
const busy = ref(false)
const requests = ref([])
const hasMore = ref(false)
const retentionDays = ref(0)
const page = ref(1)
const declining = ref(null)
const search = ref('')
const visibleRequests = computed(() => filterShopRequests(requests.value, search.value))
const declineForm = reactive({ reason: '', notify: true })

const fetchRequests = async () => {
    const params = view.value === 'handled' ? { status: 'handled', page: page.value } : {}
    const { data } = await axios.get(route('inventory.shop-requests.index', params))
    hasMore.value = data.has_more
    retentionDays.value = data.retention_days
    return data.requests
}

const load = async () => {
    page.value = 1
    try {
        requests.value = await fetchRequests()
    } catch (error) {
        showAppToast('error', failedRequestMessage(error, 'The requests could not be loaded.'))
    } finally {
        loading.value = false
    }
}

const loadMore = async () => {
    loadingMore.value = true
    page.value += 1
    try {
        requests.value = [...requests.value, ...(await fetchRequests())]
    } catch (error) {
        page.value -= 1
        showAppToast('error', failedRequestMessage(error, 'The requests could not be loaded.'))
    } finally {
        loadingMore.value = false
    }
}

const switchView = (value) => {
    if (view.value === value) {
        return
    }
    view.value = value
    declining.value = null
    loading.value = true
    requests.value = []
    load()
}

const startDecline = (request) => {
    declineForm.reason = ''
    declineForm.notify = Boolean(request.email)
    declining.value = request
}

const decline = async () => {
    const request = declining.value
    busy.value = true
    try {
        await axios.post(route('inventory.shop-requests.decline', request.id), {
            reason: declineForm.reason,
            notify: declineForm.notify,
        })
        declining.value = null
        await load()
        emit('changed')
    } catch (error) {
        showAppToast('error', failedRequestMessage(error))
    } finally {
        busy.value = false
    }
}

// versehentlich abgelehnt: zurück in die offenen Anfragen (eine bereits versandte Absage bleibt versandt)
const reopen = async (request) => {
    busy.value = true
    try {
        await axios.post(route('inventory.shop-requests.reopen', request.id))
        showAppToast('success', $t('The request from {name} is open again.', { name: request.name }))
        await load()
        emit('changed')
    } catch (error) {
        showAppToast('error', failedRequestMessage(error))
    } finally {
        busy.value = false
    }
}

onMounted(load)
</script>
