<template>
    <!-- Status-Chip aus dem Katalog von artwork: grün verfügbar, rot nicht verfügbar -->
    <BaseChip :variant="availability.available > 0 ? 'success' : 'danger'" class="max-w-full">
        <span class="inline-block size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true"></span>
        <span class="truncate">
            <template v-if="availability.available > 0">
                {{ availability.total > 1
                    ? $t('{available} of {total} available', { available: availability.available, total: availability.total })
                    : $t('Available') }}
            </template>
            <template v-else>{{ $t('Not available') }}</template>
        </span>
    </BaseChip>
</template>

<script setup>
import BaseChip from '@/Artwork/Chips/BaseChip.vue'

defineOptions({ name: 'ShopAvailability' })

defineProps({
    /** { available, total } */
    availability: { type: Object, required: true },
})
</script>
