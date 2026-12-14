<template>
    <ToolSettingsHeader>
        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.tool.interfaces"
            title="How does this area work?"
            :paragraphs="[
                'The artwork interface manages API keys with which external systems can read data from your artwork (incoming access).',
                'The Sage interface connects your Sage accounting and imports booking data into the project budgets (outgoing connection).',
            ]"
        />

        <!-- Jede Schnittstelle ist eine eigene, immer offene Karte -->
        <div class="space-y-4 pb-8">
            <ArtworkApiSettings
                v-if="canManageTokens"
                :tokens="tokens"
                :available-scopes="availableScopes"
            />
            <WebhookSettings
                v-if="canManageWebhooks"
                :endpoints="webhookEndpoints"
                :available-events="webhookEvents"
            />
            <SageApiSettings
                v-if="canManageTokens"
                :sage-settings="sageSettings"
                :table-column-order="tableColumnOrder"
                @dirty="sageDirty = $event"
            />
        </div>
    </ToolSettingsHeader>
</template>

<script setup>
import {ref} from 'vue'
import ToolSettingsHeader from '@/Pages/ToolSettings/ToolSettingsHeader.vue'
import SageApiSettings from '@/Pages/Interfaces/Sage/SageApiSettings.vue'
import ArtworkApiSettings from '@/Pages/Interfaces/Artwork/ArtworkApiSettings.vue'
import WebhookSettings from '@/Pages/Interfaces/Webhooks/WebhookSettings.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import {useUnsavedChangesGuard} from '@/Composeables/useUnsavedChangesGuard.js'

/**
 * Tool-Einstellungen, Reiter „Schnittstellen“: API-Schlüssel, Webhooks und Sage stehen als feste
 * Karten untereinander. Wer nur Webhooks verwalten darf, sieht nur diese Karte.
 */
defineOptions({name: 'InterfacesIndex'})

defineProps({
    /** null, solange Sage noch nie gespeichert wurde */
    sageSettings: {type: Object, default: null},
    tableColumnOrder: {type: Array, default: () => []},
    canManageTokens: {type: Boolean, default: false},
    tokens: {type: Array, default: () => []},
    availableScopes: {type: Array, default: () => []},
    canManageWebhooks: {type: Boolean, default: false},
    webhookEndpoints: {type: Array, default: () => []},
    webhookEvents: {type: Array, default: () => []},
})

// Ein Guard für die ganze Seite: Nur das Sage-Formular hat einen Speichern-Knopf
const sageDirty = ref(false)
useUnsavedChangesGuard(() => sageDirty.value)
</script>
