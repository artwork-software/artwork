<template>
    <ArtworkBaseModal title="Remove person from team" modal-size="sm:max-w-lg" @close="$emit('close')">
        <p class="text-sm text-text">
            {{ $t('{name} loses the following when leaving the team {team}. Everything the person has individually or through another team stays.', { name: userName, team: teamName }) }}
        </p>
        <div class="mt-4 space-y-4">
            <div v-if="impact.permissions?.length">
                <h4 class="text-[11px] font-semibold uppercase tracking-wide text-text-subtle">{{ $t('Permissions') }}</h4>
                <ul class="mt-1 flex flex-wrap gap-1.5">
                    <li v-for="name in impact.permissions" :key="name" class="rounded-md bg-danger-surface px-2 py-0.5 text-xs text-danger">
                        − {{ $t(titles[name] ?? name) }}
                    </li>
                </ul>
            </div>
            <div v-if="impact.components?.length">
                <h4 class="text-[11px] font-semibold uppercase tracking-wide text-text-subtle">{{ $t('Components') }}</h4>
                <ul class="mt-1 flex flex-wrap gap-1.5">
                    <li v-for="component in impact.components" :key="component.id" class="rounded-md bg-danger-surface px-2 py-0.5 text-xs text-danger">
                        − {{ component.name }} ({{ component.access === 'edit' ? $t('View and edit') : $t('View only') }})
                    </li>
                </ul>
            </div>
            <div v-if="impact.project_tabs?.length">
                <h4 class="text-[11px] font-semibold uppercase tracking-wide text-text-subtle">{{ $t('Project tabs') }}</h4>
                <ul class="mt-1 flex flex-wrap gap-1.5">
                    <li v-for="tab in impact.project_tabs" :key="tab.id" class="rounded-md bg-danger-surface px-2 py-0.5 text-xs text-danger">
                        − {{ tab.name }} ({{ tab.access === 'edit' ? $t('May edit the whole tab') : $t('View only') }})
                    </li>
                </ul>
            </div>
            <div v-if="impact.rooms?.length">
                <h4 class="text-[11px] font-semibold uppercase tracking-wide text-text-subtle">{{ $t('Rooms') }}</h4>
                <ul class="mt-1 flex flex-wrap gap-1.5">
                    <li v-for="room in impact.rooms" :key="room.id" class="rounded-md bg-danger-surface px-2 py-0.5 text-xs text-danger">
                        − {{ room.name }} ({{ room.is_admin ? $t('Room administration') : $t('May request') }})
                    </li>
                </ul>
            </div>
        </div>
        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon @click="$emit('close')" />
            <BaseUIButton label="Remove person from team" variant="danger" icon="IconTrash" @click="$emit('confirm')" />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
/**
 * Rückfrage vor dem Entfernen aus einem Team: nennt die Rechte und Zugriffe, die die Person nur über dieses
 * Team hat und damit verliert.
 */
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'

defineProps({
    userName: { type: String, required: true },
    teamName: { type: String, required: true },
    /** { permissions: string[], components: [], project_tabs: [], rooms: [] } */
    impact: { type: Object, required: true },
    /** Rechtename => Titel aus dem Rechtekatalog */
    titles: { type: Object, default: () => ({}) },
})
defineEmits(['close', 'confirm'])
</script>
