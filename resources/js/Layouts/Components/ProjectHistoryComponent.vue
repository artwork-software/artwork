<template>
    <ArtworkBaseModal
        title="Project process"
        description="Here you can see what was changed by whom and when."
        modal-size="sm:max-w-3xl"
        @close="emit('closed', false)"
    >
        <BaseTabs
            v-if="historyTabs.length > 1"
            :tabs="historyTabs"
            navigation-mode="buttons"
            class="mt-0!"
            @tab-click="(tab) => changeTab(tab.id)"
        />

        <div v-if="current.loading && current.groups.length === 0" class="space-y-2" aria-busy="true">
            <div v-for="placeholder in 5" :key="placeholder" class="flex items-center gap-x-3 px-1 py-2">
                <div class="size-7 shrink-0 animate-pulse rounded-full bg-surface-sunken motion-reduce:animate-none"/>
                <div class="h-4 flex-1 animate-pulse rounded bg-surface-sunken motion-reduce:animate-none"/>
                <div class="h-4 w-10 animate-pulse rounded bg-surface-sunken motion-reduce:animate-none"/>
            </div>
        </div>

        <BaseAlertComponent
            v-else-if="current.failed && current.groups.length === 0"
            type="error"
            class="mb-0!"
            message="History could not be loaded."
            use-translation
        />

        <HistoryTimeline v-else :groups="current.groups">
            <template #footer>
                <BaseAlertComponent
                    v-if="current.failed"
                    type="error"
                    class="mb-2!"
                    message="Older entries could not be loaded."
                    use-translation
                />
                <div v-if="current.nextBefore" class="flex justify-center pb-1">
                    <BaseUIButton
                        :label="$t('Load older entries')"
                        is-small
                        :disabled="current.loading"
                        @click="load(currentTab, true)"
                    />
                </div>
            </template>
        </HistoryTimeline>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import axios from 'axios'
import HistoryTimeline from '@/Layouts/Components/HistoryTimeline.vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseTabs from '@/Artwork/Tabs/BaseTabs.vue'
import BaseAlertComponent from '@/Components/Alerts/BaseAlertComponent.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import { appendHistoryGroups } from '@/Layouts/Components/projectHistoryRows.js'

defineOptions({ name: 'ProjectHistoryComponent' })

const props = defineProps({
    project_id: { type: [Number, String], required: true },
    /** Reiter, mit dem das Fenster öffnet: im Budget-Reiter des Projekts direkt der Budget-Verlauf */
    initialTab: { type: String, default: 'project' },
})

const emit = defineEmits(['closed'])

const emptyTab = () => ({ groups: [], nextBefore: null, loading: false, failed: false, loaded: false })
const tabsState = reactive({ project: emptyTab(), budget: emptyTab() })
const counts = ref({})
const canSeeBudget = ref(false)
const currentTab = ref('project')

const current = computed(() => tabsState[currentTab.value])

// Reiter für BaseTabs (Namen werden dort übersetzt); der Budget-Reiter nur mit Budgetzugriff
const historyTabs = computed(() => {
    const tabs = [{ id: 'project', name: 'Project', count: counts.value.project ?? 0, current: currentTab.value === 'project', permission: true }]
    if (canSeeBudget.value) {
        tabs.push({ id: 'budget', name: 'Budget', count: counts.value.budget ?? 0, current: currentTab.value === 'budget', permission: true })
    }
    return tabs
})

async function load(tab, older = false) {
    const state = tabsState[tab]
    if (!props.project_id || state.loading) return

    state.loading = true
    state.failed = false
    try {
        const { data } = await axios.get(route('projects.history', { project: props.project_id }), {
            params: { tab, before: older ? state.nextBefore : undefined },
        })
        // Ohne Budgetzugriff liefert der Server den Projekt-Reiter, egal was angefragt war
        const target = tabsState[data.tab] ?? state
        target.groups = older ? appendHistoryGroups(target.groups, data.groups) : (data.groups ?? [])
        target.nextBefore = data.next_before ?? null
        target.loaded = true
        counts.value = data.counts ?? {}
        canSeeBudget.value = !!data.can_see_budget
        if (data.tab !== currentTab.value && tab === currentTab.value) {
            currentTab.value = data.tab
        }
    } catch (e) {
        state.failed = true
    } finally {
        state.loading = false
    }
}

function changeTab(tab) {
    currentTab.value = tab
    if (!tabsState[tab].loaded) {
        load(tab)
    }
}

function reset() {
    tabsState.project = emptyTab()
    tabsState.budget = emptyTab()
    currentTab.value = props.initialTab === 'budget' ? 'budget' : 'project'
    load(currentTab.value)
}

onMounted(reset)
watch(() => props.project_id, reset)
</script>
