<template>
    <span class="inline-flex flex-wrap items-center gap-1.5">
        <span
            v-for="type in types"
            :key="type.id"
            class="inline-flex items-center rounded-full px-3 py-0.5 text-sm font-medium"
            :style="typeStyle(type)"
        >
            <PropertyIcon v-if="type.icon" :name="type.icon" class="mr-1.5 h-4 w-4" />
            {{ $t(type.name) }}
            <button
                v-if="canManage"
                type="button"
                class="ml-1.5 opacity-60 hover:opacity-100"
                :title="$t('Remove contact type')"
                :aria-label="$t('Remove contact type')"
                @click="typeToRemove = type"
            >
                <component :is="IconX" class="size-3.5" />
            </button>
        </span>

        <button
            v-if="canManage && selectableTypes.length"
            type="button"
            class="inline-flex items-center gap-1 rounded-full border border-dashed border-border px-2.5 py-0.5 text-sm text-text-subtle hover:border-accent-600 hover:text-accent-600"
            @click="showAddModal = true"
        >
            <component :is="IconPlus" class="size-3.5" />
            {{ $t('Further contact type') }}
        </button>

        <ArtworkBaseModal
            v-if="showAddModal"
            :title="$t('Add a further contact type')"
            :description="$t('The contact keeps its main type and additionally gets the fields of this type. It is also listed under this type.')"
            @close="showAddModal = false"
        >
            <div class="mt-4 space-y-4">
                <ArtworkBaseListbox
                    v-model="selectedType"
                    :items="selectableTypes"
                    by="id"
                    option-label="name"
                    option-key="id"
                    :label="$t('Contact type')"
                    :placeholder="$t('Select contact type')"
                    :use-translations="true"
                />
                <div class="flex justify-end gap-3 mt-6">
                    <BaseUIButton variant="secondary" hide-icon @click="showAddModal = false">{{ $t('Cancel') }}</BaseUIButton>
                    <BaseUIButton variant="primary" hide-icon :disabled="!selectedType || processing" @click="add">
                        {{ $t('Add') }}
                    </BaseUIButton>
                </div>
            </div>
        </ArtworkBaseModal>

        <ConfirmDeleteModal
            v-if="typeToRemove"
            :title="$t('Remove contact type')"
            :description="removeDescription"
            button="Remove"
            @close="typeToRemove = null"
            @delete="remove"
        />
    </span>
</template>

<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { IconPlus, IconX } from '@tabler/icons-vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import { useTranslation } from '@/Composeables/Translation.js'
import { lostPropertyValues } from '@/Pages/CRM/contactTypeProperties.js'

const props = defineProps({
    contact: { type: Object, required: true },
    /** Typen, die als weiterer Typ wählbar sind (mit properties) */
    typeOptions: { type: Array, default: () => [] },
    canManage: { type: Boolean, default: false },
})

const $t = useTranslation()

const types = computed(() => props.contact.additional_types ?? [])
const selectableTypes = computed(() => {
    const taken = new Set([props.contact.crm_contact_type_id, ...types.value.map((type) => type.id)])
    return props.typeOptions.filter((type) => !taken.has(type.id))
})

const typeStyle = (type) => (type.color
    ? { backgroundColor: type.color + '15', color: type.color }
    : { backgroundColor: '#eef2ff', color: '#3730a3' })

const showAddModal = ref(false)
const selectedType = ref(null)
const processing = ref(false)

const add = () => {
    processing.value = true
    router.post(route('crm.contacts.types.add', props.contact.id), {
        crm_contact_type_id: selectedType.value.id,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            showAddModal.value = false
            selectedType.value = null
        },
        onFinish: () => { processing.value = false },
    })
}

const typeToRemove = ref(null)

// Werte, die nur zu diesem Typ gehören, entfallen mit ihm
const removeDescription = computed(() => {
    if (!typeToRemove.value) return ''
    const remaining = [props.contact.contact_type, ...types.value.filter((type) => type.id !== typeToRemove.value.id)]
    const lost = lostPropertyValues(props.contact, remaining)
    const base = $t('The contact no longer has the type "{type}".', { type: $t(typeToRemove.value.name) })
    return lost.length
        ? `${base} ${$t('These values only belong to this type and are permanently deleted: {values}', { values: lost.map((entry) => $t(entry.name)).join(', ') })}`
        : base
})

const remove = () => {
    const type = typeToRemove.value
    typeToRemove.value = null
    router.delete(route('crm.contacts.types.remove', { crmContact: props.contact.id, crmContactType: type.id }), {
        preserveScroll: true,
    })
}
</script>
