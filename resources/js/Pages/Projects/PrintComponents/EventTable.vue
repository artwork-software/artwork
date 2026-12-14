<template>
    <div>
        <div class="pl-label">{{ $t('Events') }}</div>
        <table class="pl-table">
            <thead>
                <tr>
                    <th v-if="usePage().props.event_status_module" scope="col">{{ $t('Event Status') }}</th>
                    <th scope="col">{{ $t('Day') }}</th>
                    <th scope="col">{{ $t('Period') }}</th>
                    <th scope="col">{{ $t('Event type') }}</th>
                    <th scope="col">{{ $t('Event name') }}</th>
                    <th scope="col">{{ $t('Room') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="event in project.events" :key="event.id">
                    <td v-if="usePage().props.event_status_module">
                        <span class="pl-chip">
                            <span class="pl-chip__dot" :style="{ backgroundColor: event.status?.color }"></span>
                            {{ event.status?.name }}
                        </span>
                    </td>
                    <td class="pl-nowrap pl-strong">{{ event.event_date_without_time.start }}</td>
                    <td class="pl-nowrap">{{ event.times_without_dates.start }} – {{ event.times_without_dates.end }}</td>
                    <td>{{ event.eventTypeName }}</td>
                    <td>{{ event.alwaysEventName }}</td>
                    <td>{{ event.roomName }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<script setup>

import {usePage} from "@inertiajs/vue3";

const props = defineProps({
    project: {
        type: Object,
        required: true
    },
})

</script>

<style scoped>

</style>