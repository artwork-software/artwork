<template>
    <SettingsCard
        :title="$t('Webhooks')"
        :description="$t('Receivers to which artwork sends data as soon as something happens.')"
        :count="endpoints.length"
    >
        <template #actions>
            <BaseUIButton
                label="Add endpoint"
                is-add-button
                @click="openCreate"
            />
        </template>

        <InterfaceStatus :state="statusState" :text="statusText" />

        <SettingsGuideBanner
            class="mb-4"
            variant="static"
            title="How do webhooks work?"
            :paragraphs="[
                'A webhook sends data from artwork to an external system as soon as something happens — no polling required.',
                'Every delivery is signed with the endpoint secret. The secret is shown only once when the endpoint is created.',
                'Failed deliveries are retried with growing delays. The delivery log shows what was sent and how the receiver answered.',
            ]"
        />

        <ul v-if="endpoints.length > 0" class="divide-y divide-border-subtle border-y border-border-subtle">
            <SettingsRow
                v-for="endpoint in endpoints"
                :key="endpoint.id"
                :name="endpoint.name"
                icon="IconWebhook"
                :muted="!endpoint.is_active"
                @open="openEdit(endpoint)"
            >
                <template #chips>
                    <BaseChip :variant="endpoint.is_active ? 'success' : 'neutral'">
                        {{ endpoint.is_active ? $t('Active') : $t('Inactive') }}
                    </BaseChip>
                </template>
                <template #meta>
                    <span class="max-w-full truncate" :title="endpoint.url">{{ endpoint.url }}</span>
                    <span
                        v-for="event in endpoint.subscribed_events"
                        :key="event"
                        class="rounded bg-surface-sunken px-1.5 py-0.5 font-mono text-[11px]"
                    >{{ event }}</span>
                </template>
                <template #actions>
                    <SettingsRowAction
                        icon="IconEdit"
                        :label="$t('Edit')"
                        :subject="endpoint.name"
                        @click="openEdit(endpoint)"
                    />
                    <SettingsRowAction
                        icon="IconHistory"
                        :label="$t('Log')"
                        :subject="endpoint.name"
                        @click="showDeliveries(endpoint)"
                    />
                    <SettingsRowAction
                        icon="IconTrash"
                        :label="$t('Delete')"
                        :subject="endpoint.name"
                        danger
                        @click="endpointToDelete = endpoint"
                    />
                </template>
            </SettingsRow>
        </ul>
        <SettingsListEmpty
            v-else
            :text="$t('No endpoints configured')"
            action-label="Add endpoint"
            @action="openCreate"
        />

        <ArtworkBaseModal
            v-if="showFormModal"
            :title="editing ? 'Edit endpoint' : 'Add endpoint'"
            modal-size="sm:max-w-lg"
            @close="closeForm"
        >
            <form id="webhookEndpointForm" class="space-y-4" @submit.prevent="submitForm">
                <BaseInput
                    id="webhookEndpointName"
                    v-model="form.name"
                    label="Name"
                    required
                    autofocus
                    :error="form.errors.name"
                />
                <div>
                    <BaseInput
                        id="webhookEndpointUrl"
                        v-model="form.url"
                        type="url"
                        label="URL"
                        placeholder="https://"
                        required
                        :error="form.errors.url"
                    />
                    <p class="mt-1 text-xs text-text-muted">{{ $t('Must be https — payloads are signed, but not encrypted.') }}</p>
                </div>
                <fieldset>
                    <legend class="mb-2 font-lexend text-xs font-medium text-text">
                        {{ $t('Events') }} <span class="text-danger">*</span>
                    </legend>
                    <p v-if="availableEvents.length === 0" class="text-xs text-text-muted">
                        {{ $t('No events are available yet.') }}
                    </p>
                    <div v-else class="space-y-2 rounded-lg border border-border-subtle bg-surface-sunken p-3">
                        <BaseCheckbox
                            v-for="event in availableEvents"
                            :key="event.name"
                            :id="'webhookEvent-' + event.name"
                            :model-value="form.subscribed_events.includes(event.name)"
                            :description="$t(event.description)"
                            @update:model-value="(checked) => toggleEvent(event.name, checked)"
                        >
                            <template #label>
                                <span class="font-mono text-xs">{{ event.name }}</span>
                            </template>
                        </BaseCheckbox>
                    </div>
                    <p v-if="form.errors.subscribed_events" class="mt-1 text-[11.5px] text-danger">
                        {{ form.errors.subscribed_events }}
                    </p>
                </fieldset>
                <BaseCheckbox
                    id="webhookEndpointActive"
                    v-model="form.is_active"
                    :label="$t('Active')"
                />
            </form>
            <template #footer>
                <BaseUIButton
                    label="Cancel"
                    is-cancel-button
                    hide-icon
                    :disabled="form.processing"
                    @click="closeForm"
                />
                <BaseUIButton
                    type="submit"
                    form="webhookEndpointForm"
                    label="Save"
                    variant="primary"
                    icon="IconDeviceFloppy"
                    :processing="form.processing"
                    :disabled="form.processing"
                />
            </template>
        </ArtworkBaseModal>

        <ArtworkBaseModal
            v-if="newSecret"
            title="Endpoint secret"
            modal-size="sm:max-w-lg"
            @close="newSecret = null"
        >
            <div class="space-y-3">
                <BaseAlertComponent
                    message="Store this secret in the receiving system now. It is not shown again."
                    use-translation
                    type="warning"
                />
                <div class="flex items-center gap-2 rounded-md border border-border-subtle bg-surface-sunken p-3">
                    <code class="grow break-all font-mono text-xs text-text">{{ newSecret }}</code>
                    <BaseUIButton
                        label="Copy"
                        variant="ghost"
                        size="sm"
                        icon="IconClipboardCopy"
                        @click="copy(newSecret)"
                    />
                </div>
                <p class="text-xs text-text-muted">
                    {{ $t('The receiver verifies the X-Artwork-Signature header as sha256=HMAC_SHA256(timestamp + "." + body, secret).') }}
                </p>
            </div>
            <template #footer>
                <BaseUIButton
                    label="Close"
                    variant="secondary"
                    hide-icon
                    @click="newSecret = null"
                />
            </template>
        </ArtworkBaseModal>

        <ConfirmDeleteModal
            v-if="endpointToDelete"
            :title="$t('Delete endpoint')"
            :description="deleteDescription"
            :loading="deleting"
            @delete="deleteEndpoint"
            @closed="closeDelete"
        />

        <ArtworkBaseModal
            v-if="deliveryEndpoint"
            title="Deliveries"
            :description="deliveryEndpoint.name"
            modal-size="sm:max-w-4xl"
            @close="closeDeliveries"
        >
            <div v-if="loadingDeliveries" class="flex justify-center py-8">
                <PropertyIcon name="IconLoader2" class="size-6 animate-spin text-text-muted" aria-hidden="true"/>
                <span class="sr-only">{{ $t('Loading...') }}</span>
            </div>
            <div v-else-if="deliveries.data && deliveries.data.length" class="overflow-x-auto rounded-lg border border-border-subtle">
                <table class="min-w-full divide-y divide-border-subtle">
                    <thead class="bg-surface-sunken">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-text-muted uppercase">{{ $t('Date') }}</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-text-muted uppercase">{{ $t('Event') }}</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-text-muted uppercase">{{ $t('Status') }}</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-text-muted uppercase">{{ $t('Attempts') }}</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-text-muted uppercase">{{ $t('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="bg-surface divide-y divide-border-subtle">
                        <tr v-for="delivery in deliveries.data" :key="delivery.id">
                            <td class="px-4 py-3 whitespace-nowrap text-sm text-text">{{ formatDate(delivery.created_at) }}</td>
                            <td class="px-4 py-3 whitespace-nowrap font-mono text-xs text-text">{{ delivery.event_name }}</td>
                            <td class="px-4 py-3 whitespace-nowrap text-sm">
                                <span :class="statusClass(delivery.status)" class="px-2 py-1 rounded text-xs font-semibold">
                                    {{ delivery.status }}<template v-if="delivery.response_status"> · {{ delivery.response_status }}</template>
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-sm text-text-muted">{{ delivery.attempt }}</td>
                            <td class="px-4 py-3 whitespace-nowrap text-right text-sm">
                                <!-- Nur erschöpfte Zustellungen: bei pending/failed läuft die Retry-Kette noch -->
                                <BaseUIButton
                                    v-if="delivery.status === 'exhausted'"
                                    label="Send again"
                                    variant="ghost"
                                    size="sm"
                                    icon="IconSend"
                                    @click="redeliver(delivery)"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <EmptyState
                v-else
                icon="IconWebhook"
                :title="$t('No deliveries yet')"
            />
            <template #footer>
                <BaseUIButton
                    label="Close"
                    variant="secondary"
                    hide-icon
                    @click="closeDeliveries"
                />
            </template>
        </ArtworkBaseModal>
    </SettingsCard>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router, useForm, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import axios from 'axios'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import EmptyState from '@/Artwork/Feedback/EmptyState.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import BaseAlertComponent from '@/Components/Alerts/BaseAlertComponent.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import InterfaceStatus from '@/Pages/Interfaces/Components/InterfaceStatus.vue'
