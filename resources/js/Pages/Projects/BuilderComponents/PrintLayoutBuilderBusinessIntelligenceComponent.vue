<template>
    <div>
        <div class="pl-label">{{ $t('Business Intelligence') }}</div>
        <div v-if="biData">
            <div class="pl-subheading">{{ $t('Production data') }}</div>
            <dl class="pl-kv">
                <div><dt>{{ $t('New production') }}</dt><dd>{{ biData.is_new_production ? $t('Yes') : $t('No') }}</dd></div>
                <div><dt>{{ $t('Co-production') }}</dt><dd>{{ biData.is_co_production ? $t('Yes') : $t('No') }}</dd></div>
                <div><dt>{{ $t('Own production') }}</dt><dd>{{ biData.is_own_production ? $t('Yes') : $t('No') }}</dd></div>
                <div><dt>{{ $t('Germany premiere') }}</dt><dd>{{ biData.is_germany_premiere ? $t('Yes') : $t('No') }}</dd></div>
                <div v-if="biData.premiere_date"><dt>{{ $t('Premiere date') }}</dt><dd>{{ formatDate(biData.premiere_date) }}</dd></div>
            </dl>
            <template v-if="biData.visitors_total || biData.sold_tickets_total || biData.revenue_total">
                <div class="pl-subheading">{{ $t('Key figures') }}</div>
                <dl class="pl-kv">
                    <div v-if="biData.visitors_total"><dt>{{ $t('Visitors') }}</dt><dd>{{ biData.visitors_total }}</dd></div>
                    <div v-if="biData.sold_tickets_total"><dt>{{ $t('Sold tickets') }}</dt><dd>{{ biData.sold_tickets_total }}</dd></div>
                    <div v-if="biData.revenue_total"><dt>{{ $t('Revenue') }}</dt><dd>{{ biData.revenue_total }}</dd></div>
                </dl>
            </template>
        </div>
        <div v-else class="pl-empty">{{ $t('No BI data available') }}</div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    project: { type: Object, required: true },
    component: { type: Object, required: false },
});

const biData = computed(() => props.project?.bi_data || null);

const formatDate = (dateString) => {
    if (!dateString) return '-';
    const date = new Date(dateString);
    if (isNaN(date.getTime())) return dateString;
    const day = String(date.getDate()).padStart(2, '0');
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const year = date.getFullYear();
    return `${day}.${month}.${year}`;
};
</script>
