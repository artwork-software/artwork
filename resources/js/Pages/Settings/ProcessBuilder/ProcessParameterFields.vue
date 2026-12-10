<template>
    <div class="space-y-4">
        <!-- Felder einer Gruppe stehen zusammen in einer Karte, damit erkennbar ist, worum es gerade geht -->
        <div
            v-for="(section, sectionIndex) in sections"
            :key="section.key ?? `plain-${sectionIndex}`"
            :class="section.group ? 'rounded-lg border border-border-subtle bg-surface-sunken/40 p-3' : ''"
        >
            <div v-if="section.group" class="mb-3">
                <h4 class="font-lexend text-[11px] font-semibold uppercase tracking-[0.08em] text-accent-600">{{ $t(section.group.label) }}</h4>
                <p v-if="section.group.help" class="mt-0.5 text-xs text-text-muted">{{ $t(section.group.help) }}</p>
            </div>
            <div class="grid grid-cols-1 gap-x-4 gap-y-3 md:grid-cols-2">
                <div
                    v-for="field in section.fields"
                    :key="field.key"
                    :class="isFullWidth(field) ? 'md:col-span-2' : ''"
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
                    >
                        <template v-if="field.hint" #label>
                            <span class="flex items-center gap-1">
                                <span class="truncate">{{ label(field) }}</span>
                                <ToolTipComponent
                                    v-if="field.hint"
                                    direction="top"
                                    :tooltip-text="hint(field)"
                                    icon="IconInfoCircle"
                                    icon-size="h-3.5 w-3.5"
                                    gray-icon
                                />
                            </span>
                        </template>
                    </ArtworkBaseListbox>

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
                    >
                        <template v-if="field.hint" #label>
                            <span class="flex items-center gap-1">
                                <span class="truncate">{{ label(field) }}</span>
                                <ToolTipComponent
                                    v-if="field.hint"
                                    direction="top"
                                    :tooltip-text="hint(field)"
                                    icon="IconInfoCircle"
                                    icon-size="h-3.5 w-3.5"
                                    gray-icon
                                />
                            </span>
                        </template>
                    </ArtworkBaseListbox>

                    <ArtworkBaseListbox
                        v-else-if="field.type === 'entity'"
                        :model-value="entityList(field).find((entry) => Number(entry.id) === Number(modelValue[field.key])) ?? null"
                        :items="entityList(field)"
                        by="id"
                        option-label="name"
                        :label="label(field)"
                        :placeholder="$t('Please select')"
                        @update:model-value="(entry) => set(field, entry?.id ?? null)"
                    >
                        <template v-if="field.hint" #label>
                            <span class="flex items-center gap-1">
                                <span class="truncate">{{ label(field) }}</span>
                                <ToolTipComponent
                                    v-if="field.hint"
                                    direction="top"
                                    :tooltip-text="hint(field)"
                                    icon="IconInfoCircle"
                                    icon-size="h-3.5 w-3.5"
                                    gray-icon
                                />
                            </span>
                        </template>
                    </ArtworkBaseListbox>

                    <div v-else-if="field.type === 'boolean'" class="flex items-center gap-1 pt-1">
                        <ArtworkBaseToggle
                            :id="`${idPrefix}-${field.key}`"
                            :model-value="!!modelValue[field.key]"
                            :label="label(field)"
                            is-small
                            @update:model-value="(value) => set(field, value)"
                        />
                        <ToolTipComponent
                            v-if="field.hint"
                            direction="top"
                            :tooltip-text="hint(field)"
                            icon="IconInfoCircle"
                            icon-size="h-3.5 w-3.5"
                            gray-icon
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
                        <div v-if="field.hint" class="mb-1 flex items-center gap-1 text-xs text-text-muted">
                            <span>{{ $t('How the distance is entered') }}</span>
                            <ToolTipComponent
                                v-if="field.hint"
                                direction="top"
                                :tooltip-text="hint(field)"
                                icon="IconInfoCircle"
                                icon-size="h-3.5 w-3.5"
                                gray-icon
                            />
                        </div>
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
                            <div v-if="field.signed" class="w-40 shrink-0">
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
            <p v-if="section.group && groupNotes[section.key]" class="mt-3 rounded-md bg-surface px-3 py-2 text-xs text-text" role="status">
                <span class="font-medium">{{ $t('Result') }}:</span> {{ groupNotes[section.key] }}
            </p>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import ToolTipComponent from '@/Components/ToolTips/ToolTipComponent.vue'
import { fieldSections, referencePhrase, visibleFields, withDefaults } from '@/Helper/processChain.js'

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
    // Ergebniszeile je Gruppe (Schlüssel der Gruppe → fertiger Satz), z. B. die berechnete Zeit
    groupNotes: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['update:modelValue'])

const { t } = useI18n()
const $t = t

const fullWidthKeys = ['start_mode', 'end_mode']
const sections = computed(() => fieldSections(visibleFields(props.schema, props.modelValue)))
const directions = computed(() => [
    { value: 'after', name: t('after') },
    { value: 'before', name: t('before') },
])

/** Auswahl von Beginn/Ende und Abstände mit Richtung brauchen die volle Breite, sonst wird die Richtung abgeschnitten. */
function isFullWidth(field) {
    return field.type === 'text' || fullWidthKeys.includes(field.key) || (field.type === 'duration' && field.signed)
}

function hint(field) {
    return t(field.hint, { reference: referencePhrase(props.reference, t) })
}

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
