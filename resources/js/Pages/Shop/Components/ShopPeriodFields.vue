<template>
    <div>
        <div class="grid grid-cols-2 gap-3">
            <BaseInput
                :id="idPrefix + '-start'"
                :key="'start-' + renderKey"
                :model-value="startDate"
                type="date"
                :min="today"
                :required="required"
                :label="$t('From')"
                without-translation
                :input-classes="SHOP_INPUT_CLASSES"
                :error="startError"
                @update:model-value="update($event, endDate)"
            />
            <BaseInput
                :id="idPrefix + '-end'"
                :key="'end-' + renderKey"
                :model-value="endDate"
                type="date"
                :min="startDate || today"
                :required="required"
                :label="$t('To')"
                without-translation
                :input-classes="SHOP_INPUT_CLASSES"
                :error="endError"
                @update:model-value="update(startDate, $event)"
            />
        </div>
        <button
            v-if="clearable && startDate"
            type="button"
            class="shop-link mt-1 inline-flex min-h-10 items-center text-sm sm:min-h-0 sm:text-xs"
            @click="$emit('change', { start_date: '', end_date: '' })"
        >
            {{ $t('Remove period') }}
        </button>
    </div>
</template>

<script setup>
import { ref } from 'vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import { SHOP_INPUT_CLASSES, localToday } from '../Composables/shopUi.js'

defineOptions({ name: 'ShopPeriodFields' })

const props = defineProps({
    idPrefix: { type: String, required: true },
    startDate: { type: String, default: '' },
    endDate: { type: String, default: '' },
    required: { type: Boolean, default: false },
    clearable: { type: Boolean, default: false },
    startError: { type: String, default: '' },
    endError: { type: String, default: '' },
})

const emit = defineEmits(['change'])
const today = localToday()
const renderKey = ref(0)

// Ein Zeitraum ist immer vollständig: fehlt das Ende oder liegt es vor dem Beginn, gilt der Beginn auch als Ende
const update = (start, end) => {
    const startDate = start || ''
    let endDate = end || ''
    if (!startDate) {
        endDate = ''
    } else if (!endDate || endDate < startDate) {
        endDate = startDate
    }
    if (startDate !== props.startDate || endDate !== props.endDate) {
        emit('change', { start_date: startDate, end_date: endDate })
    }
    // Wurde die Eingabe korrigiert (Ende vor Beginn), zeigt das Feld sonst weiter das getippte Datum:
    // neu zeichnen, damit sichtbar ist, was gilt
    if (startDate !== (start || '') || endDate !== (end || '')) {
        renderKey.value++
    }
}
</script>
