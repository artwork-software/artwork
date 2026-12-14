<template>
    <!--
        Dedicated print-layout renderer for the shift component (ShiftTab).
        The interactive ShiftTab.vue is not printable, so the print layout uses
        this table: one row per shift with date/time, craft, room, staffing
        and description.
    -->
    <div>
        <div class="pl-label">{{ $t('Shifts') }}</div>
        <table v-if="shifts.length" class="pl-table">
            <thead>
                <tr>
                    <th scope="col">{{ $t('Period') }}</th>
                    <th scope="col">{{ $t('Craft') }}</th>
                    <th scope="col">{{ $t('Room') }}</th>
                    <th scope="col">{{ $t('Employees') }}</th>
                    <th scope="col">{{ $t('Description') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="shift in shifts" :key="shift.id">
                    <td class="pl-nowrap pl-strong">{{ shift.time_span_label }}</td>
                    <td class="pl-nowrap">{{ craftLabel(shift) || '–' }}</td>
                    <td>{{ shift.room?.name || '–' }}</td>
                    <td class="pl-nowrap">{{ assignedCount(shift) }}/{{ shift.max_users ?? 0 }}</td>
                    <td class="pl-value">{{ shift.description }}</td>
                </tr>
            </tbody>
        </table>
        <div v-else class="pl-empty">{{ $t('No entries') }}</div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    project: {
        type: Object,
        required: true,
    },
    component: {
        type: Object,
        required: false,
    },
});

const shifts = computed(() => props.project?.shifts ?? []);

const craftLabel = (shift) => shift.craft?.abbreviation || shift.craft?.name || '';

const assignedCount = (shift) =>
    (shift.users?.length ?? 0) +
    (shift.freelancer?.length ?? 0) +
    (shift.serviceProvider?.length ?? 0);
</script>
