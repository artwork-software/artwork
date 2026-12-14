<template>
    <ArtworkBaseModal
        :title="entry ? config.editLabel : config.createLabel"
        modal-size="sm:max-w-lg"
        @close="$emit('close')"
    >
        <form :id="formId" class="space-y-4" @submit.prevent="submit(false)">
            <BaseInput
                :id="kind + '-number'"
                v-model="form[config.numberField]"
                :label="config.numberLabel"
                required
                :error="numberError"
            />
            <BaseInput
                :id="kind + '-title'"
                v-model="form.title"
                label="Description"
                required
                :error="form.errors.title ?? ''"
            />
            <SettingsSegmented
                v-if="config.hasType"
                v-model="form.is_account_for_revenue"
                :label="$t('Type')"
                :options="[
                    {value: false, label: $t('Expense account')},
                    {value: true, label: $t('Revenue account')},
                ]"
            />
            <p v-if="config.hasType" class="text-xs text-text-subtle">
                {{ $t('Expense accounts are offered in expense rows, revenue accounts in income rows of the budget.') }}
            </p>
        </form>
        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="form.processing" @click="$emit('close')" />
            <BaseUIButton
                v-if="!entry"
                variant="secondary"
                label="Save and create next"
                hide-icon
                :disabled="!canSave || form.processing"
                @click="submit(true)"
            />
            <BaseUIButton
                variant="primary"
                type="submit"
                :form="formId"
                label="Save"
                icon="IconCheck"
                :disabled="!canSave"
                :processing="form.processing"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed, nextTick, onMounted} from 'vue'
import {useForm, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import SettingsSegmented from '@/Artwork/Settings/SettingsSegmented.vue'
import {ENTRY_KINDS, isDuplicateNumber} from './entryKinds.js'

const props = defineProps({
    /** 'account' oder 'cost_unit' */
    kind: {type: String, required: true},
    /** Eintrag zum Bearbeiten, null beim Anlegen */
    entry: {type: Object, default: null},
    /** Alle Zeilen der Liste für die Dublettenprüfung */
    rows: {type: Array, default: () => []},
})

const emit = defineEmits(['close'])

const {t} = useI18n()
const config = computed(() => ENTRY_KINDS[props.kind])
const formId = `entry-form-${props.kind}`

const form = useForm({
    [ENTRY_KINDS[props.kind].numberField]: props.entry?.[ENTRY_KINDS[props.kind].numberField] ?? '',
    title: props.entry?.title ?? '',
    ...(ENTRY_KINDS[props.kind].hasType
        ? {is_account_for_revenue: Boolean(props.entry?.is_account_for_revenue)}
        : {}),
})

const number = computed(() => String(form[config.value.numberField] ?? ''))
const duplicate = computed(() => isDuplicateNumber(props.rows, number.value, props.entry?.id ?? null))
const numberError = computed(() => {
    if (duplicate.value) return t(config.value.duplicateText)
    return form.errors[config.value.numberField] ?? ''
})
const canSave = computed(() => number.value.trim() !== '' && form.title.trim() !== '' && !duplicate.value)

function focusNumber() {
    nextTick(() => document.getElementById(props.kind + '-number')?.focus())
}

onMounted(focusNumber)

function submit(createNext) {
    if (!canSave.value || form.processing) return

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            // Der Server meldet fehlgeschlagenes Speichern als Flash-Fehler ohne Feldfehler
            if (usePage().props.flash?.error) return
            if (createNext) {
                form.reset()
                form.clearErrors()
                focusNumber()
                return
            }
            emit('close')
        },
    }

    if (props.entry) {
        form.patch(route(config.value.updateRoute, {[config.value.routeParam]: props.entry.id}), options)
        return
    }
    form.post(route(config.value.storeRoute), options)
}
</script>
