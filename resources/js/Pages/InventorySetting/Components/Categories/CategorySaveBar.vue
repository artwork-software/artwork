<template>
    <div
        class="sticky bottom-4 z-20 mt-4 rounded-lg border border-border bg-surface shadow-raised"
        role="region"
        :aria-label="$t('You have unsaved changes')"
    >
        <div v-if="impact.items.length > 0 || showOptions" class="border-b border-border-subtle">
            <button
                type="button"
                class="flex w-full items-center gap-2 px-4 py-2 text-left text-xs font-medium text-text-subtle hover:text-text"
                :aria-expanded="String(expanded)"
                aria-controls="category-save-impact"
                @click="userExpanded = !expanded"
            >
                <span>{{ $t('What this change does to existing articles') }} ({{ impact.items.length }})</span>
                <PropertyIcon
                    v-if="!expanded && hasWarning"
                    name="IconAlertTriangle"
                    class="size-3.5 text-warning"
                    aria-hidden="true"
                />
                <PropertyIcon
                    name="IconChevronDown"
                    class="ml-auto size-4 transition-transform"
                    :class="expanded ? 'rotate-180' : ''"
                    aria-hidden="true"
                />
            </button>
            <div v-if="expanded" id="category-save-impact" class="max-h-56 overflow-y-auto px-4 pb-3">
            <ul class="space-y-1">
                <li v-for="(item, index) in impact.items" :key="index" class="flex items-start gap-2 text-sm text-text">
                    <PropertyIcon
                        :name="iconOf(item)"
                        class="mt-0.5 size-4 shrink-0"
                        :class="isWarning(item) ? 'text-warning' : 'text-text-subtle'"
                        aria-hidden="true"
                    />
                    <span>{{ textOf(item) }}</span>
                </li>
            </ul>

            <div v-if="showOptions" class="mt-3 space-y-2">
                <BaseCheckbox
                    v-if="impact.canApplyDefaults"
                    id="category-apply-defaults"
                    v-model="applyDefaults"
                    :label="$t('Enter the default values of new properties on the existing articles')"
                    :description="$t('Without this, new fields start empty on existing articles.')"
                />
                <BaseCheckbox
                    v-if="impact.removedWithValues > 0"
                    id="category-purge-removed"
                    v-model="purgeRemoved"
                    :label="$t('Also delete the values of removed properties on the articles')"
                    :description="$t('Without this, the values stay on the articles as legacy fields and can be removed there one by one. Uploaded files are always kept.')"
                />
            </div>
            </div>
        </div>

        <!-- Rechts bleibt Platz für die schwebende Assistenten-Schaltfläche -->
        <div class="flex flex-wrap items-center justify-between gap-3 py-3 pr-16 pl-4">
            <p class="flex items-center gap-2 text-sm text-text">
                <span class="size-2 shrink-0 rounded-full bg-warning"></span>
                <span v-if="problemText" class="text-danger">{{ problemText }}</span>
                <span v-else-if="isNew">{{ $t('This category is not saved yet.') }}</span>
                <span v-else>{{ $t('Unsaved changes to “{name}”', {name}) }}</span>
            </p>
            <div class="flex items-center gap-2">
                <BaseUIButton
                    :label="isNew ? 'Cancel' : 'Discard changes'"
                    variant="secondary"
                    hide-icon
                    :disabled="processing"
                    @click="$emit('discard')"
                />
                <BaseUIButton
                    :label="isNew ? 'Create Category' : 'Save'"
                    variant="primary"
                    icon="IconDeviceFloppy"
                    :processing="processing"
                    :disabled="processing || problems.length > 0"
                    @click="$emit('save')"
                />
            </div>
        </div>
    </div>
</template>

<script setup>
import {computed, ref, watch} from 'vue'
import {useI18n} from 'vue-i18n'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import {NAME_MAX_LENGTH} from './categoryDraft.js'

