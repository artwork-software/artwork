<template>
    <ArtworkBaseModal
        :title="$t('Scan code')"
        :description="$t('Hold the code in front of the camera.')"
        modal-size="sm:max-w-lg"
        z-index="200"
        @close="$emit('close')"
    >
        <div class="relative overflow-hidden rounded-lg bg-black aspect-[4/3]">
            <video ref="videoElement" class="size-full object-cover" autoplay muted playsinline></video>
            <div
                v-if="state !== 'scanning'"
                class="absolute inset-0 flex items-center justify-center px-6 text-center text-sm text-white"
            >
                {{ stateMessage }}
            </div>
        </div>
        <p class="mt-3 text-xs text-text-subtle">
            {{ $t('A hand scanner works without the camera: click into the scan field and scan.') }}
        </p>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import { useTranslation } from '@/Composeables/Translation.js'

defineOptions({ name: 'InventoryCameraScanModal' })

const props = defineProps({
    types: { type: Array, default: () => ['data_matrix'] },
})

const emit = defineEmits(['close', 'scanned'])
const $t = useTranslation()

const videoElement = ref(null)
// starting | scanning | denied | unavailable
const state = ref('starting')
let stream = null
let frameRequest = null
let stopped = false

const stateMessage = computed(() => ({
    starting: $t('Starting camera …'),
    denied: $t('Camera access was denied. Allow the camera for this page in your browser settings.'),
    unavailable: $t('No camera is available on this device.'),
}[state.value] ?? ''))

const stop = () => {
    stopped = true
    if (frameRequest) {
        cancelAnimationFrame(frameRequest)
    }
    stream?.getTracks().forEach((track) => track.stop())
    stream = null
}

const scanLoop = async (detector) => {
    if (stopped) {
        return
    }
    try {
        const video = videoElement.value
        if (video && video.readyState >= 2) {
            const [code] = await detector.detect(video)
            if (code?.rawValue) {
                stop()
                emit('scanned', code.rawValue)
                return
            }
        }
    } catch (error) {
        // Einzelne Bilder dürfen fehlschlagen, der nächste Durchlauf versucht es erneut
    }
    frameRequest = requestAnimationFrame(() => scanLoop(detector))
}

onMounted(async () => {
    if (!navigator.mediaDevices?.getUserMedia) {
        state.value = 'unavailable'
        return
    }
    try {
        stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' } },
            audio: false,
        })
    } catch (error) {
        state.value = error?.name === 'NotAllowedError' ? 'denied' : 'unavailable'
        return
    }
    if (stopped) {
        stream.getTracks().forEach((track) => track.stop())
        return
    }
    videoElement.value.srcObject = stream
    const { createBarcodeDetector } = await import('./barcodeScanner.js')
    state.value = 'scanning'
    scanLoop(createBarcodeDetector(props.types))
})

onBeforeUnmount(stop)
</script>
