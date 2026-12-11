<template>
    <AppLayout :title="$t('Timeline Presets')">
        <EventSettingHeader
            title="Timeline Presets"
            description="Create reusable schedules that can be imported into the timeline of an event."
        >
            <template #actions>
                <BaseUIButton
                    variant="primary"
                    icon="IconCirclePlus"
                    label="New timeline preset"
                    @click="creating = true"
                />
            </template>

            <SettingsGuideBanner
                class="mb-4"
                storage-key="settings-guide.event.timeline-presets"
                title="How does this area work?"
                :paragraphs="[
                    'A timeline preset is a reusable schedule: create it here with New timeline preset or save the timeline of an event as a preset.',
                    'To apply a preset, open an event and use Import timeline preset. The saved schedule is copied to the event.',
                    'Here you can rename presets, adjust their times, duplicate or delete them. Events that already imported a preset stay unchanged.',
                ]"
            />

            <SettingsCard :title="$t('Timeline Presets')" :count="timelinePresets.length">
                <div v-if="timelinePresets.length > 5" class="mb-4 max-w-md">
                    <BaseInput
                        id="timeline-preset-search"
                        v-model="query"
                        label="Search timeline presets"
                        :show-label="false"
                        :placeholder="$t('Search timeline presets')"
                        is-small
                    />
                </div>

                <div v-if="visiblePresets.length > 0" class="space-y-3">
                    <SingleTimelinePreset
                        v-for="preset in visiblePresets"
                        :key="preset.id"
                        :timeline-preset="preset"
                        :initially-expanded="justCreatedIds.includes(preset.id)"
                    />
                </div>

                <SettingsListEmpty
                    v-else
                    :text="$t('No timeline presets have been created yet.')"
                    :filtered-text="$t('No timeline preset matches your search.')"
                    :filtered="query.trim() !== ''"
                    action-label="New timeline preset"
                    @reset="query = ''"
                    @action="creating = true"
                />

                <p v-if="query.trim() !== '' && visiblePresets.length > 0" class="mt-3 text-xs text-text-subtle">
                    {{ $t('{shown} of {total} templates', {shown: visiblePresets.length, total: timelinePresets.length}) }}
                </p>
            </SettingsCard>

            <AddEditTimelinePresetModal v-if="creating" @close="creating = false" />
        </EventSettingHeader>
    </AppLayout>
</template>

<script setup>
import {computed, ref} from 'vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import EventSettingHeader from '@/Pages/Settings/EventSettingComponents/EventSettingHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import SingleTimelinePreset from '@/Pages/TimelinePreset/Components/SingleTimelinePreset.vue'
import AddEditTimelinePresetModal from '@/Pages/TimelinePreset/Components/AddEditTimelinePresetModal.vue'
import {matchesQuery, sortByName} from '@/Artwork/Settings/settingsList.js'

const props = defineProps({
    /** Vorlagen mit times und times_count */
    timelinePresets: {type: Array, default: () => []},
})

const query = ref('')
const creating = ref(false)

const visiblePresets = computed(() => matchesQuery(sortByName(props.timelinePresets), query.value))

// Vorlagen, die während dieses Besuchs dazukommen (angelegt oder dupliziert), klappen auf,
// damit ihre Zeiten gleich zu sehen sind
const idsOnArrival = props.timelinePresets.map((preset) => preset.id)
const justCreatedIds = computed(() => props.timelinePresets
    .map((preset) => preset.id)
    .filter((id) => !idsOnArrival.includes(id)))
</script>
