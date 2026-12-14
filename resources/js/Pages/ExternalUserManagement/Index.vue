<template>
    <ToolSettingsHeader>
        <template v-if="canManageSources" #actions>
            <BaseUIButton
                label="Add Source"
                is-add-button
                @click="showCreateSourceModal = true"
            />
        </template>

        <HowItWorksPanel />

        <div class="mt-6 pb-8">
            <h2 class="mb-4 font-lexend text-[15px] font-semibold text-text">{{ $t('External User Sources') }}</h2>

            <SettingsGuideBanner
                v-if="!canManageSources"
                class="mb-4"
                variant="static"
                title="Only artwork admins can manage directory sources"
                :paragraphs="[
                    'Directory sources decide who can sign in to which account. Adding, changing, activating or deleting a source is therefore reserved for artwork admins. You can still test connections and start a synchronization.',
                ]"
            />

            <!-- Sources List -->
            <div v-if="sources.length > 0" class="space-y-4">
                <SettingsCard
                    v-for="source in sources"
                    :key="source.id"
                    :title="source.name"
                >
                    <template #actions>
                        <BaseUIButton
                            v-if="source.type === 'ldap'"
                            :label="syncingSource === source.id ? 'Syncing...' : 'Sync now'"
                            variant="secondary"
                            size="sm"
                            icon="IconRefresh"
                            :processing="syncingSource === source.id"
                            :disabled="syncingSource !== null || !source.active"
                            :title="!source.active ? $t('Activate this source before syncing') : undefined"
                            @click="syncSource(source)"
                        />
                        <BaseUIButton
                            :label="testingConnection === source.id ? 'Testing...' : 'Test Connection'"
                            variant="secondary"
                            size="sm"
                            icon="IconPlugConnected"
                            :processing="testingConnection === source.id"
                            :disabled="testingConnection !== null"
                            @click="testConnection(source)"
                        />
                        <SettingsRowAction
                            v-if="canManageSources"
                            icon="IconEdit"
                            :label="$t('Edit')"
                            :subject="source.name"
                            @click="editingSource = source"
                        />
                        <SettingsRowAction
                            v-if="canManageSources"
                            icon="IconTrash"
                            :label="$t('Delete')"
                            :subject="source.name"
                            danger
                            @click="sourceToDelete = source"
                        />
                    </template>

                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-text-subtle">
                        <BaseChip :variant="source.active ? 'success' : 'neutral'">
                            {{ source.active ? $t('Active') : $t('Inactive') }}
                        </BaseChip>
                        <span>{{ source.type === 'ldap' ? 'LDAP' : 'OIDC' }}</span>
                        <template v-if="source.config?.host">
                            <span aria-hidden="true">·</span>
                            <span>{{ source.config.host }}</span>
                        </template>
                        <template v-else-if="source.config?.discovery_url">
                            <span aria-hidden="true">·</span>
                            <span class="max-w-xs truncate" :title="source.config.discovery_url">{{ source.config.discovery_url }}</span>
                        </template>
                        <!-- Nur LDAP wird abgeglichen; OIDC-Konten entstehen bei der Anmeldung -->
                        <template v-if="source.type === 'ldap'">
                            <span aria-hidden="true">·</span>
                            <span :data-last-sync="source.id">
                                {{ $t('Last synchronization') }}:
                                <span class="font-medium tabular-nums text-text">
                                    {{ formatDateTime(source.last_synced_at) || $t('not yet synchronized') }}
                                </span>
                            </span>
                        </template>
                    </div>

                    <!-- Fehlgeschlagener Verbindungstest (Erfolg kommt als Meldung) -->
                    <p v-if="connectionTestError[source.id]" class="mt-3 text-xs text-danger" role="alert">
                        {{ connectionTestError[source.id] }}
                    </p>

                    <!-- Laufender oder fehlgeschlagener Abgleich (Erfolg kommt als Meldung) -->
                    <div
                        v-if="syncResult[source.id]"
                        class="mt-3 text-xs"
                        :class="syncResult[source.id].success === false ? 'text-danger' : 'text-text-subtle'"
                        :role="syncResult[source.id].success === false ? 'alert' : 'status'"
                    >
                        <div>{{ syncResult[source.id].message }}</div>
                        <div v-if="syncResult[source.id].error" class="mt-1 break-all opacity-80">
                            {{ syncResult[source.id].error }}
                        </div>
                    </div>

                    <!-- Group Mappings -->
                    <div v-if="source.group_mappings && source.group_mappings.length > 0" class="mt-5">
                        <h3 class="mb-2 font-lexend text-sm font-semibold text-text">
                            {{ $t('Group Mappings') }}
                            <span class="ml-1 text-xs font-normal tabular-nums text-text-subtle">{{ source.group_mappings.length }}</span>
                        </h3>
                        <SettingsGuideBanner
                            class="mb-2"
                            variant="static"
                            title="What do group mappings do?"
                            :paragraphs="[
                                'Each mapping automatically assigns the stored artwork roles to every user in the respective directory group — applied on every synchronization.',
                            ]"
                        />
                        <ul class="divide-y divide-border-subtle border-y border-border-subtle">
                            <SettingsRow
                                v-for="mapping in source.group_mappings"
                                :key="mapping.id"
                                :name="mapping.ad_group_name"
                                icon="IconUsersGroup"
                                :clickable="false"
                            >
                                <template #meta>
                                    <span>{{ affectedAccountsText(mapping) }}</span>
                                    <template v-if="mapping.include_nested_groups">
                                        <span aria-hidden="true">·</span>
                                        <span>{{ $t('including nested groups') }}</span>
                                    </template>
                                </template>
                                <template #actions>
                                    <SettingsRowAction
                                        icon="IconTrash"
                                        :label="$t('Delete')"
                                        :subject="mapping.ad_group_name"
                                        danger
                                        :disabled="!mapping.can_delete"
                                        :disabled-hint="$t('Only artwork admins can delete this group mapping, because it assigns the admin role or permissions you do not hold yourself.')"
                                        @click="mappingToDelete = mapping"
                                    />
                                </template>
                            </SettingsRow>
                        </ul>
                    </div>
                </SettingsCard>
            </div>

            <SettingsListEmpty
                v-else
                :text="$t('No external user sources configured yet.')"
                :action-label="canManageSources ? 'Add Source' : ''"
                @action="showCreateSourceModal = true"
            />
        </div>

        <!-- Create/Edit Source Modal -->
        <SourceModal
            v-if="canManageSources && (showCreateSourceModal || editingSource)"
            :show="showCreateSourceModal || !!editingSource"
            :source="editingSource"
            :roles="roles"
            @close="closeModal"
            @saved="handleSourceSaved"
        />

        <!-- Quelle löschen -->
        <ConfirmDeleteModal
            v-if="canManageSources && sourceToDelete"
            :title="$t('Delete Source')"
            :description="sourceDeleteDescription"
            :loading="deletingSource"
            @closed="closeSourceDelete"
            @delete="deleteSource"
        />

        <!-- Gruppenzuordnung löschen -->
        <ConfirmDeleteModal
            v-if="mappingToDelete"
            :title="$t('Delete group mapping')"
            :description="mappingDeleteDescription"
            :loading="deletingMapping"
            @closed="closeMappingDelete"
            @delete="deleteMapping"
        />
    </ToolSettingsHeader>
