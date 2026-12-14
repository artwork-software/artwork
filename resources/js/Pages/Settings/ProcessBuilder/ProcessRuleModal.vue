<template>
    <ArtworkBaseModal
        :title="rule?.id ? $t('Edit rule') : $t('New rule')"
        :description="$t('A rule consists of a trigger with conditions (IF) and one or more actions (THEN). Nothing happens without confirmation by the person.')"
        modal-size="max-w-4xl"
        @close="$emit('close')"
    >
        <div class="space-y-6">
            <BaseInput
                id="process-rule-name"
                v-model="form.name"
                label="Name"
                :error="firstError('name')"
            />

            <!-- WENN -->
            <section class="rounded-lg border border-border-subtle p-4">
                <h3 class="text-sm font-semibold text-text">{{ $t('IF') }}</h3>
                <p class="mt-0.5 text-xs text-text-muted">{{ $t('When does the rule apply? It is checked whenever a new event is saved.') }}</p>
                <div class="mt-3">
                    <ArtworkBaseListbox
                        :model-value="triggerOptions.find((option) => option.key === form.trigger) ?? null"
                        :items="triggerOptions"
                        by="key"
                        option-label="name"
                        :label="$t('Trigger')"
                        :enable-search="false"
                        @update:model-value="(option) => selectTrigger(option?.key)"
                    />
                    <p v-if="firstError('trigger')" class="mt-1 text-xs text-danger">{{ firstError('trigger') }}</p>
                </div>
                <div v-for="(condition, index) in form.conditions" :key="condition.type" class="mt-4">
                    <ProcessParameterFields
                        :schema="conditionDefinition(condition.type)?.schema ?? []"
                        :model-value="condition.params"
                        :entities="entities"
                        :errors="errors"
                        :error-prefix="`conditions.${index}.params.`"
                        :id-prefix="`process-condition-${index}`"
                        @update:model-value="(params) => (condition.params = params)"
                    />
                </div>
                <p v-if="matchesEverything" class="mt-3 rounded-md border border-warning-border bg-warning-surface px-3 py-2 text-xs text-warning">
                    {{ $t('Without a restriction this rule applies to every new event.') }}
                </p>
            </section>

            <!-- DANN -->
            <section class="rounded-lg border border-border-subtle p-4">
                <h3 class="text-sm font-semibold text-text">{{ $t('THEN') }}</h3>
                <p class="mt-0.5 text-xs text-text-muted">{{ $t('Which follow-up events are offered? Each entry is one follow-up event; they are offered in this order. Click an entry to open it, drag it to change the order.') }}</p>

                <div v-if="ruleOptionsSchema.length" class="mt-3">
                    <ProcessParameterFields
                        :schema="ruleOptionsSchema"
                        :model-value="form.options"
                        :errors="errors"
                        error-prefix="options."
                        id-prefix="process-options"
                        @update:model-value="(options) => (form.options = options)"
                    />
                </div>

                <p v-if="firstError('actions')" class="mt-3 text-xs text-danger">{{ firstError('actions') }}</p>

                <BaseSortableList v-model="form.actions" list-class="mt-4 space-y-3" item-class="rounded-lg border border-border-subtle bg-surface p-3">
                    <template #default="{ index, item }">
                        <button type="button" class="flex w-full items-start gap-2 text-left" @click="toggleAction(item)">
                            <component :is="openActions.has(item) ? IconChevronDown : IconChevronRight" class="mt-0.5 size-4 shrink-0 text-text-subtle" stroke-width="1.5" />
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-text">
                                    {{ index + 1 }}. {{ actionTitle(item, index) }}
                                    <span v-if="hasActionError(index)" class="ml-2 text-xs font-normal text-danger">{{ $t('Please check the entries.') }}</span>
                                </span>
                                <span class="block text-xs text-text-muted">{{ actionSummary(item) }}</span>
                            </span>
                        </button>
                    </template>
                    <template #actions="{ remove }">
                        <button
                            type="button"
                            class="rounded p-1 text-text-subtle hover:text-danger disabled:cursor-not-allowed disabled:opacity-40"
                            :disabled="form.actions.length <= 1"
                            :title="$t('Remove')"
                            :aria-label="$t('Remove')"
                            @click="remove()"
                        >
                            <IconTrash class="size-4" stroke-width="1.5" />
                        </button>
                    </template>
                    <template #below="{ index, item }">
                        <div v-if="openActions.has(item)" class="mt-3 border-t border-border-subtle pt-3">
                            <ProcessParameterFields
                                :schema="actionDefinition(item.type)?.schema ?? []"
                                :model-value="item.params"
                                :entities="entities"
                                :errors="errors"
                                :error-prefix="`actions.${index}.params.`"
                                :id-prefix="`process-action-${index}`"
                                :reference="form.options?.reference ?? 'trigger'"
                                :group-notes="{ timing: actionSummary(item) }"
                                @update:model-value="(params) => (item.params = params)"
                            />
                        </div>
                    </template>
                </BaseSortableList>

                <div class="mt-3 flex flex-wrap gap-2">
                    <BaseUIButton
                        v-for="definition in availableActions"
                        :key="definition.key"
                        size="sm"
                        icon="IconCirclePlus"
                        :use-translation="false"
                        :label="`${$t('Add')}: ${$t(definition.label)}`"
                        @click="addAction(definition.key)"
                    />
                </div>
            </section>

            <!-- Regel testen -->
            <section class="rounded-lg border border-border-subtle p-4">
                <h3 class="text-sm font-semibold text-text">{{ $t('Test rule') }}</h3>
                <p class="mt-1 text-xs text-text-muted">
                    {{ $t('Enter a sample event. The preview shows which follow-up events the rule would offer. Nothing is created.') }}
                </p>
                <div class="mt-3 grid grid-cols-1 gap-x-4 gap-y-3 md:grid-cols-5">
                    <div class="md:col-span-2">
                        <ArtworkBaseListbox
                            v-model="sample.eventType"
                            :items="entities.event_type ?? []"
                            by="id"
                            option-label="name"
                            :label="$t('Event type')"
                            :placeholder="$t('Please select')"
                        />
                    </div>
                    <div class="md:col-span-3">
                        <ArtworkBaseListbox
                            v-model="sample.room"
                            :items="entities.room ?? []"
                            by="id"
                            option-label="name"
                            :label="$t('Room')"
                            :placeholder="$t('Please select')"
                        />
                    </div>
                    <div class="md:col-span-2">
                        <BaseInput id="process-sample-date" v-model="sample.date" type="date" label="Date" />
                    </div>
                    <BaseInput id="process-sample-start" v-model="sample.start" type="time" label="Start" />
                    <BaseInput id="process-sample-end" v-model="sample.end" type="time" label="End" />
                    <div class="flex items-end">
                        <BaseUIButton
                            size="md"
                            hide-icon
                            label="Test"
                            :processing="testing"
                            :disabled="!sample.eventType || !sample.date || testing"
                            @click="runTest"
                        />
                    </div>
                </div>
                <p v-if="testError" class="mt-3 text-xs text-danger">{{ testError }}</p>
                <div v-if="testResult" class="mt-4 space-y-2">
                    <p class="text-xs" :class="testResult.matches ? 'text-success' : 'text-warning'">
                        {{ testResult.matches
                            ? $t('The sample event matches the conditions: the chain would be offered.')
                            : $t('The sample event does not match the conditions: the chain would not be offered. The preview still shows the calculation.') }}
                    </p>
                    <EventChainStepList :steps="testResult.steps" :entities="entities" />
                </div>
            </section>

            <p v-if="firstError('references')" class="text-xs text-danger">{{ firstError('references') }}</p>
        </div>

        <template #footer>
            <!-- Die Fehler stehen an den Feldern weiter oben; ohne diesen Hinweis sieht man am Button nicht, warum nichts passiert -->
            <p v-if="saveFailed" class="mr-auto text-sm text-danger" role="alert">
                {{ $t('Not saved: not all required fields are filled in or some entries are invalid. Please check the marked fields.') }}
            </p>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon @click="$emit('close')" />
            <BaseUIButton label="Save" variant="primary" hide-icon :processing="saving" :disabled="saving" @click="save" />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import { IconChevronDown, IconChevronRight, IconTrash } from '@tabler/icons-vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseSortableList from '@/Artwork/Inputs/BaseSortableList.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import ProcessParameterFields from '@/Pages/Settings/ProcessBuilder/ProcessParameterFields.vue'
