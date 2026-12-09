<template>
    <div>
        <div v-if="component.data?.label" class="pl-label">{{ component.data.label }}</div>
        <table class="pl-table pl-position-table">
            <thead>
                <tr>
                    <th scope="col" class="pl-position-table__number">{{ $t('Pos.') }}</th>
                    <th scope="col">{{ $t('Position description') }}</th>
                    <th scope="col" class="pl-position-table__amount">{{ $t('Quantity') }}</th>
                    <th scope="col" class="pl-position-table__amount">{{ $t('Unit price') }}</th>
                    <th scope="col" class="pl-position-table__amount">{{ $t('Amount') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(position, index) in positions" :key="index">
                    <td class="pl-position-table__number">{{ index + 1 }}</td>
                    <td class="pl-value">{{ position.description }}</td>
                    <td class="pl-position-table__amount">{{ quantity(position.quantity) }} {{ position.unit }}</td>
                    <td class="pl-position-table__amount">{{ money(position.unit_price) }}</td>
                    <td class="pl-position-table__amount">{{ money(lineTotal(position)) }}</td>
                </tr>
            </tbody>
        </table>
        <!-- Summen außerhalb der Tabelle: Streifen- und Rasterstil sollen sie nicht einfärben -->
        <dl class="pl-position-totals">
            <template v-if="totals.taxRate > 0">
                <div>
                    <dt>{{ $t('Subtotal (net)') }}</dt>
                    <dd>{{ money(totals.net) }}</dd>
                </div>
                <div>
                    <dt>{{ $t('VAT {0} %', [quantity(totals.taxRate)]) }}</dt>
                    <dd>{{ money(totals.tax) }}</dd>
                </div>
            </template>
            <div class="pl-position-totals__total">
                <dt>{{ totals.taxRate > 0 ? $t('Total amount') : $t('Total') }}</dt>
                <dd>{{ money(totals.gross) }}</dd>
            </div>
        </dl>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useInstanceFormat } from '@/Composeables/InstanceFormat.js'
import {
    formatAmount,
    formatQuantity,
    lineTotal,
    positionTotals,
    storedPositions,
    taxRateOf,
} from '@/Helper/positionTable.js'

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

const instanceFormat = useInstanceFormat()

const positions = computed(() => storedPositions(props.project['PositionTable']?.[props.component.id]?.data))
const totals = computed(() => positionTotals(positions.value, taxRateOf(props.component.data)))
const currency = computed(() => String(props.component.data?.currency ?? '').trim() || instanceFormat.currency)

const money = (value) => formatAmount(value, { locale: instanceFormat.numberLocale, currency: currency.value })
const quantity = (value) => formatQuantity(value, instanceFormat.numberLocale)
</script>