</template>

<script setup>
import {computed, reactive, ref} from 'vue'
import {router, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import axios from 'axios'
import ToolSettingsHeader from '@/Pages/ToolSettings/ToolSettingsHeader.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import SourceModal from './Components/SourceModal.vue'
import HowItWorksPanel from './Components/HowItWorksPanel.vue'
import {showAppToast} from '@/Helper/appToast.js'
import {formatDateTime} from '@/Pages/ToolSettings/toolSettingsUx.js'

/**
 * Tool-Einstellungen, Reiter „Externe Nutzerverwaltung“: Verzeichnisquellen (LDAP, OIDC) mit
 * Verbindungstest, Abgleich und ihren Gruppenzuordnungen. Erfolg erscheint als Toast (die Seite
 * zeigt Server-Meldungen selbst an, siehe FLASH_HANDLED_BY_PAGE in AppLayout), Fehler stehen
 * zusätzlich an der Quelle.
 */
defineOptions({name: 'ExternalUserManagementIndex'})

const props = defineProps({
    /** Quellen mit group_mappings (je affected_accounts_count, can_delete), external_users_count, last_synced_at */
    sources: {type: Array, default: () => []},
    roles: {type: Array, default: () => []},
    canManageSources: {type: Boolean, default: false},
})

const {t} = useI18n()
const page = usePage()

/** Server-Meldung des letzten Requests als Toast, sonst der Rückfalltext */
function toastFlashSuccess(response, fallback) {
    showAppToast('success', (response?.props ?? page.props).flash?.success || t(fallback))
}

// --- Quelle anlegen, bearbeiten, löschen ---
const showCreateSourceModal = ref(false)
const editingSource = ref(null)
const sourceToDelete = ref(null)
const deletingSource = ref(false)

function closeModal() {
    showCreateSourceModal.value = false
    editingSource.value = null
}

function handleSourceSaved() {
    closeModal()
    showAppToast('success', page.props.flash?.success || t('Saved'))
    router.reload({only: ['sources']})
}

const sourceDeleteDescription = computed(() => {
    if (!sourceToDelete.value) return ''
    const count = Number(sourceToDelete.value.external_users_count ?? 0)
    const question = t('Delete the source “{name}”?', {name: sourceToDelete.value.name})
    return count > 0
        ? question + ' ' + t('{count} accounts are linked to it. This cannot be undone.', {count}, count)
        : question + ' ' + t('No account is linked to it. This cannot be undone.')
})

function closeSourceDelete() {
    if (deletingSource.value) return
    sourceToDelete.value = null
}

function deleteSource() {
    if (!sourceToDelete.value || deletingSource.value) return

    router.delete(route('tool.external-user-management.sources.destroy', {
        externalUserSource: sourceToDelete.value.id,
    }), {
        preserveScroll: true,
        onStart: () => {
            deletingSource.value = true
        },
        onSuccess: (response) => {
            sourceToDelete.value = null
            toastFlashSuccess(response, 'Deleted')
        },
        onFinish: () => {
            deletingSource.value = false
        },
    })
}

// --- Gruppenzuordnung löschen ---
const mappingToDelete = ref(null)
const deletingMapping = ref(false)

function affectedAccountsText(mapping) {
    const count = Number(mapping.affected_accounts_count ?? 0)
    return count > 0
        ? t('{count} accounts in this group', {count}, count)
        : t('No account in this group yet')
}

const mappingDeleteDescription = computed(() => {
    if (!mappingToDelete.value) return ''
    const count = Number(mappingToDelete.value.affected_accounts_count ?? 0)
    const question = t('Delete the group mapping for “{name}”?', {name: mappingToDelete.value.ad_group_name})
    return count > 0
        ? question + ' ' + t('{count} accounts receive roles and permissions through it. They lose them at the next synchronization or sign-in.', {count}, count)
        : question + ' ' + t('No account currently receives roles or permissions through it.')
})

function closeMappingDelete() {
    if (deletingMapping.value) return
    mappingToDelete.value = null
}

function deleteMapping() {
    if (!mappingToDelete.value || deletingMapping.value) return

    router.delete(route('tool.external-user-management.group-mappings.destroy', {
        externalUserGroupMapping: mappingToDelete.value.id,
    }), {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            deletingMapping.value = true
        },
        onSuccess: (response) => {
            mappingToDelete.value = null
            toastFlashSuccess(response, 'Deleted')
        },
        // Abgelehnt (z. B. 403) oder nicht angekommen: der Dialog bleibt offen und lässt sich abbrechen
        onFinish: () => {
            deletingMapping.value = false
        },
    })
}

