<template>
    <ArtworkBaseModal
        :title="$t('Signature of the borrower')"
        :description="$t('The borrower signs on the screen. The signature is printed on the borrowing slip.')"
        modal-size="sm:max-w-2xl"
        @close="$emit('close')"
    >
        <BaseInput
            id="signature-name"
            v-model="name"
            :label="$t('Name of the person signing')"
            without-translation
            required
        />

        <div class="mt-4">
            <div class="mb-1 flex items-center justify-between">
                <span class="font-lexend text-xs font-medium text-text-muted">{{ $t('Sign here with finger or pen') }}</span>
                <button type="button" class="text-xs text-accent-600 underline disabled:opacity-50" :disabled="!hasInk" @click="clear">{{ $t('Clear') }}</button>
            </div>
            <!-- touch-action none: die Seite soll beim Unterschreiben nicht scrollen -->
            <canvas
                ref="canvas"
                class="h-52 w-full touch-none rounded-lg border-2 border-dashed border-border bg-white"
                :aria-label="$t('Signature field')"
                @pointerdown="start"
                @pointermove="move"
                @pointerup="end"
                @pointerleave="end"
                @pointercancel="end"
            ></canvas>
        </div>
        <p class="mt-2 text-xs text-text-muted">
            {{ $t('This is a simple electronic signature without certificate. It documents the handover; it does not replace a signature where the law demands the written form.') }}
        </p>
        <p v-if="error" class="mt-2 text-sm text-danger" role="alert">{{ error }}</p>

        <template #footer>
            <BaseUIButton is-cancel-button hide-icon label="Cancel" use-translation :disabled="busy" @click="$emit('close')" />
            <BaseUIButton
                type="button"
                variant="primary"
                icon="IconSignature"
                label="Save signature"
                use-translation
                :processing="busy"
                :disabled="busy || !hasInk || !name.trim()"
                @click="save"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import { failedRequestMessage } from '@/Helper/appToast'

defineOptions({ name: 'SignatureModal' })

const props = defineProps({
    issue: { type: Object, required: true },
})
const emit = defineEmits(['close'])

const canvas = ref(null)
const name = ref(props.issue.signed_name || props.issue.external_name || '')
const hasInk = ref(false)
const busy = ref(false)
const error = ref('')
let context = null
let drawing = false

// Zeichenfläche in Gerätepixeln anlegen, sonst wirkt die Linie auf dem Tablet unscharf
const prepare = () => {
    const element = canvas.value
    if (!element) {
        return
    }
    const ratio = Math.min(window.devicePixelRatio || 1, 2)
    const { width, height } = element.getBoundingClientRect()
    element.width = Math.round(width * ratio)
    element.height = Math.round(height * ratio)
    context = element.getContext('2d')
    context.scale(ratio, ratio)
    context.lineWidth = 2.2
    context.lineCap = 'round'
    context.lineJoin = 'round'
    context.strokeStyle = '#1C1F24'
    hasInk.value = false
}

const point = (event) => {
    const rect = canvas.value.getBoundingClientRect()
    return [event.clientX - rect.left, event.clientY - rect.top]
}
const start = (event) => {
    drawing = true
    canvas.value.setPointerCapture?.(event.pointerId)
    const [x, y] = point(event)
    context.beginPath()
    context.moveTo(x, y)
}
const move = (event) => {
    if (!drawing) {
        return
    }
    const [x, y] = point(event)
    context.lineTo(x, y)
    context.stroke()
    hasInk.value = true
}
const end = () => { drawing = false }
const clear = () => prepare()

const save = async () => {
    busy.value = true
    error.value = ''
    try {
        await axios.post(route('extern-issue-of-material.signature', props.issue.id), {
            signed_name: name.value.trim(),
            signature: canvas.value.toDataURL('image/png'),
        }, { skipErrorToast: true })
        router.reload()
        emit('close')
    } catch (requestError) {
        error.value = failedRequestMessage(requestError)
    } finally {
        busy.value = false
    }
}

// Das Fenster blendet seinen Inhalt erst nach dem Einhängen ein: die Zeichenfläche gibt es dann noch nicht
watch(canvas, (element) => {
    if (element) {
        prepare()
    }
}, { flush: 'post' })

onMounted(() => {
    prepare()
    window.addEventListener('resize', prepare)
})
onBeforeUnmount(() => window.removeEventListener('resize', prepare))
</script>
