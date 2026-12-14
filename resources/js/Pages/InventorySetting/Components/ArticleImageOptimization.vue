<template>
    <div>
        <h4 class="text-sm font-semibold text-text">
            {{ $t('Optimize article images') }}
        </h4>
        <p class="text-xs text-text-subtle mt-1">
            {{ $t('All article images are reduced to a longest edge of {0} pixels and compressed after upload. Existing images are processed automatically in the background after each update.', [state.max_dimension]) }}
        </p>
        <div v-if="isRunning" class="mt-3">
            <div class="h-2 w-full rounded-full bg-surface-muted overflow-hidden">
                <div class="h-full bg-accent-600 transition-all" :style="{ width: progressPercent + '%' }" />
            </div>
            <p class="text-xs text-text mt-2">
                {{ $t('{0} of {1} images checked, {2} reduced, {3} saved.', [checkedTotal, state.total, state.shrunk, formatBytes(state.bytes_saved)]) }}
            </p>
            <p class="text-xs text-text-subtle mt-1">
                {{ $t('The run works in the background in small steps. You can leave this page.') }}
            </p>
        </div>
        <div v-else class="mt-3">
            <p v-if="state.status === 'finished'" class="text-xs text-text">
                {{ $t('Last run finished: {0} images checked, {1} reduced, {2} saved.', [state.checked, state.shrunk, formatBytes(state.bytes_saved)]) }}
            </p>
            <p v-else-if="state.status === 'failed'" class="text-xs text-danger">
                {{ $t('The last run stopped with an error. It continues with the next update.') }}
            </p>
            <p v-if="state.failed > 0" class="text-xs text-text-subtle mt-1">
                {{ $t('{0} images could not be read and were left unchanged.', [state.failed]) }}
            </p>
            <p v-if="state.remaining > 0" class="text-xs text-text-subtle mt-1">
                {{ $t('{0} of {1} images have not been checked yet.', [state.remaining, state.total]) }}
            </p>
        </div>
    </div>
</template>

<script setup>
import {computed, onBeforeUnmount, onMounted, ref} from "vue";
import axios from "axios";
import {useTranslation} from "@/Composeables/Translation.js";

const props = defineProps({
    initialState: {
        type: Object,
        required: true,
    },
})

const $t = useTranslation()
const POLL_INTERVAL_MS = 4000

const state = ref({...props.initialState})
let pollTimer = null

const isRunning = computed(() => state.value.status === 'running')
const checkedTotal = computed(() => Math.max(0, state.value.total - state.value.remaining))
const progressPercent = computed(() => state.value.total > 0
    ? Math.min(100, Math.round((checkedTotal.value / state.value.total) * 100))
    : 0)

const formatBytes = (bytes) => {
    const units = ['B', 'KB', 'MB', 'GB', 'TB']
    let value = Math.max(0, Number(bytes) || 0)
    let unit = 0
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024
        unit++
    }
    return `${value.toLocaleString(undefined, {maximumFractionDigits: unit === 0 ? 0 : 1})} ${units[unit]}`
}

const stopPolling = () => {
    if (pollTimer) {
        clearInterval(pollTimer)
        pollTimer = null
    }
}

const refresh = async () => {
    try {
        const response = await axios.get(route('inventory-management.settings.general.article-image-optimization.status'))
        state.value = response.data
    } catch (error) {
        // Der nächste Abruf versucht es erneut.
    }
    if (!isRunning.value) {
        stopPolling()
    }
}

onMounted(() => {
    if (isRunning.value) {
        pollTimer = setInterval(refresh, POLL_INTERVAL_MS)
    }
})

onBeforeUnmount(stopPolling)
</script>
