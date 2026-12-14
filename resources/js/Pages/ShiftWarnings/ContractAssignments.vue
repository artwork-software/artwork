<template>
    <ShiftSettingsHeader
        :title="$t('Shift warnings - rules')"
        :description="$t('Assign rules per contract: every person with this contract is checked against the assigned rules.')"
    >
        <RuleViewSwitch current="contracts" class="mb-4" />

        <SettingsCard :title="$t('Contract templates')" :count="contractList.length">
            <div v-if="contractList.length > 5" class="max-w-md">
                <BaseInput
                    id="rule-contract-search"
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
                :class="contractList.length > 5 ? 'mt-4' : ''"
            >
                <SettingsRow
                    v-for="contract in visibleContracts"
                    :key="contract.id"
                    :name="contract.name"
                    icon="IconFileDescription"
                    :clickable="canEdit"
                    @open="editAssignments(contract)"
                >
                    <template #chips>
                        <BaseChip v-if="!(contract.shift_rules?.length)" variant="warning">{{ $t('No rules assigned') }}</BaseChip>
                    </template>
                    <template #meta>
                        <span>{{ peopleText(contract) }}</span>
                        <span
                            v-for="rule in contract.shift_rules ?? []"
                            :key="rule.id"
                            class="inline-flex items-center gap-1.5 rounded-full border border-border-subtle bg-surface-sunken px-2 py-0.5 text-[11px] font-medium text-text-muted"
                            :class="rule.is_active === false ? 'opacity-60' : ''"
                        >
                            <span class="inline-block size-2 rounded-full" :style="{ backgroundColor: rule.warning_color }" aria-hidden="true"></span>
                            {{ rule.name }}
                            <span v-if="rule.is_active === false">({{ $t('Deactivated') }})</span>
                        </span>
                    </template>
                    <template v-if="canEdit" #actions>
                        <SettingsRowAction
                            icon="IconEdit"
                            :label="$t('Edit rule assignment')"
                            :subject="contract.name"
                            @click="editAssignments(contract)"
                        />
                    </template>
                </SettingsRow>
            </ul>

            <SettingsListEmpty
                v-else-if="contractList.length > 0"
                class="mt-4"
                :text="$t('No contract template matches your search.')"
                :filtered-text="$t('No contract template matches your search.')"
                filtered
                @reset="query = ''"
            />

            <div v-else class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-dashed border-border px-3 py-4 text-sm text-text-subtle">
                <span>{{ $t('Create contracts in the \'Contracts\' tab first — rules are assigned per contract.') }}</span>
                <BaseUIButton
                    variant="secondary"
                    size="sm"
                    icon="IconFileDescription"
                    label="Go to contracts"
                    @click="router.visit(route('user-contract-settings.index'))"
                />
            </div>
        </SettingsCard>

        <!-- Zuordnungs-Modal -->
        <ArtworkBaseModal
            v-if="showAssignmentModal && selectedContract"
            :title="$t('Rule assignment for {contract}', { contract: selectedContract.name })"
            :description="$t('Select the rules that apply to everyone with this contract.')"
            @close="closeAssignmentModal"
        >
            <div class="p-5 space-y-5 text-sm">
                <div v-if="selectedContract.user_contract_assigns?.length">
                    <h3 class="text-xs font-medium text-text-subtle mb-2">{{ $t('Active for') }}</h3>
                    <div class="flex flex-wrap gap-2">
                        <div
                            v-for="assign in selectedContract.user_contract_assigns"
                            :key="assign.user?.id ?? assign.id"
                            class="flex items-center bg-surface-sunken rounded-lg px-2.5 py-1"
                        >
                            <img
                                v-if="assign.user?.profile_photo_url"
                                :src="assign.user.profile_photo_url"
                                :alt="userName(assign.user)"
                                class="w-5 h-5 rounded-full mr-2 object-cover"
                            />
                            <div
                                v-else
                                class="w-5 h-5 rounded-full bg-border text-text-subtle flex items-center justify-center text-[9px] mr-2"
                            >
                                {{ getUserInitials(assign.user) }}
                            </div>
                            <span class="text-xs text-text">{{ userName(assign.user) }}</span>
                        </div>
                    </div>
                </div>

                <div class="space-y-2">
                    <h3 class="text-xs font-medium text-text-subtle">{{ $t('Available rules') }}</h3>
                    <p v-if="!rules || rules.length === 0" class="text-xs text-text-subtle">
                        {{ $t('No rules yet') }} –
                        <Link :href="route('shift-rules.index')" class="text-accent-600 hover:text-accent-700 underline">{{ $t('Create rule') }}</Link>
                    </p>
                    <div v-else class="grid grid-cols-1 gap-2 max-h-72 overflow-y-auto pr-1">
                        <div
                            v-for="rule in rules"
                            :key="rule.id"
                            class="rounded-lg border px-3 py-2 transition"
                            :class="assignmentForm.rule_ids.includes(rule.id) ? 'border-accent-600 bg-accent-50' : 'border-border-subtle hover:bg-surface-sunken'"
                        >
                            <BaseCheckbox
                                :id="`rule_${rule.id}`"
                                :model-value="assignmentForm.rule_ids.includes(rule.id)"
                                :label="rule.is_active === false ? `${rule.name} (${$t('Deactivated')})` : rule.name"
                                :description="`${formatTriggerType(rule.trigger_type)} – ${$t('Value')}: ${formatRuleValue(rule, $t)}`"
                                @update:model-value="toggleRule(rule.id, $event)"
                            />
                        </div>
                    </div>
                </div>

                <p v-if="assignmentForm.errors.rule_ids" class="text-xs text-danger">{{ assignmentForm.errors.rule_ids }}</p>
            </div>
            <template #footer>
                <BaseUIButton
                    label="Cancel"
                    is-cancel-button
                    hide-icon
                    :disabled="assignmentForm.processing"
                    @click="closeAssignmentModal"
                />
                <BaseUIButton
                    variant="primary"
                    label="Save"
                    icon="IconCheck"
                    :processing="assignmentForm.processing"
                    @click="saveAssignments"
                />
            </template>
        </ArtworkBaseModal>
    </ShiftSettingsHeader>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import ShiftSettingsHeader from '@/Pages/Settings/Components/ShiftSettingsHeader.vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import { matchesQuery } from '@/Artwork/Settings/settingsList.js'
