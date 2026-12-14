<template>
    <ProjectSettingsHeader
        title="Project master data"
        description="Maintain the lists that can be assigned to projects and contracts: genres, categories, sectors, statuses, contract types, company types and currencies."
    >
        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.project.general"
            title="How does this area work?"
            :paragraphs="[
                'This tab holds the master data you can assign to projects: genres, categories, sectors, statuses, contract types, company types and currencies.',
                'Every list is sorted by name. Each entry shows how many projects or contracts use it.',
                'Deleted entries are moved to the trash. Which fields the project creation dialog asks for is set on the tab “Project creation”.',
            ]"
        />

        <div class="space-y-4 pb-8">
            <MasterDataListCard
                v-for="list in MASTER_DATA_LISTS"
                :key="list.key"
                :list="list"
                :items="$props[list.prop] ?? []"
                :can-edit="canEdit"
            >
                <template v-if="list.planningFlag" #intro>
                    <SettingsGuideBanner
                        class="mb-4"
                        variant="inline"
                        storage-key="settings-guide.project.general.states"
                        title="Statuses that count as “in planning”"
                        :paragraphs="[
                            'If a project has a status where “Project counts as in planning” is enabled, the switch for planned events is preselected when events are entered in the project. Events are only created as planned while that switch is on.',
                        ]"
                    />
                </template>
            </MasterDataListCard>
        </div>
    </ProjectSettingsHeader>
</template>

<script setup>
import {computed} from 'vue'
import {usePage} from '@inertiajs/vue3'
import ProjectSettingsHeader from '@/Pages/Settings/Components/ProjectSettingsHeader.vue'
import MasterDataListCard from '@/Pages/Settings/ProjectSettingComponents/MasterDataListCard.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import {usePermission} from '@/Composeables/Permission.js'
import {MASTER_DATA_LISTS} from '@/Pages/Settings/ProjectSettingComponents/masterDataLists.js'

/**
 * Projekt-Einstellungen, Reiter „Stammdaten“: je Liste eine Karte. Die Einträge kommen mit
 * `usage_count` (Zahl der Projekte bzw. Verträge, die den Eintrag verwenden).
 */
defineOptions({name: 'ProjectSettings'})

defineProps({
    genres: {type: Array, default: () => []},
    categories: {type: Array, default: () => []},
    sectors: {type: Array, default: () => []},
    states: {type: Array, default: () => []},
    contractStatuses: {type: Array, default: () => []},
    contractTypes: {type: Array, default: () => []},
    companyTypes: {type: Array, default: () => []},
    currencies: {type: Array, default: () => []},
})

const {can, hasAdminRole} = usePermission(usePage().props)
const canEdit = computed(() => hasAdminRole() || can('change project settings'))
</script>