// --- Abgleich ---
const syncingSource = ref(null)
const syncResult = reactive({})

async function syncSource(source) {
    if (syncingSource.value) return

    syncingSource.value = source.id
    syncResult[source.id] = null

    try {
        const response = await axios.post(
            route('tool.external-user-management.sources.sync', {
                externalUserSource: source.id,
            }),
            {},
            { skipErrorToast: true } // Fehler steht an der Quelle
        )

        syncResult[source.id] = {
            success: true,
            message: response.data.message,
        }

        await waitForSyncCompletion(source.id)
    } catch (error) {
        syncResult[source.id] = {
            success: false,
            message: error.response?.data?.message || error.message || t('Sync failed'),
        }
    } finally {
        syncingSource.value = null
    }
}

async function waitForSyncCompletion(sourceId) {
    const terminalStatuses = ['completed', 'failed', 'cancelled']

    for (let attempt = 0; attempt < 900; attempt += 1) {
        await new Promise((resolve) => window.setTimeout(resolve, 2000))

        const response = await axios.get(
            route('tool.external-user-management.sources.sync-status', {
                externalUserSource: sourceId,
            })
        )
        const status = response.data

        if (status.status === 'completed') {
            // Erfolg als Meldung; die Quelle zeigt danach den neuen Zeitpunkt des letzten Abgleichs
            syncResult[sourceId] = null
            showAppToast('success', syncSummary(status))
            router.reload({only: ['sources']})

            return
        }

        syncResult[sourceId] = {
            success: !['failed', 'cancelled'].includes(status.status),
            message: status.message,
            error: status.error,
        }

        if (terminalStatuses.includes(status.status)) {
            return
        }
    }

    throw new Error(t('The synchronization is still running. You can leave this page and check again later.'))
}

function syncSummary(status) {
    if (!status.result) return status.message
    return status.message + ' '
        + t('Processed') + ': ' + status.result.total + ', '
        + t('Synchronized') + ': ' + status.result.synced + ', '
        + t('Skipped') + ': ' + status.result.skipped
}

// --- Verbindungstest ---
const testingConnection = ref(null)
const connectionTestError = reactive({})

async function testConnection(source) {
    if (testingConnection.value !== null) return
    testingConnection.value = source.id
    connectionTestError[source.id] = null

    try {
        const response = await axios.post(
            route('tool.external-user-management.sources.test-connection', {
                externalUserSource: source.id,
            }),
            {},
            { skipErrorToast: true } // Ergebnis steht an der Quelle
        )

        if (response.data.success) {
            showAppToast('success', response.data.message)
        } else {
            connectionTestError[source.id] = response.data.message
        }
    } catch (error) {
        connectionTestError[source.id] = error.response?.data?.message || t('Connection test failed')
    } finally {
        testingConnection.value = null
    }
}
</script>