import { useShiftSettingsAccess } from '@/Composeables/useShiftSettingsAccess.js'
import RuleViewSwitch from '@/Pages/ShiftWarnings/Components/RuleViewSwitch.vue'
import { formatRuleValue, ruleTypeLabelKey } from '@/Pages/ShiftWarnings/ruleTypes.js'

const props = defineProps({
    contracts: Array,
    rules: Array,
})

const { t: $t } = useI18n()

const showAssignmentModal = ref(false)
const selectedContract = ref(null)

// Wer nur ansehen darf, bekommt keinen Knopf zum Zuordnen (Middleware shift-settings-area:rules,edit)
const { canEdit: canEditArea } = useShiftSettingsAccess()
const canEdit = computed(() => canEditArea('rules'))

const contractList = computed(() => props.contracts ?? [])
const query = ref('')
const visibleContracts = computed(() => matchesQuery(contractList.value, query.value))

/** Zahl der Personen mit einem Vertrag aus dieser Vorlage (mehrere Zeiträume einer Person zählen einmal) */
function peopleText(contract) {
    const count = new Set((contract.user_contract_assigns ?? []).map((assign) => assign.user_id ?? assign.user?.id)).size
    return count > 0
        ? $t('Used by 1 person | Used by {count} people', { count }, count)
        : $t('Not assigned to anyone yet')
}

const assignmentForm = useForm({
    rule_ids: [],
})

function formatTriggerType(type) {
    const key = ruleTypeLabelKey(type)
    return key ? $t(key) : type
}

function userName(user) {
    if (!user) return ''
    return user.full_name || `${user.first_name ?? ''} ${user.last_name ?? ''}`.trim()
}

function getUserInitials(user) {
    return (user?.first_name?.charAt(0) || '') + (user?.last_name?.charAt(0) || '')
}

function editAssignments(contract) {
    selectedContract.value = contract
    assignmentForm.rule_ids = (contract.shift_rules ?? []).map((rule) => rule.id)
    showAssignmentModal.value = true
}

function toggleRule(ruleId, checked) {
    if (checked) {
        if (!assignmentForm.rule_ids.includes(ruleId)) {
            assignmentForm.rule_ids = [...assignmentForm.rule_ids, ruleId]
        }
    } else {
        assignmentForm.rule_ids = assignmentForm.rule_ids.filter((id) => id !== ruleId)
    }
}

function closeAssignmentModal() {
    showAssignmentModal.value = false
    selectedContract.value = null
    assignmentForm.rule_ids = []
}

function saveAssignments() {
    if (!selectedContract.value) return
    assignmentForm.put(route('shift-rules.contracts.assignments.update', selectedContract.value.id), {
        preserveScroll: true,
        // Die Erfolgsmeldung kommt als Flash vom Server und erscheint als Toast
        onSuccess: () => closeAssignmentModal(),
    })
}
</script>
