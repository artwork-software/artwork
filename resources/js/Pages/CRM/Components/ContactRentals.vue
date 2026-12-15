<template>
    <!-- Ausleihen aus dem Fundus dieses Kontakts: laufende zuerst, dann vergangene -->
    <div>
        <div class="mb-4 flex justify-end">
            <a :href="route('extern-issue-of-material.rental-desk', { contact: contactId })" class="ui-button">
                <IconCirclePlus class="size-4" stroke-width="1.5" aria-hidden="true" />
                {{ $t('New rental') }}
            </a>
        </div>
        <div v-if="loading" class="space-y-2 animate-pulse" aria-hidden="true">
            <div class="h-14 rounded-lg bg-surface-sunken"></div>
            <div class="h-14 rounded-lg bg-surface-sunken"></div>
        </div>
        <BaseAlertComponent v-else-if="failed" type="info" message="The rentals could not be loaded." use-translation />
        <BaseAlertComponent v-else-if="!rentals.length" type="info" message="This contact has not rented anything yet." use-translation />
        <template v-else>
            <section v-for="group in groups" :key="group.label" class="mb-6">
                <h3 class="mb-2 font-lexend text-sm font-semibold text-text">
                    {{ $t(group.label) }}
                    <span class="ml-1 rounded-full bg-surface-sunken px-2 py-0.5 text-xs font-normal text-text-muted">{{ group.rentals.length }}</span>
                </h3>
                <ul class="divide-y divide-border-subtle rounded-lg border border-border-subtle bg-surface">
                    <li v-for="rental in group.rentals" :key="rental.id" class="flex flex-wrap items-start justify-between gap-3 px-4 py-3">
                        <div class="min-w-0">
                            <a :href="route('extern-issue-of-material.index', { issue: rental.id })" class="font-medium text-accent-600 underline">{{ rental.name }}</a>
                            <p class="text-sm text-text-muted">
                                {{ rental.articles.map((article) => article.quantity + ' × ' + article.name).join(', ') }}
                            </p>
                        </div>
                        <div class="shrink-0 text-right text-sm">
                            <p class="tabular-nums" :class="rental.overdue ? 'font-semibold text-danger' : 'text-text'">
                                {{ formatDate(rental.issue_date) }} – {{ formatDate(rental.return_date) }}
                                <span v-if="rental.overdue" class="block text-xs font-normal">{{ $t('Overdue') }}</span>
                            </p>
                            <p v-if="rental.total !== null" class="tabular-nums text-text-muted">
                                {{ formatCurrency(rental.total) }}
                                <span v-if="rental.paid_at" class="ml-1 text-success">· {{ $t('Paid') }}</span>
                            </p>
                        </div>
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import axios from 'axios'
import { IconCirclePlus } from '@tabler/icons-vue'
import BaseAlertComponent from '@/Components/Alerts/BaseAlertComponent.vue'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import { groupRentals } from '@/Pages/IssueOfMaterial/Components/rentalDeskTools.js'

defineOptions({ name: 'ContactRentals' })

const props = defineProps({
    contactId: { type: Number, required: true },
})

const { formatCurrency, formatDate } = useInstanceFormat()
const loading = ref(true)
const failed = ref(false)
const rentals = ref([])
const groups = computed(() => groupRentals(rentals.value))

onMounted(async () => {
    try {
        const { data } = await axios.get(route('crm.contacts.rentals', props.contactId), { skipErrorToast: true })
        rentals.value = data.rentals
    } catch (error) {
        failed.value = true
    } finally {
        loading.value = false
    }
})
</script>
