<template>
    <div>
        <div class="flex items-end gap-2">
            <!-- Farbwähler des Browsers; das Textfeld daneben erlaubt die genaue Eingabe des Farbcodes -->
            <input
                :id="id + '-picker'"
                type="color"
                class="h-8 w-10 shrink-0 cursor-pointer rounded-md border border-border bg-surface p-0.5"
                :value="pickerValue"
                :aria-label="label"
                @change="commit($event.target.value)"
            />
            <BaseInput
                :id="id"
                :model-value="modelValue"
                :label="label"
                without-translation
                placeholder="#222831"
                :error="error"
                @update:model-value="$emit('update:modelValue', $event)"
                @change="$emit('change')"
            />
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'

defineOptions({ name: 'ShopColorInput' })

const props = defineProps({
    id: { type: String, required: true },
    /** sechsstelliger Hex-Farbcode, z. B. #1F3A5F */
    modelValue: { type: String, default: '' },
    label: { type: String, default: '' },
    error: { type: String, default: '' },
})

const emit = defineEmits(['update:modelValue', 'change'])

const pickerValue = computed(() => (/^#[0-9a-fA-F]{6}$/.test(props.modelValue) ? props.modelValue : '#000000'))

const commit = (value) => {
    emit('update:modelValue', value.toUpperCase())
    emit('change')
}
</script>
