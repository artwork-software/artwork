<template>
    <ShiftSettingsHeader :title="$t('User Contracts')" :description="$t('Manage contract templates with employment-law parameters.')">
        <template v-if="canEdit" #actions>
            <BaseUIButton variant="primary" icon="IconCirclePlus" label="Add User Contracts" @click="editing = {contract: null}" />
        </template>

        <SettingsGuideBanner
            storage-key="settings-guide.shift.user-contracts"
            title="How user contracts work"
            class="mb-4"
            :paragraphs="[
                'Contracts bundle the employment-law parameters of a person: free days, target-hour rules, season entitlements and overtime deadlines. You assign a contract to people in their user profile.',
                'Contracts take effect in the hour accounts, on the user info pages and in the shift rule check.'
            ]"
            footnote="Important: people without an assigned contract are not covered by the rule check at all."
        />

        <SettingsCard :title="$t('Contract templates')" :count="contracts.length">
            <div v-if="contracts.length > 5" class="max-w-md">
                <BaseInput
                    id="user-contract-search"
                    v-model="query"
                    label="Search contract templates"
                    :show-label="false"
                    :placeholder="$t('Search contract templates')"
                    is-small
                />
            </div>

            <ul
                v-if="visibleContracts.length > 0"
                class="divide-y divide-border-subtle border-y border-border-subtle"
                :class="contracts.length > 5 ? 'mt-4' : ''"
            >
                <SettingsRow
                    v-for="contract in visibleContracts"
                    :key="contract.id"
                    :name="contract.name"
                    icon="IconFileDescription"
                    :clickable="canEdit"
                    @open="editing = {contract}"
                >
                    <template #chips>
                        <BaseChip v-if="(contract.shift_rules_count ?? 0) > 0" variant="accent">
                            {{ $t('1 shift rule | {count} shift rules', {count: contract.shift_rules_count}, contract.shift_rules_count) }}
                        </BaseChip>
                        <BaseChip v-else variant="warning">{{ $t('No shift rules') }}</BaseChip>
                    </template>
                    <template #meta>
                        <span>{{ usageText(contract) }}</span>
                        <template v-for="fact in contractFacts(contract)" :key="fact.key">
                            <span aria-hidden="true">·</span>
                            <span>{{ $t(fact.key) }}: {{ fact.value }}</span>
                        </template>
                        <span v-if="contract.description" aria-hidden="true">·</span>
                        <span v-if="contract.description" class="max-w-full truncate" :title="contract.description">{{ contract.description }}</span>
                    </template>
                    <template v-if="canEdit" #actions>
                        <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="contract.name" @click="editing = {contract}" />
                        <SettingsRowAction icon="IconTrash" :label="$t('Delete')" :subject="contract.name" danger @click="deleting = contract" />
                    </template>
                </SettingsRow>
            </ul>

            <SettingsListEmpty
                v-else
                :class="contracts.length > 5 ? 'mt-4' : ''"
                :text="$t('Contract templates bundle free days, target-hour rules and overtime deadlines. People without a contract are not covered by the rule check.')"
                :filtered-text="$t('No contract template matches your search.')"
                :filtered="query.trim() !== ''"
                :action-label="canEdit ? 'Add User Contracts' : ''"
                @reset="query = ''"
                @action="editing = {contract: null}"
            />
        </SettingsCard>

        <CreateOrUpdateUserContractModal
            v-if="editing"
            :key="editing.contract?.id ?? 'new'"
            :user-contract="editing.contract"
            :other-names="namesExcept(contracts, editing.contract?.id ?? null)"
            @close="editing = null"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete User Contract')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteContract"
            @closed="closeDeleting"
        />
    </ShiftSettingsHeader>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ShiftSettingsHeader from '@/Pages/Settings/Components/ShiftSettingsHeader.vue'
import CreateOrUpdateUserContractModal from '@/Pages/Settings/UserContractSettings/Components/CreateOrUpdateUserContractModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {matchesQuery, namesExcept} from '@/Artwork/Settings/settingsList.js'
import {useShiftSettingsAccess} from '@/Composeables/useShiftSettingsAccess.js'
import {contractFacts} from '@/Pages/Settings/WorkTimePattern/workTimePatternList.js'

const props = defineProps({
    /** Vorlagen mit users_count (Personen mit Vertrag aus der Vorlage) und shift_rules_count */
    contracts: {type: Array, default: () => []},
})

const {t} = useI18n()

// Wer nur ansehen darf, bekommt keine Knöpfe (Spiegel der Middleware shift-settings-area:user-contracts,edit)
const {canEdit: canEditArea} = useShiftSettingsAccess()
const canEdit = computed(() => canEditArea('user_contracts'))

const query = ref('')
const visibleContracts = computed(() => matchesQuery(props.contracts, query.value, ['name', 'description']))

function usageText(contract) {
    const count = contract.users_count ?? 0
    return count > 0
        ? t('Used by 1 person | Used by {count} people', {count}, count)
        : t('Not assigned to anyone yet')
}

// --- Anlegen und Bearbeiten ------------------------------------------------------------
const editing = ref(null)

// --- Löschen ---------------------------------------------------------------------------
const deleting = ref(null)
const deletingInProgress = ref(false)

/**
 * Nennt Name und Verwendung und sagt, was beim Löschen geschieht: Die Verträge der Personen bleiben mit
 * ihren Werten bestehen, verlieren aber die Vorlage und damit die Regelprüfung.
 */
const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const users = deleting.value.users_count ?? 0
    const rules = deleting.value.shift_rules_count ?? 0
    const parts = [t('The contract template “{name}” is deleted permanently.', {name: deleting.value.name})]
    if (users > 0) {
        parts.push(t(
            '1 person has a contract from this template: the contract keeps its values and periods, but shift rules are no longer checked for this person until you assign a new template. | {count} people have a contract from this template: the contracts keep their values and periods, but shift rules are no longer checked for these people until you assign a new template.',
            {count: users},
            users
        ))
    } else {
        parts.push(t('Nobody uses it.'))
    }
    if (rules > 0) {
        parts.push(t(
            'The assignment to 1 shift rule is removed. | The assignment to {count} shift rules is removed.',
            {count: rules},
            rules
        ))
    }
    return parts.join(' ')
})

function closeDeleting() {
    if (deletingInProgress.value) return
    deleting.value = null
}

function deleteContract() {
    if (deletingInProgress.value) return
    deletingInProgress.value = true
    router.delete(route('user-contract-settings.destroy', {userContract: deleting.value.id}), {
        preserveScroll: true,
        onFinish: () => {
            deletingInProgress.value = false
            deleting.value = null
        },
    })
}
</script>
