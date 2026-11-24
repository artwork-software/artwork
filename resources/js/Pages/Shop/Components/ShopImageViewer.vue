<template>
    <Teleport to="body">
        <div
            ref="dialog"
            class="fixed inset-0 z-50 flex flex-col bg-black/95"
            role="dialog"
            aria-modal="true"
            :aria-label="$t('Enlarged image {number} of {total}', { number: index + 1, total: images.length })"
            tabindex="-1"
            @keydown.esc="close"
            @keydown.left="step(-1)"
            @keydown.right="step(1)"
            @keydown.tab="trapFocus"
            @touchstart.passive="onTouchStart"
            @touchend.passive="onTouchEnd"
        >
            <div class="flex items-center justify-between p-3 text-white">
                <span class="text-sm tabular-nums">
                    {{ index + 1 }} / {{ images.length }}
                    <template v-if="captions[index]"> · {{ captions[index] }}</template>
                </span>
                <button
                    type="button"
                    class="inline-flex size-11 items-center justify-center rounded-full hover:bg-white/15"
                    :aria-label="$t('Close')"
                    @click="close"
                >
                    <IconX class="size-6" stroke-width="1.5" aria-hidden="true" />
                </button>
            </div>
            <div class="relative flex min-h-0 grow items-center justify-center px-2 pb-4" @click.self="close">
                <img :src="'/storage/' + images[index].image" :alt="captions[index] ? alt + ', ' + captions[index] : alt" class="max-h-full max-w-full object-contain" />
                <template v-if="images.length > 1">
                    <button
                        type="button"
                        class="absolute left-2 top-1/2 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-white hover:bg-black/70"
                        :aria-label="$t('Previous image')"
                        @click="step(-1)"
                    >
                        <IconChevronLeft class="size-6" stroke-width="1.5" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        class="absolute right-2 top-1/2 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-white hover:bg-black/70"
                        :aria-label="$t('Next image')"
                        @click="step(1)"
                    >
                        <IconChevronRight class="size-6" stroke-width="1.5" aria-hidden="true" />
                    </button>
                </template>
            </div>
        </div>
    </Teleport>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { IconChevronLeft, IconChevronRight, IconX } from '@tabler/icons-vue'

defineOptions({ name: 'ShopImageViewer' })

const props = defineProps({
    images: { type: Array, required: true },
    index: { type: Number, required: true },
    alt: { type: String, default: '' },
    /** Beschriftung je Bild (Ansicht), gleiche Reihenfolge wie images; leer = keine */
    captions: { type: Array, default: () => [] },
})

const emit = defineEmits(['close', 'update:index'])

const dialog = ref(null)
let touchStartX = null
let previouslyFocused = null

const step = (direction) => {
    if (props.images.length > 1) {
        emit('update:index', (props.index + direction + props.images.length) % props.images.length)
    }
}

// Nur Wischen mit einem Finger blättert; zwei Finger sind die Zoom-Geste des Browsers
const onTouchStart = (event) => {
    touchStartX = event.touches.length === 1 ? event.changedTouches[0].clientX : null
}
const onTouchEnd = (event) => {
    if (touchStartX === null || event.touches.length > 0) {
        touchStartX = null
        return
    }
    const distance = event.changedTouches[0].clientX - touchStartX
    touchStartX = null
    if (Math.abs(distance) > 50) {
        step(distance < 0 ? 1 : -1)
    }
}

// Tab bleibt innerhalb der Vergrößerung, solange sie offen ist
const trapFocus = (event) => {
    const focusable = [...dialog.value.querySelectorAll('button')]
    if (!focusable.length) {
        return
    }
    const first = focusable[0]
    const last = focusable[focusable.length - 1]
    if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog.value)) {
        event.preventDefault()
        last.focus()
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
    }
}

// Die Zurück-Taste des Telefons schließt die Vergrößerung, statt die Artikelseite zu verlassen
let closedByHistory = false
const onPopState = () => {
    closedByHistory = true
    emit('close')
}
const close = () => {
    if (window.history.state?.shopImageViewer) {
        window.history.back()
    } else {
        emit('close')
    }
}

onMounted(() => {
    previouslyFocused = document.activeElement
    document.body.style.overflow = 'hidden'
    dialog.value?.focus()
    window.history.pushState({ ...(window.history.state ?? {}), shopImageViewer: true }, '')
    window.addEventListener('popstate', onPopState)
})

onBeforeUnmount(() => {
    window.removeEventListener('popstate', onPopState)
    document.body.style.overflow = ''
    previouslyFocused?.focus?.()
    // auf anderem Weg geschlossen (z. B. Seitenwechsel): den eigenen Verlaufseintrag nicht zurücklassen
    if (!closedByHistory && window.history.state?.shopImageViewer) {
        window.history.back()
    }
})
</script>