import {showAppToast} from '@/Helper/appToast.js'
import {activeEndpointCount, formatDateTime} from '@/Pages/ToolSettings/toolSettingsUx.js'

/**
 * Karte „Webhooks“: Empfänger anlegen, bearbeiten, Zustellprotokoll ansehen, löschen.
 * Erfolgsmeldungen kommen vom Server und erscheinen als Toast.
 */
defineOptions({name: 'WebhookSettings'})

const props = defineProps({
    /** Empfänger mit deliveries_count */
    endpoints: {type: Array, default: () => []},
    availableEvents: {type: Array, default: () => []},
})

const {t} = useI18n()
const page = usePage()

const activeCount = computed(() => activeEndpointCount(props.endpoints))
const statusState = computed(() => {
    if (props.endpoints.length === 0) return 'not_set_up'
    return activeCount.value > 0 ? 'active' : 'inactive'
})
const statusText = computed(() => {
    if (props.endpoints.length === 0) return t('No endpoint yet.')
    return t('{count} active endpoints', {count: activeCount.value}, activeCount.value)
})

const formatDate = formatDateTime

function statusClass(status) {
    return {
        success: 'bg-success-surface text-success',
        pending: 'bg-accent-100 text-accent-700',
        failed: 'bg-special-orange-surface text-special-orange',
        exhausted: 'bg-danger-surface text-danger',
    }[status] || 'bg-surface-sunken text-text'
}

