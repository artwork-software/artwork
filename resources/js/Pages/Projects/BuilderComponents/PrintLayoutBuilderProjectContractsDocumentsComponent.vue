<template>
    <div>
        <div class="pl-label">{{ $t('Contracts') }}</div>
        <ul v-if="contracts.length > 0" class="pl-list">
            <li v-for="contract in contracts" :key="contract.id">
                <span class="pl-strong">{{ contract.name || '–' }}</span>
                <span v-if="contract.contract_type" class="pl-muted"> · {{ contract.contract_type.name }}</span>
            </li>
        </ul>
        <div v-else class="pl-empty">{{ $t('No entries') }}</div>
    </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
    project: {
        type: Object,
        required: true,
    },
    component: {
        type: Object,
        required: true,
    },
})

const contracts = computed(() => props.project.contracts_documents || [])
</script>

<style scoped>
</style>