import EventChainStepList from '@/Pages/Settings/ProcessBuilder/EventChainStepList.vue'
import { describeFollowUpTiming, followUpTitle, withDefaults } from '@/Helper/processChain.js'

defineOptions({ name: 'ProcessRuleModal' })

const props = defineProps({
    rule: { type: Object, default: null },
    definitions: { type: Object, required: true },
    entities: { type: Object, required: true },
})
const emit = defineEmits(['close'])

const { t } = useI18n()
const $t = t

const FOLLOW_UP = 'event.offer_follow_up'

const triggerOptions = computed(() => props.definitions.triggers.map((trigger) => ({ ...trigger, name: t(trigger.label) })))
const conditionDefinition = (key) => props.definitions.conditions.find((entry) => entry.key === key)
const actionDefinition = (key) => props.definitions.actions.find((entry) => entry.key === key)

function defaultConditions(triggerKey) {
    const trigger = props.definitions.triggers.find((entry) => entry.key === triggerKey)
    return (trigger?.condition_keys ?? []).map((key) => ({
        type: key,
        params: withDefaults(conditionDefinition(key)?.schema ?? [], {}),
    }))
}

function newAction(key) {
    return { type: key, params: withDefaults(actionDefinition(key)?.schema ?? [], {}) }
}

function initialForm() {
    const triggerKey = props.rule?.trigger ?? props.definitions.triggers[0]?.key ?? ''
    const trigger = props.definitions.triggers.find((entry) => entry.key === triggerKey)
    const stored = props.rule?.conditions ?? []
    // Jede Bedingung des Auslösers steht im Formular; fehlt sie in der Regel, gilt ihr Standard (keine Einschränkung)
    const conditions = (trigger?.condition_keys ?? []).map((key) => ({
        type: key,
        params: withDefaults(
            conditionDefinition(key)?.schema ?? [],
            stored.find((entry) => entry.type === key)?.params ?? {}
        ),
    }))
    const actions = (props.rule?.actions ?? []).map((action) => ({
        type: action.type,
        params: withDefaults(actionDefinition(action.type)?.schema ?? [], action.params ?? {}),
    }))

    return {
        name: props.rule?.name ?? '',
        trigger: triggerKey,
        is_active: props.rule?.is_active ?? true,
        conditions,
        actions: actions.length ? actions : (trigger?.action_keys?.[0] ? [newAction(trigger.action_keys[0])] : []),
        options: { ...(props.rule?.options ?? {}) },
    }
}

