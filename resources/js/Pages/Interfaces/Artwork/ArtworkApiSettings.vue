<template>
    <SettingsCard
        :title="$t('Artwork interface')"
        :description="$t('API keys with which external systems read data from your artwork.')"
        :count="tokens.length"
    >
        <template #actions>
            <BaseUIButton
                label="Create New API Key"
                is-add-button
                @click="showCreateModal = true"
            />
        </template>

        <InterfaceStatus :state="activeCount > 0 ? 'active' : 'not_set_up'" :text="statusText" />

        <SettingsGuideBanner
            class="mb-4"
            variant="static"
            title="How do API keys work?"
            :paragraphs="[
                'An API key is an access token that allows an external application to read data from your artwork.',
                'The token is shown only once after creation — store it securely. Setting an expiry date is recommended.',
                'Revoking a key is permanent and immediately blocks its access. The log lists every request made with a key.',
            ]"
        />

        <ul v-if="tokens.length > 0" class="divide-y divide-border-subtle border-y border-border-subtle">
            <SettingsRow
                v-for="token in tokens"
                :key="token.id"
                :name="token.name"
                icon="IconKey"
                :clickable="false"
                :muted="statusOf(token) !== 'active'"
            >
                <template #chips>
                    <BaseChip :variant="STATUS_VARIANTS[statusOf(token)]">{{ $t(STATUS_LABELS[statusOf(token)]) }}</BaseChip>
                </template>
                <template #meta>
                    <span>{{ $t('Created') }}: {{ formatDateTime(token.created_at) }}</span>
                    <span aria-hidden="true">·</span>
                    <span>{{ $t('Expires') }}: {{ token.expires_at ? formatDateTime(token.expires_at) : $t('Never') }}</span>
                    <template v-if="token.scopes && token.scopes.length">
                        <span aria-hidden="true">·</span>
                        <span
                            v-for="scope in token.scopes"
                            :key="scope"
                            class="rounded bg-surface-sunken px-1.5 py-0.5 font-mono text-[11px]"
                        >{{ scope }}</span>
                    </template>
                    <template v-else>
                        <span aria-hidden="true">·</span>
                        <span class="italic">{{ $t('None — created before permissions were introduced') }}</span>
                    </template>
                </template>
                <template #actions>
                    <SettingsRowAction
                        icon="IconHistory"
                        :label="$t('Log')"
                        :subject="token.name"
                        @click="showLogs(token)"
                    />
                    <SettingsRowAction
                        v-if="statusOf(token) === 'active'"
                        icon="IconTrash"
                        :label="$t('Revoke')"
                        :subject="token.name"
                        danger
                        @click="tokenToRevoke = token"
                    />
                </template>
            </SettingsRow>
        </ul>
        <SettingsListEmpty
            v-else
            :text="$t('No API keys found')"
            action-label="Create New API Key"
            @action="showCreateModal = true"
        />

        <ArtworkBaseModal
            v-if="showCreateModal"
            title="Create New API Key"
            modal-size="sm:max-w-lg"
            @close="closeCreateModal"
        >
            <form id="createApiKeyForm" class="space-y-4" @submit.prevent="createToken">
                <BaseInput
                    id="apiKeyName"
                    v-model="form.name"
                    label="Name"
                    required
                    autofocus
                    :error="form.errors.name"
                />
                <fieldset>
                    <legend class="font-lexend text-xs font-medium text-text">
                        {{ $t('Permissions') }} <span class="text-danger">*</span>
                    </legend>
                    <p class="mt-1 mb-2 text-xs text-text-muted">
                        {{ $t('A key can only do what you allow here. Grant as little as possible.') }}
                    </p>
                    <div class="space-y-2 rounded-lg border border-border-subtle bg-surface-sunken p-3">
                        <BaseCheckbox
                            v-for="scope in availableScopes"
                            :key="scope.id"
                            :id="'apiKeyScope-' + scope.id"
                            :model-value="form.scopes.includes(scope.id)"
                            :description="scope.description"
                            @update:model-value="(checked) => toggleScope(scope.id, checked)"
                        >
                            <template #label>
                                <span class="font-mono text-xs">{{ scope.id }}</span>
                            </template>
                        </BaseCheckbox>
                    </div>
                    <p v-if="form.errors.scopes" class="mt-1 text-[11.5px] text-danger">
                        {{ form.errors.scopes }}
                    </p>
                </fieldset>
                <BaseInput
                    id="apiKeyExpiresAt"
                    v-model="form.expires_at"
                    type="date"
                    label="Expires At"
                    :error="form.errors.expires_at"
                />
            </form>
            <template #footer>
                <BaseUIButton
                    label="Cancel"
                    is-cancel-button
                    hide-icon
                    :disabled="form.processing"
                    @click="closeCreateModal"
                />
                <BaseUIButton
                    type="submit"
                    form="createApiKeyForm"
                    label="Create"
                    variant="primary"
                    icon="IconKey"
                    :processing="form.processing"
                    :disabled="form.processing"
                />
            </template>
        </ArtworkBaseModal>

        <ArtworkBaseModal
            v-if="newlyCreatedToken"
            title="Your new API key"
            modal-size="sm:max-w-lg"
            @close="newlyCreatedToken = null"
        >
            <div class="space-y-3">
                <BaseAlertComponent
                    message="Copy this key now. It is not stored and cannot be shown again — if you lose it, revoke the key and create a new one."
                    use-translation
                    type="warning"
                />
                <div class="flex items-center gap-2 rounded-md border border-border-subtle bg-surface-sunken p-3">
                    <code class="grow break-all font-mono text-xs text-text">{{ newlyCreatedToken }}</code>
                    <BaseUIButton
                        label="Copy"
                        variant="ghost"
                        size="sm"
                        icon="IconClipboardCopy"
                        @click="copyToken(newlyCreatedToken)"
                    />
                </div>
            </div>
            <template #footer>
                <BaseUIButton
                    label="Close"
                    variant="secondary"
                    hide-icon
                    @click="newlyCreatedToken = null"
                />
            </template>
        </ArtworkBaseModal>

        <ConfirmDeleteModal
            v-if="tokenToRevoke"
            :title="$t('Revoke API Key')"
            :description="$t('Revoke the API key “{name}”? Systems using this key lose access immediately. This cannot be undone.', {name: tokenToRevoke.name})"
            :button="$t('Revoke')"
            :loading="revoking"
            @delete="revokeToken"
            @closed="closeRevoke"
        />

        <ArtworkBaseModal
            v-if="showLogModal"
            title="API Logs"
            :description="currentLogToken?.name ?? ''"
            modal-size="sm:max-w-4xl"
            @close="closeLogModal"
        >
            <div v-if="loadingLogs" class="flex justify-center items-center py-8">
                <PropertyIcon name="IconLoader2" class="size-6 animate-spin text-text-muted" aria-hidden="true"/>
                <span class="sr-only">{{ $t('Loading...') }}</span>
            </div>

            <div v-else-if="logs.data && logs.data.length > 0">
                <div class="overflow-x-auto rounded-lg border border-border-subtle">
                    <table class="min-w-full divide-y divide-border-subtle">
                        <thead class="bg-surface-sunken">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-medium text-text-muted uppercase tracking-wider">
                                    {{ $t('Date') }}
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-medium text-text-muted uppercase tracking-wider">
                                    {{ $t('IP') }}
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-medium text-text-muted uppercase tracking-wider">
                                    {{ $t('Method') }}
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-medium text-text-muted uppercase tracking-wider">
                                    {{ $t('URL') }}
                                </th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-medium text-text-muted uppercase tracking-wider">
                                    {{ $t('UserAgent') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="bg-surface divide-y divide-border-subtle">
                            <tr v-for="log in logs.data" :key="log.id" class="hover:bg-surface-hover">
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-text">
                                    {{ formatDate(log.created_at) }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-text-muted">
                                    {{ log.ip }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-sm">
                                    <span
                                        :class="methodClass(log.method)"
                                        class="px-2 py-1 rounded text-xs font-semibold"
                                    >
                                        {{ log.method }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-sm text-text max-w-xs truncate" :title="log.url">
                                    {{ log.url }}
                                </td>
                                <td class="px-4 py-3 text-sm text-text max-w-xs truncate" :title="log.user_agent">
                                    {{ log.user_agent }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 flex items-center justify-between gap-4">
                    <div class="text-sm text-text-muted tabular-nums">
                        {{ $t('Showing') }} {{ logs.from }} {{ $t('to') }} {{ logs.to }} {{ $t('of') }} {{ logs.total }} {{ $t('entries') }}
                    </div>
                    <div class="flex items-center gap-2">
                        <BaseUIButton
                            label="Previous"
                            variant="secondary"
                            size="sm"
                            icon="IconChevronLeft"
                            :disabled="!logs.prev_page_url"
                            @click="loadLogs(logs.current_page - 1)"
                        />
                        <span class="text-sm font-medium text-text-muted tabular-nums">
                            {{ logs.current_page }} / {{ logs.last_page }}
                        </span>
                        <BaseUIButton
                            label="Next"
                            variant="secondary"
                            size="sm"
                            icon="IconChevronRight"
                            :disabled="!logs.next_page_url"
                            @click="loadLogs(logs.current_page + 1)"
                        />
                    </div>
                </div>
            </div>

            <EmptyState
                v-else
                icon="IconHistory"
                :title="$t('No logs found')"
            />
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
import {activeApiKeyCount, apiKeyStatus, formatDateTime} from '@/Pages/ToolSettings/toolSettingsUx.js'

/**
 * Karte „Schnittstelle Artwork“: API-Schlüssel anlegen, Protokoll ansehen, widerrufen.
 * Erfolgsmeldungen kommen vom Server und erscheinen als Toast.
 */
defineOptions({name: 'ArtworkApiSettings'})

const props = defineProps({
    tokens: {type: Array, default: () => []},
    availableScopes: {type: Array, default: () => []},
})

const {t} = useI18n()
const page = usePage()

const STATUS_LABELS = {active: 'Active', expired: 'Expired', revoked: 'Revoked'}
const STATUS_VARIANTS = {active: 'success', expired: 'warning', revoked: 'danger'}

const statusOf = (token) => apiKeyStatus(token)
const activeCount = computed(() => activeApiKeyCount(props.tokens))
const statusText = computed(() => (activeCount.value > 0
    ? t('{count} active API keys', {count: activeCount.value}, activeCount.value)
    : t('No active API key yet.')))

// --- Anlegen ---
const showCreateModal = ref(false)
const newlyCreatedToken = ref(null)
const form = useForm({name: '', expires_at: null, scopes: []})

function closeCreateModal() {
    showCreateModal.value = false
    form.clearErrors()
}

function toggleScope(scopeId, checked) {
    const selected = form.scopes.filter((id) => id !== scopeId)
    if (checked) {
        selected.push(scopeId)
    }
    form.scopes = selected
}

function createToken() {
    if (form.processing) {
        return
    }
    form.post(route('api-management.store'), {
        preserveScroll: true,
        onSuccess: (response) => {
            showCreateModal.value = false
            form.reset()
            // Einzige Gelegenheit, den Klartext zu lesen: er wird serverseitig nicht gespeichert.
            newlyCreatedToken.value = (response?.props ?? page.props).flash?.plainTextToken ?? null
        },
    })
}

function copyToken(token) {
    navigator.clipboard.writeText(token)
        .then(() => showAppToast('success', t('Token copied to clipboard')))
        .catch(() => showAppToast('error', t('Copying to the clipboard failed.')))
}

// --- Widerrufen ---
const tokenToRevoke = ref(null)
const revoking = ref(false)

function closeRevoke() {
    if (revoking.value) return
    tokenToRevoke.value = null
}

function revokeToken() {
    if (!tokenToRevoke.value || revoking.value) return
    router.delete(route('api-management.destroy', tokenToRevoke.value.id), {
        preserveScroll: true,
        onStart: () => {
            revoking.value = true
        },
        onSuccess: () => {
            tokenToRevoke.value = null
        },
        onFinish: () => {
            revoking.value = false
        },
    })
}

// --- Protokoll ---
const emptyLogs = () => ({
    data: [],
    current_page: 1,
    last_page: 1,
    total: 0,
    from: 0,
    to: 0,
    prev_page_url: null,
    next_page_url: null,
})

const showLogModal = ref(false)
const currentLogToken = ref(null)
const logs = ref(emptyLogs())
const loadingLogs = ref(false)

function showLogs(token) {
    currentLogToken.value = token
    showLogModal.value = true
    loadLogs(1)
}

async function loadLogs(pageNumber = 1) {
    if (!currentLogToken.value) return
    loadingLogs.value = true
    try {
        const response = await axios.get(route('tool.interfaces.api.logs', currentLogToken.value.id), {
            params: {page: pageNumber},
        })
        logs.value = response.data.logs
    } catch (error) {
        showAppToast('error', t('Failed to load logs'))
    } finally {
        loadingLogs.value = false
    }
}

function closeLogModal() {
    showLogModal.value = false
    currentLogToken.value = null
    logs.value = emptyLogs()
}

const formatDate = formatDateTime

function methodClass(method) {
    const classes = {
        GET: 'bg-accent-100 text-accent-700',
        POST: 'bg-success-surface text-success',
        PUT: 'bg-warning-surface text-warning',
        PATCH: 'bg-special-orange-surface text-special-orange',
        DELETE: 'bg-danger-surface text-danger',
    }
    return classes[method] || 'bg-surface-sunken text-text'
}
</script>