// --- Anlegen und Bearbeiten ---
const EMPTY_FORM = {name: '', url: '', subscribed_events: [], is_active: true}
const showFormModal = ref(false)
const editing = ref(null)
const newSecret = ref(null)
const form = useForm({...EMPTY_FORM})

function openCreate() {
    editing.value = null
    form.defaults({...EMPTY_FORM})
    form.reset()
    form.clearErrors()
    showFormModal.value = true
}

function openEdit(endpoint) {
    editing.value = endpoint
    form.clearErrors()
    form.name = endpoint.name
    form.url = endpoint.url
    form.subscribed_events = [...(endpoint.subscribed_events ?? [])]
    form.is_active = endpoint.is_active
    showFormModal.value = true
}

function closeForm() {
    showFormModal.value = false
    editing.value = null
    form.clearErrors()
}

function toggleEvent(eventName, checked) {
    const selected = form.subscribed_events.filter((name) => name !== eventName)
    if (checked) {
        selected.push(eventName)
    }
    form.subscribed_events = selected
}

function submitForm() {
    if (form.processing) {
        return
    }
    const options = {
        preserveScroll: true,
        onSuccess: (response) => {
            showFormModal.value = false
            // Nur beim Anlegen liefert der Server ein Geheimnis; danach ist es nicht mehr abrufbar.
            newSecret.value = (response?.props ?? page.props).flash?.webhookSecret ?? null
            editing.value = null
            form.reset()
        },
    }

    if (editing.value) {
        form.patch(route('webhooks.update', editing.value.id), options)
    } else {
        form.post(route('webhooks.store'), options)
    }
}

function copy(value) {
    navigator.clipboard.writeText(value)
        .then(() => showAppToast('success', t('Copied to clipboard')))
        .catch(() => showAppToast('error', t('Copying to the clipboard failed.')))
}

// --- Löschen ---
const endpointToDelete = ref(null)
const deleting = ref(false)

const deleteDescription = computed(() => {
    if (!endpointToDelete.value) return ''
    const count = Number(endpointToDelete.value.deliveries_count ?? 0)
    const question = t('Delete the endpoint “{name}”?', {name: endpointToDelete.value.name})
    return count > 0
        ? question + ' ' + t('{count} logged deliveries are removed together with it.', {count}, count)
        : question + ' ' + t('No deliveries have been logged for it yet.')
})

function closeDelete() {
    if (deleting.value) return
    endpointToDelete.value = null
}

function deleteEndpoint() {
    if (!endpointToDelete.value || deleting.value) return
    router.delete(route('webhooks.destroy', endpointToDelete.value.id), {
        preserveScroll: true,
        onStart: () => {
            deleting.value = true
        },
        onSuccess: () => {
            endpointToDelete.value = null
        },
        onFinish: () => {
            deleting.value = false
        },
    })
}

// --- Zustellprotokoll ---
const deliveryEndpoint = ref(null)
const deliveries = ref({data: []})
const loadingDeliveries = ref(false)

function closeDeliveries() {
    deliveryEndpoint.value = null
    deliveries.value = {data: []}
}

async function showDeliveries(endpoint) {
    // Liste des zuvor geöffneten Empfängers nicht stehen lassen (auch nicht bei Ladefehler)
    if (deliveryEndpoint.value?.id !== endpoint.id) {
        deliveries.value = {data: []}
    }
    deliveryEndpoint.value = endpoint
    loadingDeliveries.value = true
    try {
        const response = await axios.get(route('webhooks.deliveries', endpoint.id))
        deliveries.value = response.data.deliveries
    } catch (error) {
        showAppToast('error', t('Failed to load deliveries'))
    } finally {
        loadingDeliveries.value = false
    }
}

function redeliver(delivery) {
    router.post(route('webhooks.deliveries.redeliver', delivery.id), {}, {
        preserveScroll: true,
        onSuccess: () => {
            // Modal kann inzwischen geschlossen sein
            if (deliveryEndpoint.value) {
                showDeliveries(deliveryEndpoint.value)
            }
        },
    })
}
</script>
