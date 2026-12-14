<template>
    <!--
        Dedicated print-layout renderer for the "BI key figures" component.
        Kept separate from BuilderBiKeyFiguresDisplay.vue (used in the project
        management view) so that print-only styling changes never leak elsewhere.
    -->
    <div>
        <div class="pl-label">{{ $t('Key figures') }}</div>
        <dl v-if="hasData" class="pl-kv">
            <div v-if="figures.visitors !== null && figures.visitors !== undefined">
                <dt>{{ $t('Visitors') }}</dt>
                <dd>{{ formatInt(figures.visitors) }}</dd>
            </div>
            <div v-if="figures.revenue !== null && figures.revenue !== undefined">
                <dt>{{ $t('Revenue') }}</dt>
                <dd>{{ formatCurrency(figures.revenue) }}</dd>
            </div>
            <div v-if="figures.occupancy !== null && figures.occupancy !== undefined">
                <dt>{{ $t('Occupancy rate') }}</dt>
                <dd>{{ figures.occupancy.toFixed(1) }} %</dd>
            </div>
        </dl>
        <div v-else class="pl-empty">–</div>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { useInstanceFormat } from "@/Composeables/InstanceFormat.js";

const instanceFormat = useInstanceFormat();

const props = defineProps({
    project: { type: Object, required: true },
    component: { type: Object, required: false },
});

const figures = computed(() => props.project?.bi_key_figures ?? {});

const hasData = computed(() => {
    const f = figures.value;
    return [f.visitors, f.revenue, f.occupancy].some(v => v !== null && v !== undefined);
});

const numberFmt = new Intl.NumberFormat(instanceFormat.numberLocale);
const currencyFmt = new Intl.NumberFormat(instanceFormat.numberLocale, { style: 'currency', currency: instanceFormat.currency });
const formatInt = (v) => numberFmt.format(v ?? 0);
const formatCurrency = (v) => currencyFmt.format(v ?? 0);
</script>
