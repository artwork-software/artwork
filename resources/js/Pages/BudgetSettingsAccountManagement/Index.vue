<template>
    <BudgetSettingsHeader
        :title="$t('Account management')"
        :description="$t('Maintain the accounts and cost units that can be selected in project budgets.')"
    >
        <SettingsGuideBanner
            variant="banner"
            storage-key="settings-guide.budget.account-management"
            title="How account management works"
            :steps="guideSteps"
            class="mb-4"
        />

        <div class="space-y-4">
            <SettingsCard :title="$t('Account linking')">
                <ArtworkBaseToggle
                    id="budget-account-management-global"
                    :model-value="linkingEnabled"
                    :label="$t('Accounts and cost units are used in each project budget for column 1 and column 2')"
                    :description="$t('Takes effect immediately for all project budgets: columns 1 and 2 become select fields. Budget templates are not affected.')"
                    :disabled="savingLinking"
                    @update:model-value="onLinkingToggle"
                />
            </SettingsCard>

            <SettingsCard v-if="linkingEnabled" :title="$t('Display of account and cost unit')">
                <p class="mb-3 text-sm text-text-muted">
                    {{ $t('Applies to everyone: how accounts and cost units appear in columns 1 and 2 of the project budgets and in the budget export.') }}
                </p>
                <fieldset class="flex flex-col gap-2 sm:flex-row" :disabled="savingDisplayMode">
                    <div v-for="mode in displayModes" :key="mode.id" class="relative flex-1">
                        <input
                            :id="`budget-account-display-${mode.id}`"
                            name="budget-account-display"
                            type="radio"
                            :value="mode.id"
                            :checked="displayMode === mode.id"
                            class="peer absolute inset-0 h-0 w-0 opacity-0"
                            @change="saveDisplayMode(mode.id)"
                        />
                        <label
                            :for="`budget-account-display-${mode.id}`"
                            class="block cursor-pointer rounded-xl border px-4 py-3 text-sm transition
                            peer-checked:border-surface-inverse peer-checked:bg-surface-inverse peer-checked:text-text-inverse
                            border-border-subtle bg-white text-text hover:bg-surface-sunken hover:text-text"
                        >
                            {{ $t(mode.label) }}
                        </label>
                    </div>
                </fieldset>
            </SettingsCard>

            <EntryListCard
                kind="account"
                :rows="accountRows"
                @create="openModal('account')"
                @edit="openModal('account', $event)"
                @delete="deleting = {kind: 'account', row: $event}"
            />

            <EntryListCard
                kind="cost_unit"
                :rows="costUnitRows"
                @create="openModal('cost_unit')"
                @edit="openModal('cost_unit', $event)"
                @delete="deleting = {kind: 'cost_unit', row: $event}"
            />
        </div>

        <EntryModal
            v-if="modal"
            :key="modal.kind + '-' + (modal.entry?.id ?? 'new')"
            :kind="modal.kind"
            :entry="modal.entry"
            :rows="modal.kind === 'account' ? accountRows : costUnitRows"
            @close="modal = null"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t(ENTRY_KINDS[deleting.kind].deleteLabel)"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteEntry"
            @closed="deleting = null"
        />

        <ConfirmDeleteModal
            v-if="confirmingLinkingOff"
            :title="$t('Switch off account linking?')"
            :description="$t('Columns 1 and 2 of all project budgets become free text fields again. Numbers already entered stay in the rows.')"
            :button="$t('Switch off')"
            :loading="savingLinking"
            @delete="saveLinking(false)"
            @closed="confirmingLinkingOff = false"
        />
    </BudgetSettingsHeader>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import BudgetSettingsHeader from '@/Pages/BudgetSettings/BudgetSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import EntryListCard from './Components/EntryListCard.vue'
import EntryModal from './Components/EntryModal.vue'
import {ENTRY_KINDS, toEntryRows} from './Components/entryKinds.js'

