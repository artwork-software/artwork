<template>
    <div>
        <h4 class="text-sm font-semibold text-text">
            {{ $t('Reduce existing images') }}
        </h4>
        <p class="text-xs text-text-subtle mt-1">
            {{ $t('Reduces all stored article images to a longest edge of {0} pixels. This saves storage and makes pages load faster. Smaller images stay untouched.', [state.max_dimension]) }}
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
            <BaseAlertComponent
                v-if="state.stalled"
                class="mt-2"
                type="warning"
                :message="$t('The run has not reported for a while. You can start it again, it continues where it stopped.')"
            />
            <div class="mt-3 flex gap-2">
                <BaseUIButton
                    label="Cancel run"
                    is-cancel-button
                    hide-icon
                    :processing="cancelling"
                    @click="cancel"
                />
                <BaseUIButton
                    v-if="state.stalled"
                    label="Start again"
                    icon="IconPlayerPlay"
                    :processing="starting"
                    @click="start"
                />
            </div>
        </div>

        <div v-else class="mt-3">
            <p v-if="state.status === 'finished'" class="text-xs text-text">
                {{ $t('Last run finished: {0} images checked, {1} reduced, {2} saved.', [state.checked, state.shrunk, formatBytes(state.bytes_saved)]) }}
            </p>
            <p v-else-if="state.status === 'cancelled'" class="text-xs text-text">
                {{ $t('Last run cancelled: {0} images checked, {1} reduced, {2} saved.', [state.checked, state.shrunk, formatBytes(state.bytes_saved)]) }}
            </p>
            <p v-else-if="state.status === 'failed'" class="text-xs text-danger">
                {{ $t('The last run stopped with an error. Start it again, it continues behind the image it stopped at.') }}
            </p>
            <p v-if="state.failed > 0" class="text-xs text-text-subtle mt-1">
                {{ $t('{0} images could not be read and were left unchanged.', [state.failed]) }}
            </p>
            <p class="text-xs text-text-subtle mt-1">
                {{ $t('{0} of {1} images have not been checked yet.', [state.remaining, state.total]) }}
            </p>
            <BaseUIButton
                class="mt-3"
                label="Reduce existing images"
                icon="IconPhotoDown"
                :disabled="state.remaining === 0"
                @click="openConfirmation"
            />
        </div>

        <ArtworkBaseModal
            v-if="showConfirmation"
            :title="$t('Reduce existing images')"
            modal-size="sm:max-w-5xl"
            @close="showConfirmation = false"
        >
            <BaseAlertComponent
                type="warning"
                :message="$t('This cannot be undone: the original files are replaced by the reduced versions. Make a backup of the images first if you may need the originals later.')"
            />
            <p class="text-sm text-text mt-3">
                {{ $t('{0} images are checked. Images with a longest edge above {1} pixels are reduced, all others stay as they are. Thumbnails, article data and links do not change.', [state.remaining, state.max_dimension]) }}
            </p>

            <h4 class="text-sm font-semibold text-text mt-5">
                {{ $t('Comparison with your own images') }}
            </h4>
            <p class="text-xs text-text-subtle mt-1">
                {{ $t('Left the original, right the reduced version. The detail view shows a section enlarged to the size of the original, this is where the difference is largest.') }}
            </p>

            <div v-if="loadingSamples" class="mt-3 grid grid-cols-2 gap-3 animate-pulse">
                <div class="h-64 rounded bg-surface-muted" />
                <div class="h-64 rounded bg-surface-muted" />
            </div>
            <p v-else-if="samples.length === 0" class="text-xs text-text-subtle mt-3">
                {{ $t('No image above {0} pixels was found in a random sample. The run will probably change little.', [state.max_dimension]) }}
            </p>
            <div v-else class="mt-3 space-y-5">
                <div class="flex gap-2">
                    <BaseUIButton
                        :label="detailView ? 'Show whole image' : 'Show detail view'"
                        is-small
                        icon="IconZoomIn"
                        @click="detailView = !detailView"
                    />
                </div>
                <div v-for="(sample, index) in samples" :key="index" class="grid grid-cols-2 gap-3">
                    <div v-for="side in sides(sample)" :key="side.label">
                        <div
                            v-if="detailView"
                            class="h-72 w-full rounded border border-border-subtle bg-center bg-no-repeat"
                            :style="{ backgroundImage: `url('${side.url}')`, backgroundSize: `${sample.width}px ${sample.height}px` }"
                        />
                        <img
                            v-else
                            :src="side.url"
                            alt=""
                            class="h-72 w-full rounded border border-border-subtle object-contain bg-surface-muted"
                        >
                        <p class="text-xs text-text mt-1">
                            {{ $t(side.label) }}: {{ side.dimensions }}, {{ formatBytes(side.bytes) }}
                            <span v-if="side.saving" class="text-text-subtle">({{ side.saving }})</span>
                        </p>
                    </div>
                </div>
            </div>

            <template #footer>
                <BaseUIButton
                    label="Cancel"
                    is-cancel-button
                    hide-icon
                    :disabled="starting"
                    @click="showConfirmation = false"
                />
                <BaseUIButton
                    label="Reduce all images now"
                    variant="danger"
                    icon="IconPhotoDown"
                    :processing="starting"
                    @click="start"
                />
            </template>
        </ArtworkBaseModal>
    </div>
</template>

<script setup>
import {computed, onBeforeUnmount, onMounted, ref} from "vue";
import axios from "axios";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import BaseAlertComponent from "@/Components/Alerts/BaseAlertComponent.vue";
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
const showConfirmation = ref(false)
const loadingSamples = ref(false)
const samples = ref([])
const detailView = ref(false)
const starting = ref(false)
const cancelling = ref(false)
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

const sides = (sample) => {
    const scale = state.value.max_dimension / Math.max(sample.width, sample.height)
    const saved = Math.round((1 - sample.bytes_after / sample.bytes_before) * 100)
    return [
        {
            label: 'Original',
            url: sample.original_url,
            dimensions: `${sample.width} × ${sample.height}`,
            bytes: sample.bytes_before,
            saving: null,
        },
        {
            label: 'Reduced version',
            url: sample.preview,
            dimensions: `${Math.round(sample.width * scale)} × ${Math.round(sample.height * scale)}`,
            bytes: sample.bytes_after,
            saving: `−${saved} %`,
        },
    ]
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

const startPolling = () => {
    stopPolling()
    pollTimer = setInterval(refresh, POLL_INTERVAL_MS)
}

const openConfirmation = async () => {
    showConfirmation.value = true
    detailView.value = false
    loadingSamples.value = true
    samples.value = []
    try {
        const response = await axios.get(route('inventory-management.settings.general.article-image-optimization.preview'))
        samples.value = response.data.samples ?? []
    } catch (error) {
        samples.value = []
    } finally {
        loadingSamples.value = false
    }
}

const start = async () => {
    starting.value = true
    try {
        const response = await axios.post(route('inventory-management.settings.general.article-image-optimization.start'))
        state.value = response.data
    } catch (error) {
        if (error.response?.status === 409) {
            state.value = error.response.data
        }
    } finally {
        starting.value = false
        showConfirmation.value = false
    }
    if (isRunning.value) {
        startPolling()
    }
}

const cancel = async () => {
    cancelling.value = true
    try {
        const response = await axios.delete(route('inventory-management.settings.general.article-image-optimization.cancel'))
        state.value = response.data
    } finally {
        cancelling.value = false
    }
    stopPolling()
}

onMounted(() => {
    if (isRunning.value) {
        startPolling()
    }
})

onBeforeUnmount(stopPolling)
</script>
