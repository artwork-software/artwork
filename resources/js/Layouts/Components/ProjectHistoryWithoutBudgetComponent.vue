<template>
    <ArtworkBaseModal
        title="Project process"
        description="Here you can see what was changed by whom and when."
        modal-size="sm:max-w-3xl"
        @close="emit('closed', false)"
    >
        <HistoryTimeline :groups="groups" missing-changer-label="deleted User"/>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed } from 'vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import HistoryTimeline from '@/Layouts/Components/HistoryTimeline.vue'
import { groupLegacyHistory } from '@/Layouts/Components/projectHistoryRows.js'

defineOptions({ name: 'ProjectHistoryWithoutBudgetComponent' })

const props = defineProps({
    project_history: { type: [Array, Object], default: () => [] },
})

const emit = defineEmits(['closed'])

// Einträge ohne Änderungsdetails überspringt groupLegacyHistory
const groups = computed(() => groupLegacyHistory(
    Object.values(props.project_history ?? []).filter(h => ['project', 'public_changes'].includes(h?.changes?.[0]?.type)))
)
</script>
