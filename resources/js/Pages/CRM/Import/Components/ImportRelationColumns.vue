<template>
    <div class="mt-6 rounded-lg border border-border-subtle bg-surface-sunken p-4 max-w-2xl">
        <h3 class="text-sm font-semibold text-text">{{ $t('Organizations and further contact types') }}</h3>
        <p class="mt-1 text-sm text-text-subtle">
            {{ $t('Optional: columns that link the imported contacts to existing organizations or give them further contact types. Separate several entries in one cell with a semicolon (;).') }}
        </p>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <ArtworkBaseListbox
                v-for="field in fields"
                :key="field.key"
                :model-value="optionOf(modelValue[field.key])"
                :items="columnOptions"
                by="value"
                option-label="label"
                option-key="value"
                :label="$t(field.label)"
                :enable-search="false"
                @update:model-value="(option) => update(field.key, option)"
            />
        </div>
        <p class="mt-3 text-xs text-text-subtle">
            {{ $t('Organizations are matched by their exact name and must already exist. The designation column names the link, e.g. "Conductor". Entries that cannot be matched are listed after the import; the contact is imported anyway.') }}
        </p>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import { useTranslation } from '@/Composeables/Translation.js'

const props = defineProps({
    headers: { type: Array, required: true },
    /** { organization: number|null, organization_label: number|null, additional_types: number|null } */
    modelValue: { type: Object, required: true },
})

const emit = defineEmits(['update:modelValue'])

const $t = useTranslation()

const fields = [
    { key: 'organization', label: 'Column with the organization' },
    { key: 'organization_label', label: 'Column with the designation of the link' },
    { key: 'additional_types', label: 'Column with further contact types' },
]

const columnOptions = computed(() => [
    { value: null, label: $t('Do not import') },
    ...props.headers.map((header, index) => ({ value: index, label: String(header ?? '') || `#${index + 1}` })),
])

const optionOf = (value) => columnOptions.value.find((option) => option.value === (value ?? null)) ?? columnOptions.value[0]

const update = (key, option) => {
    emit('update:modelValue', { ...props.modelValue, [key]: option?.value ?? null })
}
</script>
