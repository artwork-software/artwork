<template>
        <div
            ref="dialog"
            class="fixed inset-0 z-50 flex flex-col bg-black text-white"
            role="dialog"
            aria-modal="true"
            :aria-label="$t('Scan code')"
            tabindex="-1"
            @keydown.esc="$emit('close')"
        >
            <!-- Bewusst kein Teleport: die Markenfarben des Shops hängen als CSS-Variablen an der Seitenwurzel -->
            <div class="flex items-center justify-between gap-3 p-3">
                <p class="text-sm">
                    {{ $t('Scan code') }}
                    <span v-if="count > 0" class="ml-2 text-white/70">· {{ $t('Cart, {count} articles', { count }) }}</span>
                </p>
                <button
                    type="button"
                    class="inline-flex size-11 items-center justify-center rounded-full hover:bg-white/15"
                    :aria-label="$t('Close')"
                    @click="$emit('close')"
                >
                    <IconX class="size-6" stroke-width="1.5" aria-hidden="true" />
                </button>
            </div>

            <div class="relative min-h-0 grow overflow-hidden">
                <video ref="videoElement" class="size-full object-cover" autoplay muted playsinline></video>
                <!-- Zielrahmen: zeigt, wohin der Code gehalten wird -->
                <div v-if="state === 'scanning'" class="pointer-events-none absolute inset-0 flex items-center justify-center" aria-hidden="true">
                    <div class="size-56 rounded-2xl border-2 border-white/80 shadow-[0_0_0_100vmax_rgb(0_0_0_/_0.35)]"></div>
                </div>
                <div v-if="stateMessage" class="absolute inset-0 flex items-center justify-center bg-black/70 px-6 text-center text-sm">
                    {{ stateMessage }}
                </div>
            </div>

            <!-- Nach dem Scan öffnet sich direkt die Artikelseite; hier stehen nur Hinweise und Fehler -->
            <div class="rounded-t-2xl bg-surface p-4 text-text" aria-live="polite">
                <template v-if="errorMessage">
                    <p class="text-sm text-danger" role="alert">{{ errorMessage }}</p>
                    <button ref="retryButton" type="button" class="shop-button shop-button-secondary mt-3 w-full" @click="resume">{{ $t('Scan again') }}</button>
                </template>
                <p v-else-if="state === 'scanning' || resolving" class="text-center text-sm text-text-muted">
                    {{ resolving ? $t('Looking up the article …') : $t('Hold the code on the label in front of the camera.') }}
                </p>
                <Link v-if="count > 0 && !resolving" :href="route('shop.cart')" class="shop-button shop-button-primary mt-3 w-full" @click="$emit('close')">
                    {{ $t('Go to cart') }} ({{ count }})
                </Link>
            </div>
        </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import axios from 'axios'
import { IconX } from '@tabler/icons-vue'
import { useShopCart } from '../Composables/useShopCart.js'
import { rememberScannedPiece, shouldIgnoreScan } from '../Composables/shopScan.js'
import { useTranslation } from '@/Composeables/Translation.js'

defineOptions({ name: 'ShopScanModal' })

const props = defineProps({
    /** eingeschaltete Kennungsverfahren, z. B. ['data_matrix'] */
    types: { type: Array, default: () => ['data_matrix'] },
})

const emit = defineEmits(['close'])
const $t = useTranslation()
const { count, cart } = useShopCart()

const dialog = ref(null)
const videoElement = ref(null)
const retryButton = ref(null)
// starting | scanning | paused | denied | unavailable
const state = ref('starting')
const resolving = ref(false)
const errorMessage = ref('')

let stream = null
let frameRequest = null
let stopped = false
let detector = null
let lastScan = { value: '', at: 0 }

const stateMessage = computed(() => ({
    starting: $t('Starting camera …'),
    denied: $t('Camera access was denied. Allow the camera for this page in your browser settings.'),
    unavailable: $t('No camera is available on this device.'),
}[state.value] ?? ''))

const resolve = async (content) => {
    state.value = 'paused'
    resolving.value = true
    errorMessage.value = ''
    try {
        const { data } = await axios.post(route('shop.scan'), { content })
        // der Code hängt an einem bestimmten Stück: die Artikelseite legt genau dieses in den Warenkorb
        rememberScannedPiece(data.article.id, data.piece)
        // direkt zur Artikelseite: dort stehen Verfügbarkeit, Kalender, Preis, Bilder und Maße
        router.visit(route('shop.articles.show', {
            article: data.article.id,
            ...(cart.value.start_date
                ? { start_date: cart.value.start_date, end_date: cart.value.end_date || cart.value.start_date }
                : {}),
        }), { onFinish: () => emit('close') })
    } catch (error) {
        resolving.value = false
        errorMessage.value = error?.response?.status === 404
            ? $t('No article of the shop belongs to this code.')
            : (error?.response?.status === 429
                ? $t('Too many requests were sent from your connection. Please try again later.')
                : $t('The code could not be looked up. Please check your connection.'))
        await nextTick()
        retryButton.value?.focus()
    }
}

const scanLoop = async () => {
    if (stopped) {
        return
    }
    if (state.value === 'scanning') {
        try {
            const video = videoElement.value
            if (video && video.readyState >= 2) {
                const [code] = await detector.detect(video)
                const now = Date.now()
                if (code?.rawValue && state.value === 'scanning' && !shouldIgnoreScan(lastScan, code.rawValue, now)) {
                    lastScan = { value: code.rawValue, at: now }
                    await resolve(code.rawValue)
                }
            }
        } catch (error) {
            // Einzelne Bilder dürfen fehlschlagen, der nächste Durchlauf versucht es erneut
        }
    }
    frameRequest = requestAnimationFrame(scanLoop)
}

const resume = () => {
    errorMessage.value = ''
    // derselbe Code liegt meist noch vor der Kamera: kurz nicht erneut lesen
    lastScan = { ...lastScan, at: Date.now() }
    state.value = 'scanning'
}

const stop = () => {
    stopped = true
    if (frameRequest) {
        cancelAnimationFrame(frameRequest)
    }
    stream?.getTracks().forEach((track) => track.stop())
    stream = null
}

onMounted(async () => {
    document.body.style.overflow = 'hidden'
    dialog.value?.focus()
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
    const { createBarcodeDetector } = await import('@/Pages/Inventory/Identifiers/barcodeScanner.js')
    detector = createBarcodeDetector(props.types)
    state.value = 'scanning'
    scanLoop()
})

onBeforeUnmount(() => {
    document.body.style.overflow = ''
    stop()
})
</script>
