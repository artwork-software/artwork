<template>
    <!-- Kund*in der Ausleihe aus dem CRM wählen (jeder Kontakttyp) oder neu als Funduskund*in anlegen -->
    <div>
        <div v-if="contact" class="flex items-center justify-between gap-2 rounded-md border border-border-subtle bg-surface-sunken px-3 py-2 text-sm">
            <span class="min-w-0 truncate">
                <span class="text-text-muted">{{ $t('CRM contact') }}:</span>
                <a :href="route('crm.contacts.show', contact.id)" target="_blank" rel="noopener" class="ml-1 font-medium text-accent-600 underline">{{ contact.display_name }}</a>
            </span>
            <button type="button" class="shrink-0 text-xs text-text-muted underline" @click="clear">{{ $t('Remove link') }}</button>
        </div>
        <div v-else class="relative">
            <BaseInput
                id="rental-customer-search"
                v-model="search"
                type="search"
                :label="$t('Find the customer in the CRM')"
                without-translation
                :placeholder="$t('Name of a contact')"
                :show-loading="loading"
                autocomplete="off"
            />
            <ul v-if="results.length" class="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-lg border border-border-subtle bg-surface p-1 shadow-overlay">
                <li v-for="result in results" :key="result.id">
                    <button type="button" class="flex w-full items-center justify-between gap-3 rounded-md px-2.5 py-1.5 text-left text-sm hover:bg-surface-hover" @click="select(result)">
                        <span class="min-w-0 truncate text-text">{{ result.display_name }}</span>
                        <span v-if="result.contact_type" class="shrink-0 text-xs text-text-muted">{{ result.contact_type.name }}</span>
                    </button>
                </li>
            </ul>
            <p v-else-if="searched && search.trim().length >= 2 && !loading" class="mt-1 text-xs text-text-muted">{{ $t('No contact found.') }}</p>
            <div class="mt-2">
                <BaseCheckbox
                    id="create_crm_contact"
                    :model-value="create"
                    :label="$t('Save as fundus customer in the CRM')"
                    :description="$t('Creates a contact with the external name. Later rentals of this person can then be linked to it.')"
                    @update:model-value="$emit('update:create', $event)"
                />
            </div>
        </div>
    </div>
</template>

<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import axios from 'axios'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'

defineOptions({ name: 'RentalCustomerPicker' })

defineProps({
    /** gewählter Kontakt { id, display_name } oder null */
    contact: { type: Object, default: null },
    create: { type: Boolean, default: false },
})

const emit = defineEmits(['update:contact', 'update:create'])

const search = ref('')
const results = ref([])
const loading = ref(false)
const searched = ref(false)
let timer = null
let sequence = 0

watch(search, (value) => {
    clearTimeout(timer)
    searched.value = false
    if (value.trim().length < 2) {
        results.value = []
        return
    }
    // kurz warten, bis die Eingabe steht
    timer = setTimeout(async () => {
        const current = ++sequence
        loading.value = true
        try {
            const { data } = await axios.get(route('crm.contacts.search'), { params: { search: value.trim() } })
            if (current === sequence) {
                results.value = data
                searched.value = true
            }
        } catch (error) {
            if (current === sequence) {
                results.value = []
            }
        } finally {
            if (current === sequence) {
                loading.value = false
            }
        }
    }, 250)
})

const select = (result) => {
    emit('update:contact', { id: result.id, display_name: result.display_name })
    emit('update:create', false)
    search.value = ''
    results.value = []
}
const clear = () => emit('update:contact', null)

onBeforeUnmount(() => clearTimeout(timer))
</script>