defineOptions({name: 'CategorySaveBar'})

const applyDefaults = defineModel('applyDefaults', {type: Boolean, default: false})
const purgeRemoved = defineModel('purgeRemoved', {type: Boolean, default: false})

const props = defineProps({
    name: {type: String, default: ''},
    isNew: {type: Boolean, default: false},
    /** Ergebnis von computeImpact() */
    impact: {type: Object, required: true},
    /** Ergebnis von draftProblems() */
    problems: {type: Array, default: () => []},
    /** Meldungen der Server-Validierung nach einem abgelehnten Speichern */
    serverErrors: {type: Array, default: () => []},
    processing: {type: Boolean, default: false},
    /** Folgen-Liste einklappen, solange darüber gearbeitet wird (z. B. bei offener Eigenschaften-Suche) */
    compact: {type: Boolean, default: false},
})

defineEmits(['save', 'discard'])

const {t} = useI18n()

/** Ausdrückliche Wahl per Klick; ohne Wahl richtet sich die Liste nach `compact` */
const userExpanded = ref(null)
const expanded = computed(() => userExpanded.value ?? !props.compact)
watch(() => props.compact, () => {
    userExpanded.value = null
})

const showOptions = computed(() => props.impact.canApplyDefaults || props.impact.removedWithValues > 0)

const problemText = computed(() => {
    if (props.problems.includes('name')) {
        return t('The category needs a name.')
    }
    if (props.problems.includes('sub-name')) {
        return t('Every sub-category needs a name.')
    }
    if (props.problems.includes('sub-duplicate')) {
        return t('Two sub-categories have the same name.')
    }
    if (props.problems.includes('name-length')) {
        return t('Names may have at most {max} characters.', {max: NAME_MAX_LENGTH})
    }
    return props.serverErrors[0] ?? ''
})

const isWarning = (item) => item.kind === 'required' || (item.withValue ?? 0) > 0
const hasWarning = computed(() => props.impact.items.some(isWarning))

const iconOf = (item) => ({
    added: 'IconPlus',
    'moved-up': 'IconArrowBarToUp',
    'moved-down': 'IconArrowBarToDown',
    removed: 'IconMinus',
    'sub-deleted': 'IconTrash',
    required: 'IconAsterisk',
})[item.kind] ?? 'IconInfoCircle'

const valueNote = (item) => (item.withValue ?? 0) > 0
    ? ' ' + t('{count} of them have a value there.', {count: item.withValue}, item.withValue)
    : ' ' + t('None of them has a value there.')

const textOf = (item) => {
    switch (item.kind) {
        case 'added':
            return t(
                '“{property}” appears as a new field on {count} articles of “{scope}”.',
                {property: item.property, scope: item.scope, count: item.articles},
                item.articles
            )
        case 'moved-up':
            return t(
                '“{property}” moves up into the category and appears on {count} more articles.',
                {property: item.property, count: item.articles},
                item.articles
            )
        case 'moved-down':
            return t(
                '“{property}” moves into sub-categories. {count} articles outside of them lose the field.',
                {property: item.property, count: item.articles},
                item.articles
            ) + valueNote(item)
        case 'removed':
            return t(
                '“{property}” is removed from {count} articles of “{scope}”.',
                {property: item.property, scope: item.scope, count: item.articles},
                item.articles
            ) + valueNote(item)
        case 'sub-deleted':
            return t(
                'Sub-category “{scope}” is deleted. Its {count} articles stay in the category without a sub-category.',
                {scope: item.scope, count: item.articles},
                item.articles
            ) + (item.properties > 0 ? valueNote(item) : '')
        case 'required':
            return t(
                '“{property}” becomes a required field in “{scope}”. {count} articles have no value there yet and must be completed the next time they are edited.',
                {property: item.property, scope: item.scope, count: item.missing},
                item.missing
            )
        default:
            return ''
    }
}
</script>
