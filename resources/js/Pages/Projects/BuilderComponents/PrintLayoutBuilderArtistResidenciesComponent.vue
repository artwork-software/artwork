<template>
    <div>
        <div class="pl-label">{{ $t('artist management') }}</div>
        <table v-if="residencies?.length > 0" class="pl-table">
            <thead>
                <tr>
                    <th scope="col">{{ $t('Name') }}</th>
                    <th scope="col">{{ $t('Position') }}</th>
                    <th scope="col">{{ $t('Arrival date') }}</th>
                    <th scope="col">{{ $t('Date departure') }}</th>
                    <th scope="col">{{ $t('Accommodation') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="residency in residencies" :key="residency.id">
                    <td class="pl-strong">{{ residency.display_name || '–' }}</td>
                    <td>{{ residency.position || '–' }}</td>
                    <td class="pl-nowrap">{{ formatDate(residency.arrival_date) }}</td>
                    <td class="pl-nowrap">{{ formatDate(residency.departure_date) }}</td>
                    <td>{{ residency.accommodation?.name || '–' }}</td>
                </tr>
            </tbody>
        </table>
        <div v-else class="pl-empty">{{ $t('No entries') }}</div>
    </div>
</template>
<script setup>
import { computed } from 'vue'

const props = defineProps({
    project: {
        type: Object,
        required: true,
    },
    component: {
        type: Object,
        required: false,
    },
})

const residencies = computed(() => props.project?.artist_residencies || [])

const formatDate = (dateString) => {
    if (!dateString) return '-';
    const date = new Date(dateString);
    return date.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' });
}
</script>
<style scoped>
</style>
