<template>
    <AppLayout :title="$t('Process builder')">
        <div class="artwork-container">
            <ToolbarHeader
                :icon="IconRoute"
                :title="$t('Process builder')"
                icon-bg-class="bg-accent-50 text-accent-700"
                :description="$t('Define rules for recurring processes, for example event chains.')"
                :search-enabled="false"
            />
            <div class="mt-6">
            <SettingsGuideBanner
                storage-key="settings-guide.tool.processes"
                title="How does this area work?"
                :paragraphs="[
                    'With processes you define rules: IF something happens, THEN artwork offers the next step. A rule has a trigger with conditions and one or more actions.',
                    'Event chains: when an event is created that matches a rule, the event window offers to create the follow-up events one after another, for example setup, rehearsal and dismantling. Every follow-up event is shown pre-filled and is only created after confirmation.',
                    'Rules apply to all users. If several rules match an event, they are offered in the order shown here.',
                ]"
            />

            <div class="mt-6 flex items-center justify-between gap-4">
                <h2 class="font-lexend text-lg font-semibold text-text">{{ $t('Rules') }}</h2>
                <BaseUIButton variant="primary" icon="IconCirclePlus" label="New rule" @click="openModal(null)" />
            </div>

            <p v-if="!localRules.length" class="mt-6 rounded-lg border border-dashed border-border-subtle p-6 text-center text-sm text-text-muted">
                {{ $t('There are no rules yet.') }}
            </p>

            <BaseSortableList
                v-else
                :model-value="localRules"
                list-class="mt-4 space-y-3"
                item-class="rounded-lg border border-border-subtle bg-surface p-4"
                @update:model-value="reorder"
            >
                <template #default="{ item }">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span class="text-sm font-semibold text-text">{{ item.name }}</span>
                        <span v-if="item.incomplete" class="rounded-full bg-danger-surface px-2 py-0.5 text-xs text-danger" :title="$t('The rule refers to a room, event type or status that no longer exists. It triggers nothing until it is corrected.')">
                            {{ $t('incomplete') }}
                        </span>
                        <span v-else-if="!item.is_active" class="rounded-full bg-surface-sunken px-2 py-0.5 text-xs text-text-muted">
                            {{ $t('deactivated') }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-text-muted">
                        <span class="font-medium text-text">{{ $t('IF') }}</span>
                        {{ triggerLabel(item) }}<template v-if="conditionSummary(item)">: {{ conditionSummary(item) }}</template>
                    </p>
                    <p class="mt-0.5 text-xs text-text-muted">
                        <span class="font-medium text-text">{{ $t('THEN') }}</span>
                        {{ actionSummary(item) }}
                    </p>
                </template>
                <template #actions="{ item }">
                    <span class="mx-2 inline-flex">
                        <ArtworkBaseToggle
                            :model-value="item.is_active"
                            :label="$t('Active')"
                            is-small
                            @update:model-value="(value) => toggle(item, value)"
                        />
                    </span>
                    <button type="button" class="rounded p-1 text-text-subtle hover:text-text" :title="$t('Edit')" :aria-label="$t('Edit')" @click="openModal(item)">
                        <IconEdit class="size-4" stroke-width="1.5" />
                    </button>
                    <button type="button" class="rounded p-1 text-text-subtle hover:text-text" :title="$t('Duplicate rule (the copy is inactive)')" :aria-label="$t('Duplicate')" @click="duplicate(item)">
                        <IconCopy class="size-4" stroke-width="1.5" />
                    </button>
                    <button type="button" class="rounded p-1 text-text-subtle hover:text-danger" :title="$t('Delete')" :aria-label="$t('Delete')" @click="ruleToDelete = item">
                        <IconTrash class="size-4" stroke-width="1.5" />
                    </button>
                </template>
            </BaseSortableList>

            <ProcessRuleModal
                v-if="showModal"
                :rule="editedRule"
                :definitions="definitions"
                :entities="entities"
                @close="showModal = false"
            />
            <ArtworkBaseDeleteModal
                v-if="ruleToDelete"
                :title="$t('Delete rule')"
                description="Events that were created with this rule keep their note. The rule is no longer offered."
                @close="ruleToDelete = null"
                @delete="destroy"
            />
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { IconCopy, IconEdit, IconRoute, IconTrash } from '@tabler/icons-vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import ToolbarHeader from '@/Artwork/Toolbar/ToolbarHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseSortableList from '@/Artwork/Inputs/BaseSortableList.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import ArtworkBaseDeleteModal from '@/Artwork/Modals/ArtworkBaseDeleteModal.vue'
import ProcessRuleModal from '@/Pages/Settings/ProcessBuilder/ProcessRuleModal.vue'
import { describeCondition, followUpTitle } from '@/Helper/processChain.js'

const props = defineProps({
    rules: { type: Array, required: true },
    definitions: { type: Object, required: true },
    entities: { type: Object, required: true },
})

const { t } = useI18n()
const $t = t

const FOLLOW_UP = 'event.offer_follow_up'

const localRules = ref([...props.rules])
watch(() => props.rules, (rules) => (localRules.value = [...rules]))

const showModal = ref(false)
const editedRule = ref(null)
const ruleToDelete = ref(null)

function openModal(rule) {
    editedRule.value = rule
    showModal.value = true
}

function triggerLabel(rule) {
    const trigger = props.definitions.triggers.find((entry) => entry.key === rule.trigger)
    return trigger ? t(trigger.label) : rule.trigger
}

function conditionSummary(rule) {
    return (rule.conditions ?? [])
        .map((condition) => describeCondition(
            condition,
            props.definitions.conditions.find((entry) => entry.key === condition.type),
            props.entities,
            t
        ))
        .filter(Boolean)
        .join(' · ')
}

function actionSummary(rule) {
    const followUps = (rule.actions ?? []).filter((action) => action.type === FOLLOW_UP)
    const titles = followUps.map((action, index) => followUpTitle(action.params, index, props.entities.event_type, t))
    const reference = rule.options?.reference === 'previous' ? t('Previous event') : t('Initial event')
    return `${t('{count} follow-up event(s)', { count: followUps.length })}: ${titles.join(' → ')} · ${t('Reference event')}: ${reference}`
}

function toggle(rule, value) {
    router.patch(route('process-builder.toggle', { processRule: rule.id }), { is_active: value }, { preserveScroll: true })
}

function duplicate(rule) {
    router.post(route('process-builder.duplicate', { processRule: rule.id }), {}, { preserveScroll: true })
}

function reorder(rules) {
    localRules.value = rules
    router.post(route('process-builder.reorder'), { ids: rules.map((rule) => rule.id) }, { preserveScroll: true })
}

function destroy() {
    const rule = ruleToDelete.value
    ruleToDelete.value = null
    router.delete(route('process-builder.destroy', { processRule: rule.id }), { preserveScroll: true })
}
</script>