const form = reactive(initialForm())
const errors = ref({})
const saveFailed = ref(false)
const saving = ref(false)
// Aufgeklappte Aktionen: neue Regel zeigt die erste Aktion offen
const openActions = reactive(new Set(props.rule?.id ? [] : form.actions.slice(0, 1)))

const availableActions = computed(() => {
    const trigger = props.definitions.triggers.find((entry) => entry.key === form.trigger)
    return (trigger?.action_keys ?? []).map(actionDefinition).filter(Boolean)
})

// Einstellungen, die für die ganze Regel gelten: aus allen verwendeten Aktionen zusammengetragen
const ruleOptionsSchema = computed(() => {
    const fields = {}
    form.actions.forEach((action) => {
        (actionDefinition(action.type)?.rule_options_schema ?? []).forEach((field) => (fields[field.key] = field))
    })
    return Object.values(fields)
})
form.options = withDefaults(ruleOptionsSchema.value, form.options)

const matchesEverything = computed(() => form.conditions.every((condition) => condition.params?.mode !== 'selected'))

function selectTrigger(key) {
    if (!key || key === form.trigger) return
    form.trigger = key
    form.conditions = defaultConditions(key)
    form.actions = []
}

function addAction(key) {
    const action = newAction(key)
    form.actions.push(action)
    openActions.add(form.actions[form.actions.length - 1])
    form.options = withDefaults(ruleOptionsSchema.value, form.options)
}

function toggleAction(action) {
    if (openActions.has(action)) openActions.delete(action)
    else openActions.add(action)
}

function actionTitle(action, index) {
    if (action.type === FOLLOW_UP) return followUpTitle(action.params, index, props.entities.event_type, t)
    return t(actionDefinition(action.type)?.label ?? action.type)
}

function actionSummary(action) {
    if (action.type !== FOLLOW_UP) return ''
    return describeFollowUpTiming(action.params, form.options?.reference ?? 'trigger', t)
}

function firstError(key) {
    const message = errors.value?.[key]
    return Array.isArray(message) ? message[0] : (message ?? '')
}

function hasActionError(index) {
    return Object.keys(errors.value ?? {}).some((key) => key.startsWith(`actions.${index}.`))
}

function payload() {
    return {
        name: form.name,
        trigger: form.trigger,
        is_active: form.is_active,
        conditions: form.conditions,
        actions: form.actions,
        options: form.options,
    }
}

function openActionsWithErrors() {
    form.actions.forEach((action, index) => {
        if (hasActionError(index)) openActions.add(action)
    })
}

function save() {
    saving.value = true
    saveFailed.value = false
    const options = {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: (response) => {
            errors.value = response
            saveFailed.value = true
            openActionsWithErrors()
        },
        onFinish: () => (saving.value = false),
    }
    if (props.rule?.id) {
        router.put(route('process-builder.update', { processRule: props.rule.id }), payload(), options)
    } else {
        router.post(route('process-builder.store'), payload(), options)
    }
}

// --- Regel testen
const tomorrow = new Date(Date.now() + 24 * 60 * 60 * 1000)
const sample = reactive({
    eventType: null,
    room: null,
    date: `${tomorrow.getFullYear()}-${String(tomorrow.getMonth() + 1).padStart(2, '0')}-${String(tomorrow.getDate()).padStart(2, '0')}`,
    start: '19:30',
    end: '22:30',
})
const testing = ref(false)
const testResult = ref(null)
const testError = ref('')

async function runTest() {
    testing.value = true
    testError.value = ''
    testResult.value = null
    errors.value = {}
    try {
        const { data } = await axios.post(route('process-builder.test'), {
            ...payload(),
            sample: {
                event_type_id: sample.eventType.id,
                room_id: sample.room?.id ?? null,
                start: `${sample.date} ${sample.start}`,
                end: `${sample.date} ${sample.end}`,
                event_name: t('Sample event'),
            },
        })
        testResult.value = data
    } catch (e) {
        const response = e?.response?.data?.errors
        if (response) {
            errors.value = response
            openActionsWithErrors()
            testError.value = response['sample.end']?.[0] ?? t('Please check the entries.')
        } else {
            testError.value = t('The test could not be run.')
        }
    } finally {
        testing.value = false
    }
}
</script>
