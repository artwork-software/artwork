<template>
    <!-- Kleine Auswahl in Segmenten, wie die Spaltenzahl im Layout-Fenster -->
    <div>
        <span class="mb-1 block font-lexend text-xs font-medium text-text">{{ $t(label) }}</span>
        <div class="inline-flex flex-wrap gap-[2px] rounded-[8px] bg-border-subtle p-[3px]" role="radiogroup" :aria-label="$t(label)">
            <button
                v-for="option in options"
                :key="option.value"
                type="button"
                role="radio"
                class="inline-flex h-[26px] items-center justify-center rounded-[6px] px-2.5 text-[12px] font-semibold transition"
                :class="modelValue === option.value ? 'bg-surface text-text shadow-raised' : 'text-text-muted hover:bg-white/60'"
                :aria-checked="modelValue === option.value"
                @click="emits('update:modelValue', option.value)"
            >
                {{ $t(option.label) }}
            </button>
        </div>
    </div>
</template>

<script setup>
defineProps({
    modelValue: {type: String, required: true},
    label: {type: String, required: true},
    options: {type: Array, required: true},
})

const emits = defineEmits(['update:modelValue'])
</script>
