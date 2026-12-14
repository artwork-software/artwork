<template>
    <BaseCombobox
        :model-value="modelValue ? modelValue : NO_CONTRACT_STATUS"
        :items="options"
        option-key="value"
        option-label="label"
        :label="$t(label)"
        :placeholder="$t('No status')"
        @update:model-value="$emit('update:modelValue', contractStatusFromOption($event))"
    />
</template>

<script setup>
import {computed, onMounted, ref} from 'vue'
import axios from 'axios'
import {useI18n} from 'vue-i18n'
import BaseCombobox from '@/Artwork/Inputs/BaseCombobox.vue'
import {
    NO_CONTRACT_STATUS,
    contractStatusFromOption,
    contractStatusOptions,
} from '@/Helper/contractStatusOptions.js'

/**
 * Status eines Vertrags oder einer Dokumentenanfrage als Auswahl. Die Werte kommen aus den
 * Projekt-Stammdaten; gespeichert wird der Name als Text.
 */
const props = defineProps({
    modelValue: {type: String, default: ''},
    label: {type: String, default: 'Contract status'},
})

defineEmits(['update:modelValue'])

const {t} = useI18n()
const statuses = ref([])

onMounted(async () => {
    try {
        statuses.value = (await axios.get(route('contract_statuses.index'))).data ?? []
    } catch (e) {
        // Ohne Liste bleibt der gespeicherte Wert wählbar
        statuses.value = []
    }
})

const options = computed(() => contractStatusOptions(statuses.value, props.modelValue, t('No status')))
</script>
