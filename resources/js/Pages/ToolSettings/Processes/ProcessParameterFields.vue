<template>
    <div class="grid grid-cols-1 gap-x-4 gap-y-3 md:grid-cols-2">
        <div
            v-for="field in fields"
            :key="field.key"
            :class="field.type === 'text' || fullWidthKeys.includes(field.key) ? 'md:col-span-2' : ''"
        >
            <BaseInput
                v-if="field.type === 'text'"
                :id="`${idPrefix}-${field.key}`"
                :label="label(field)"
                without-translation
                :model-value="modelValue[field.key] ?? ''"
                :error="errorFor(field)"
                @update:model-value="(value) => set(field, value)"
            />

            <ArtworkBaseListbox
                v-else-if="field.type === 'select'"
                :model-value="selectOptions(field).find((option) => option.value === String(modelValue[field.key])) ?? null"
                :items="selectOptions(field)"
                by="value"
                option-label="name"
                :label="label(field)"
                :enable-search="false"
                @update:model-value="(option) => set(field, option?.value ?? field.default)"
            />

            <ArtworkBaseListbox
                v-else-if="field.type === 'entity' && field.multiple"
                multiple
                :model-value="entityList(field).filter((entry) => (modelValue[field.key] ?? []).map(Number).includes(Number(entry.id)))"
                :items="entityList(field)"
                by="id"
                option-label="name"
                :label="label(field)"
                :placeholder="$t('Please select')"
                @update:model-value="(entries) => set(field, (entries ?? []).map((entry) => entry.id))"
            />

            <ArtworkBaseListbox
                v-else-if="field.type === 'entity'"
                :model-value="entityList(field).find((entry) => Number(entry.id) === Number(modelValue[field.key])) ?? null"
                :items="entityList(field)"
                by="id"
                option-label="name"
                :label="label(field)"
                :placeholder="$t('Please select')"
                @update:model-value="(entry) => set(field, entry?.id ?? null)"
            />

            <div v-else-if="field.type === 'boolean'" class="pt-1">
                <ArtworkBaseToggle
                    :id="`${idPrefix}-${field.key}`"
                    :model-value="!!modelValue[field.key]"
                    :label="label(field)"
                    is-small
                    @update:model-value="(value) => set(field, value)"
                />
            </div>

            <BaseInput
                v-else-if="field.type === 'integer'"
                :id="`${idPrefix}-${field.key}`"
                type="number"
                :label="label(field)"
                without-translation
                :min="field.min"
                :max="field.max"
                :model-value="modelValue[field.key]"
                :error="errorFor(field)"
                @update:model-value="(value) => set(field, value === '' ? 0 : Number(value))"
            />

            <BaseInput
                v-else-if="field.type === 'time'"
                :id="`${idPrefix}-${field.key}`"
                type="time"
                :label="label(field)"
                without-translation
                :model-value="modelValue[field.key]"
                :error="errorFor(field)"
                @update:model-value="(value) => set(field, value)"
            />

            <div v-else-if="field.type === 'duration'">
                <div class="flex items-end gap-2">
                    <div class="w-36">
                        <BaseInput
                            :id="`${idPrefix}-${field.key}-hours`"
                            type="number"
                            :label="`${label(field)} (${$t('hours')})`"
                            without-translation
                            min="0"
                            :model-value="durationParts(field).hours"
                            @update:model-value="(value) => setDuration(field, { hours: value })"
                        />
                    </div>
                    <div class="w-28">
                        <BaseInput
                            :id="`${idPrefix}-${field.key}-minutes`"
                            type="number"
                            :label="$t('minutes')"
                            without-translation
                            min="0"
                            max="59"
                            :model-value="durationParts(field).minutes"
                            @update:model-value="(value) => setDuration(field, { minutes: value })"
                        />
                    </div>
                    <div v-if="field.signed" class="min-w-0 flex-1">
                        <ArtworkBaseListbox
                            :model-value="directions.find((entry) => entry.value === durationParts(field).direction)"
                            :items="directions"
                            by="value"
                            option-label="name"
                            :label="$t('Direction')"
                            :enable-search="false"
                            @update:model-value="(entry) => setDuration(field, { direction: entry?.value ?? 'after' })"
                        />
                    </div>
                </div>
                <p v-if="errorFor(field)" class="mt-1 text-xs text-danger">{{ errorFor(field) }}</p>
            </div>

            <p v-if="field.type !== 'duration' && field.type !== 'text' && field.type !== 'integer' && field.type !== 'time' && errorFor(field)" class="mt-1 text-xs text-danger">
                {{ errorFor(field) }}
            </p>
            <p v-if="field.help" class="mt-1 text-xs text-text-subtle">{{ $t(field.help) }}</p>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import { referencePhrase, visibleFields, withDefaults } from '@/Helper/processChain.js'

/**
 * Rendert die Parameter einer Bedingung oder Aktion aus ihrer Feld-Beschreibung (ParameterSchema, PHP).
 * Neue Bausteine brauchen damit keine eigene Oberfläche.
 */
defineOptions({ name: 'ProcessParameterFields' })

const props = defineProps({
    schema: { type: Array, required: true },
    modelValue: { type: Object, required: true },
    entities: { type: Object, default: () => ({}) },
    errors: { type: Object, default: () => ({}) },
    errorPrefix: { type: String, default: '' },
    idPrefix: { type: String, required: true },
    // Bezugstermin der Regel: steht ausgeschrieben in jeder Beschriftung, die einen Abstand angibt
    reference: { type: String, default: 'trigger' },
})
const emit = defineEmits(['update:modelValue'])

const { t } = useI18n()
const $t = t

const fullWidthKeys = ['start_mode', 'end_mode']
const fields = computed(() => visibleFields(props.schema, props.modelValue))
const directions = computed(() => [
    { value: 'after', name: t('after') },
    { value: 'before', name: t('before') },
])

function label(field) {
    return t(field.label, { reference: referencePhrase(props.reference, t) })
}

function selectOptions(field) {
    return field.options.map((option) => ({
        value: option.value,
        name: t(option.label, { reference: referencePhrase(props.reference, t) }),
    }))
}

function entityList(field) {
    return props.entities?.[field.entity] ?? []
}

function errorFor(field) {
    const message = props.errors?.[`${props.errorPrefix}${field.key}`]
    return Array.isArray(message) ? message[0] : (message ?? '')
}

function set(field, value) {
    emit('update:modelValue', withDefaults(props.schema, { ...props.modelValue, [field.key]: value }))
}

function durationParts(field) {
    const minutes = Number(props.modelValue[field.key]) || 0
    const absolute = Math.abs(minutes)
    return {
        hours: Math.floor(absolute / 60),
        minutes: absolute % 60,
        direction: minutes < 0 ? 'before' : 'after',
    }
}

function setDuration(field, change) {
    const parts = { ...durationParts(field), ...change }
    const absolute = Math.max(0, Number(parts.hours) || 0) * 60 + Math.min(59, Math.max(0, Number(parts.minutes) || 0))
    set(field, field.signed && parts.direction === 'before' ? -absolute : absolute)
}
</script>