const props = defineProps({
    accounts: {type: Array, default: () => []},
    cost_units: {type: Array, default: () => []},
    /** Kontonummer → Zahl der Budgetzeilen */
    accountUsage: {type: [Object, Array], default: () => ({})},
    /** Kostenstellennummer → Zahl der Budgetzeilen */
    costUnitUsage: {type: [Object, Array], default: () => ({})},
    budgetAccountManagementGlobal: {type: Boolean, default: false},
})

const {t} = useI18n()

const guideSteps = [
    {
        title: 'Activate account linking',
        text: 'Enable the switch. Columns 1 and 2 of the project budgets become select fields for accounts and cost units.',
    },
    {
        title: 'Create accounts and cost units',
        text: 'Add the selectable accounts and cost units below and keep them up to date.',
    },
    {
        title: 'Select them in the project budget',
        text: 'In each project budget, pick an account in column 1 and a cost unit in column 2 per row.',
    },
]

const accountRows = computed(() => toEntryRows(props.accounts, 'account', props.accountUsage))
const costUnitRows = computed(() => toEntryRows(props.cost_units, 'cost_unit', props.costUnitUsage))

// --- Kontenverknüpfung: speichert sofort, Ausschalten mit Rückfrage --------------------
const linkingEnabled = ref(Boolean(props.budgetAccountManagementGlobal))
const savingLinking = ref(false)
const confirmingLinkingOff = ref(false)

function onLinkingToggle(enabled) {
    if (!enabled) {
        confirmingLinkingOff.value = true
        return
    }
    saveLinking(true)
}

function saveLinking(enabled) {
    const previous = linkingEnabled.value
    linkingEnabled.value = enabled
    savingLinking.value = true
    router.patch(
        route('budget-settings.account-management.updateBudgetAccountManagementGlobal'),
        {enabled},
        {
            preserveScroll: true,
            // Abgelehntes Speichern: Schalter zeigt wieder den gespeicherten Stand
            onError: () => { linkingEnabled.value = previous },
            onFinish: () => {
                savingLinking.value = false
                confirmingLinkingOff.value = false
            },
        }
    )
}

// --- Anzeige von Konto und Kostenstelle (instanzweit): speichert sofort ----------------
const displayModes = [
    {id: 'both', label: 'Number and name'},
    {id: 'number', label: 'Number only'},
    {id: 'name', label: 'Name only'},
]
const displayMode = ref(usePage().props.budgetAccountDisplay ?? 'both')
const savingDisplayMode = ref(false)

function saveDisplayMode(mode) {
    const previous = displayMode.value
    displayMode.value = mode
    savingDisplayMode.value = true
    router.patch(
        route('budget-settings.account-management.updateDisplay'),
        {mode},
        {
            preserveScroll: true,
            onError: () => { displayMode.value = previous },
            onFinish: () => { savingDisplayMode.value = false },
        }
    )
}

// --- Anlegen, Bearbeiten, Löschen -----------------------------------------------------
const modal = ref(null)
const deleting = ref(null)
const deletingInProgress = ref(false)

function openModal(kind, entry = null) {
    modal.value = {kind, entry}
}

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const {kind, row} = deleting.value
    const text = t(ENTRY_KINDS[kind].deleteText, {name: row.number + ' ' + row.title})
    const usage = row.rows > 0
        ? ' ' + t('It is used in {count} budget rows. These rows keep the number until the entry is permanently deleted from the recycle bin.', {count: row.rows}, row.rows)
        : ''
    return text + usage
})

function deleteEntry() {
    const {kind, row} = deleting.value
    const config = ENTRY_KINDS[kind]
    deletingInProgress.value = true
    router.delete(route(config.destroyRoute, {[config.routeParam]: row.id}), {
        preserveScroll: true,
        onFinish: () => {
            deletingInProgress.value = false
            deleting.value = null
        },
    })
}
</script>
