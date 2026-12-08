<template>
    <div>
        <div class="pl-label">{{ title }}</div>
        <div v-if="contacts.length === 0" class="pl-empty">{{ $t('No entries') }}</div>
        <ul v-else class="pl-list">
            <li v-for="contact in contacts" :key="contact.id">
                <div>
                    <span class="pl-strong">{{ contact.display_name }}</span>
                    <span v-if="contact.is_artist || contact.roles?.length" class="pl-muted">
                        · {{ [contact.is_artist ? $t('Artist') : null, ...(contact.roles ?? [])].filter(Boolean).join(', ') }}
                    </span>
                    <span v-if="contact.contact_type" class="pl-muted"> · {{ $t(contact.contact_type.name) }}</span>
                </div>
                <dl v-if="contact.fields.length" class="pl-kv" style="margin-top: 1mm">
                    <div v-for="field in contact.fields" :key="field.property_id">
                        <dt>{{ $t(field.name) }}</dt>
                        <dd class="pl-value" style="font-weight: 400">{{ formatValue(field) }}</dd>
                    </div>
                </dl>
            </li>
        </ul>
    </div>
</template>

<script setup>
import { crmPropertyDisplayText } from '@/Helper/CrmPropertyValue.js'
import { computed } from 'vue'
import { useTranslation } from '@/Composeables/Translation.js'

const props = defineProps({
    project: {
        type: Object,
        required: true,
    },
    component: {
        type: Object,
        required: true,
    },
})

const $t = useTranslation()

const title = computed(() => props.component.data?.title || props.component.name)
const contacts = computed(() => props.project.crm_contact_lists?.[props.component.id] ?? [])

function formatValue(field) {
    if (field.type === 'checkbox') return field.value === '1' ? $t('Yes') : $t('No')
    if (field.type === 'multiselect') return crmPropertyDisplayText(field.value, field.type)
    if (field.type === 'date' && field.value) return new Date(field.value).toLocaleDateString()
    return field.value
}
</script>
