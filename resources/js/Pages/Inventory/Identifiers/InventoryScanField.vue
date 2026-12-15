<template>
    <div v-if="scanningEnabled" class="flex items-end gap-x-1.5">
        <div :class="widthClass" @keydown.enter.prevent="submitTyped">
            <!-- Auf dem dunklen Band trägt das Feld ein eigenes helles Label wie die Nachbarfelder -->
            <label
                v-if="showLabel && onBand"
                :for="id"
                class="mb-1 block font-lexend font-medium text-xs text-text-inverse-muted"
            >
                {{ $t('Scan code') }}
            </label>
            <BaseInput
                :id="id"
                ref="inputRef"
                v-model="typed"
                :label="$t('Scan code')"
                :show-label="showLabel && !onBand"
                :placeholder="$t('Scan or type code')"
                :is-small="isSmall"
                without-translation
                :show-loading="resolving"
                :input-classes="onBand ? BAND_INPUT_CLASSES : ''"
                autocomplete="off"
            />
        </div>
        <button
            type="button"
            :class="cameraButtonClasses"
            :aria-label="$t('Scan with camera')"
            v-tooltip.bottom="{ value: $t('Scan with camera'), class: 'aw-tooltip', appendTo: 'body' }"
            @click="showCamera = true"
        >
            <IconScan class="size-5" stroke-width="1.5" aria-hidden="true" />
        </button>

        <InventoryCameraScanModal
            v-if="showCamera"
            :types="enabledTypes"
            @close="showCamera = false"
            @scanned="onCameraScan"
        />
    </div>
</template>

<script setup>
import { computed, defineAsyncComponent, ref } from 'vue'
import { IconScan } from '@tabler/icons-vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import { showAppToast, failedRequestMessage } from '@/Helper/appToast'
import { useTranslation } from '@/Composeables/Translation.js'
import { useInventoryIdentifiers } from './useInventoryIdentifiers.js'

defineOptions({ name: 'InventoryScanField' })

const InventoryCameraScanModal = defineAsyncComponent(() => import('./InventoryCameraScanModal.vue'))

const props = defineProps({
    id: { type: String, default: 'inventoryScanField' },
    showLabel: { type: Boolean, default: true },
    isSmall: { type: Boolean, default: false },
    /** helle Darstellung auf dem dunklen Funktionsband */
    onBand: { type: Boolean, default: false },
    widthClass: { type: String, default: 'w-48' },
    /** true: der Aufrufer löst den Inhalt selbst auf (z. B. beim Übernehmen eines fremden Codes) */
    raw: { type: Boolean, default: false },
})

const emit = defineEmits(['resolved', 'raw'])
const $t = useTranslation()
const { enabledTypes, scanningEnabled, resolveScan } = useInventoryIdentifiers()

const BAND_INPUT_CLASSES = 'bg-white/10! border-white/16! text-text-inverse! placeholder:text-text-inverse-muted!'

const typed = ref('')
const resolving = ref(false)
const showCamera = ref(false)
const inputRef = ref(null)

const cameraButtonClasses = computed(() => [
    'inline-flex items-center justify-center rounded-md transition-colors duration-150 motion-reduce:transition-none',
    props.isSmall ? 'size-7' : 'size-8',
    props.onBand
        ? 'bg-white/10 text-text-inverse hover:bg-white/16'
        : 'border border-border bg-surface text-text hover:bg-surface-sunken',
])

const handle = async (content) => {
    const value = String(content ?? '').trim()
    if (!value || resolving.value) {
        return
    }
    if (props.raw) {
        emit('raw', value)
        return
    }
    resolving.value = true
    try {
        const resolved = await resolveScan(value)
        if (!resolved) {
            showAppToast('error', $t('No article found for this code.'))
            return
        }
        emit('resolved', resolved)
    } catch (error) {
        showAppToast('error', failedRequestMessage(error, 'The code could not be read.'))
    } finally {
        resolving.value = false
    }
}

const submitTyped = async () => {
    const value = typed.value
    typed.value = ''
    await handle(value)
}

const onCameraScan = async (content) => {
    showCamera.value = false
    await handle(content)
}

defineExpose({
    focus: () => inputRef.value?.focus?.(),
    openCamera: () => { showCamera.value = true },
})
</script>
