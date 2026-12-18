<template>
    <ArtworkBaseModal
        :title="$t('Change contact type')"
        :description="$t('Move this contact to a different contact type.')"
        @close="$emit('close')"
    >
        <div class="mt-4 space-y-4">
            <ArtworkBaseListbox
                v-model="selectedType"
                :items="selectableTypes"
                by="id"
                option-label="name"
                option-key="id"
                :label="$t('New contact type')"
                :placeholder="$t('Select contact type')"
                :use-translations="true"
            />

            <div v-if="selectedType && lostValues.length" class="rounded-md bg-danger-surface border border-danger-border p-4">
                <p class="text-sm font-medium text-danger">
                    {{ $t('The following values are not part of the new contact type and will be permanently deleted:') }}
                </p>
                <ul class="mt-2 space-y-0.5">
                    <li v-for="entry in lostValues" :key="entry.id" class="text-sm text-danger">
                        <span class="font-medium">{{ $t(entry.name) }}:</span> {{ entry.value }}
                    </li>
                </ul>
            </div>
            <div v-else-if="selectedType" class="rounded-md bg-success-surface border border-success-border p-4">
                <p class="text-sm text-success">{{ $t('All current values are also available in the new contact type.') }}</p>
            </div>

            <div class="flex justify-end gap-3 mt-6">
                <BaseUIButton variant="secondary" hide-icon @click="$emit('close')">{{ $t('Cancel') }}</BaseUIButton>
                <BaseUIButton variant="primary" hide-icon :disabled="!selectedType || processing" @click="submit">
                    {{ $t('Change type') }}
                </BaseUIButton>
            </div>
        </div>
    </ArtworkBaseModal>
</template>

<script setup>
import { ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import { crmPropertyDisplayText } from '@/Helper/CrmPropertyValue.js'
import { useTranslation } from '@/Composeables/Translation.js'
import { isMirroredContactType } from '@/Pages/CRM/mirroredContactTypes.js'

const $t = useTranslation()

const props = defineProps({
    contact: { type: Object, required: true },
    contactTypes: { type: Array, required: true },
})

const emit = defineEmits(['close'])

const selectableTypes = computed(() =>
    props.contactTypes.filter(t =>
        t.id !== props.contact.crm_contact_type_id && !isMirroredContactType(t.slug)
    )
)

const selectedType = ref(null)
const processing = ref(false)

// Werte, deren Eigenschaft dem neuen Typ nicht zugewiesen ist — sie werden beim
// Wechsel serverseitig gelöscht.
// Lesbar statt Rohwert: Dateiname statt Speicherpfad, Liste statt JSON, Ja/Nein, deutsches Datum
const readableValue = (propertyValue) => {
    const type = propertyValue.property?.type
    const value = propertyValue.value
    if (type === 'upload') return propertyValue.file_name || String(value).split('/').pop()
    if (type === 'checkbox') return value === '1' ? $t('Yes') : $t('No')
    if (type === 'date') {
        const [year, month, day] = String(value).slice(0, 10).split('-')
        return year && month && day ? `${day}.${month}.${year}` : value
    }
    return crmPropertyDisplayText(value, type)
}

const lostValues = computed(() => {
    if (!selectedType.value) return []
    // Werte der weiteren Typen des Kontakts bleiben erhalten
    const keptIds = new Set(
        [selectedType.value, ...(props.contact.additional_types ?? [])]
            .flatMap(type => type.properties ?? [])
            .map(p => p.id)
    )

    return (props.contact.property_values ?? [])
        .filter(v => v.value !== null && String(v.value).trim() !== '' && !keptIds.has(v.crm_property_id))
        .map(v => ({
            id: v.id,
            name: v.property?.name ?? `#${v.crm_property_id}`,
            value: readableValue(v),
        }))
})

const submit = () => {
    processing.value = true
    router.patch(route('crm.contacts.change-type', props.contact.id), {
        crm_contact_type_id: selectedType.value.id,
    }, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onFinish: () => { processing.value = false },
    })
}
</script>
