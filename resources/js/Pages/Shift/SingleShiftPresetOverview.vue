<template>
    <ShiftSettingsHeader
        title="Templates"
        description="Shift templates, template groups and time presets for quick planning."
    >
        <template #actions>
            <BaseUIButton
                v-if="view === 'templates' && canEditTemplates"
                variant="primary"
                icon="IconCirclePlus"
                label="Create Preset"
                @click="editing = {preset: null}"
            />
            <BaseUIButton
                v-if="view === 'time-presets' && canEditTimePresets"
                variant="primary"
                icon="IconCirclePlus"
                label="New time preset"
                @click="editingTimePreset = {timePreset: null}"
            />
        </template>

        <SettingsGuideBanner
            storage-key="settings-guide.shift.shift-templates"
            title="How shift templates work"
            class="mb-4"
            :paragraphs="[
                'A template combines times, craft and qualification demand. Applying it in the shift plan creates a fully configured shift in a single step.',
                'Template groups bundle several templates so they can be applied together. Time presets only store times (start, end, break) as a quick selection when creating shifts.'
            ]"
        />

        <ShiftTemplateSubTabs class="mb-4" :active="view" @select="view = $event" />

        <SettingsCard
            v-if="view === 'templates'"
            :title="$t('shift templates')"
            :description="$t('Templates with times, trades, and qualifications — quick to plan and reusable.')"
            :count="presets.length"
        >
            <div v-if="presets.length > 0" class="mb-4 flex flex-wrap items-end gap-3">
                <div class="w-full max-w-xs">
                    <BaseInput
                        id="shift-template-search"
                        v-model="query"
                        label="Search by name or craft..."
                        :show-label="false"
                        :placeholder="$t('Search by name or craft...')"
                        is-small
                    />
                </div>
                <div class="w-full max-w-xs">
                    <SearchableSelect
                        v-model="selectedCraftId"
                        :options="crafts"
                        value-key="id"
                        :label-key="craftOptionLabel"
                        :empty-option="{ label: 'All Crafts', value: 'all' }"
                        :placeholder="$t('All Crafts')"
                    />
                </div>
                <SettingsSegmented v-model="sortBy" :options="sortOptions" />
            </div>

            <ul
                v-if="visiblePresets.length > 0"
                class="divide-y divide-border-subtle border-y border-border-subtle"
            >
                <SettingsRow
                    v-for="preset in visiblePresets"
                    :key="preset.id"
                    :name="preset.name"
                    :color="craftById(preset.craft_id)?.color ?? ''"
                    :clickable="canEditTemplates"
                    @open="editing = {preset}"
                >
                    <template #chips>
                        <BaseChip v-if="craftById(preset.craft_id)">
                            {{ craftById(preset.craft_id).abbreviation || craftById(preset.craft_id).name }}
                        </BaseChip>
                    </template>
                    <template #meta>
                        <span class="tabular-nums">{{ timeRange(preset.start_time, preset.end_time) }}</span>
                        <template v-if="Number(preset.break_duration) > 0">
                            <span aria-hidden="true">·</span>
                            <span>{{ $t('{count} min break', {count: Number(preset.break_duration)}) }}</span>
                        </template>
                        <template v-if="qualificationText(preset)">
                            <span aria-hidden="true">·</span>
                            <span>{{ qualificationText(preset) }}</span>
                        </template>
                        <template v-if="groupCount(preset) > 0">
                            <span aria-hidden="true">·</span>
                            <span>{{ $t('In {count} template groups', {count: groupCount(preset)}, groupCount(preset)) }}</span>
                        </template>
                        <span v-if="preset.description" class="basis-full truncate">{{ preset.description }}</span>
                    </template>
                    <template v-if="canEditTemplates" #actions>
                        <SettingsRowAction
                            icon="IconEdit"
                            :label="$t('Edit')"
                            :subject="preset.name"
                            @click="editing = {preset}"
                        />
                        <SettingsRowAction
                            icon="IconTrash"
                            :label="$t('Delete')"
                            :subject="preset.name"
                            danger
                            @click="deleting = preset"
                        />
                    </template>
                </SettingsRow>
            </ul>

            <SettingsListEmpty
                v-else
                :text="$t('No presets available yet')"
                :filtered-text="$t('No shift template matches your search.')"
                :filtered="filtered"
                :action-label="canEditTemplates ? 'Create Preset' : ''"
                @reset="resetFilter"
                @action="editing = {preset: null}"
            />

            <p v-if="filtered && visiblePresets.length > 0" class="mt-3 text-xs text-text-subtle">
                {{ $t('{shown} of {total} shift templates', {shown: visiblePresets.length, total: presets.length}) }}
            </p>
        </SettingsCard>

        <ShiftTimePresetsCard
            v-else
            :shift-time-presets="shiftTimePresets"
            :can-edit="canEditTimePresets"
            @create="editingTimePreset = {timePreset: null}"
            @edit="editingTimePreset = {timePreset: $event}"
        />

        <AddSingleShiftPresetModal
            v-if="editing"
            :key="editing.preset?.id ?? 'new'"
            :edit="Boolean(editing.preset)"
            :preset="editing.preset"
            :crafts="crafts"
            :shift-qualifications="shiftQualifications"
            @saved="presetSaved"
            @closed="editing = null"
        />

        <AddEditShiftTimePreset
            v-if="editingTimePreset"
            :key="editingTimePreset.timePreset?.id ?? 'new'"
            :time-preset="editingTimePreset.timePreset ?? undefined"
            @closed="editingTimePreset = null"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete shift template')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deletePreset"
            @closed="deleting = null"
        />
    </ShiftSettingsHeader>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ShiftSettingsHeader from '@/Pages/Settings/Components/ShiftSettingsHeader.vue'
import ShiftTemplateSubTabs from '@/Pages/Settings/ShiftTemplates/ShiftTemplateSubTabs.vue'
import ShiftTimePresetsCard from '@/Pages/Settings/ShiftTemplates/ShiftTimePresetsCard.vue'
import AddSingleShiftPresetModal from '@/Pages/Shift/Components/AddSingleShiftPresetModal.vue'
import AddEditShiftTimePreset from '@/Pages/Settings/Components/AddEditShiftTimePreset.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import SettingsSegmented from '@/Artwork/Settings/SettingsSegmented.vue'
import SearchableSelect from '@/Artwork/Listbox/SearchableSelect.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {useShiftSettingsAccess} from '@/Composeables/useShiftSettingsAccess.js'
import {useFlashToasts} from '@/Composeables/useShiftSettingsFeedback.js'
import {showAppToast} from '@/Helper/appToast.js'
import {normalizeName} from '@/Artwork/Settings/settingsList.js'
import {activeTemplateView} from '@/Pages/Settings/Components/shiftSettingTabs.js'
import {sortPresets, timeRange} from '@/Pages/Settings/ShiftSettingsComponents/shiftSettingsLists.js'

/**
 * Reiter „Vorlagen“, Ansichten „Schichtvorlagen“ und „Zeitvorlagen“ (Route single-shift-presets.index;
 * Zeitvorlagen mit ?tab=time-presets). Die Vorlagengruppen liegen auf ihrer eigenen Route.
 */
defineOptions({name: 'SingleShiftPresetOverview'})

const props = defineProps({
    presets: {type: Array, default: () => []},
    crafts: {type: Array, default: () => []},
    shiftQualifications: {type: Array, default: () => []},
    /** Zeitvorlagen: [{id, name, start_time, end_time, break_time}] */
    shiftTimePresets: {type: Array, default: () => []},
    /** Anzahl Vorlagengruppen je Schichtvorlage: {<id>: Anzahl} */
    presetGroupCounts: {type: [Object, Array], default: () => ({})},
})

const {t} = useI18n()
const {canEdit} = useShiftSettingsAccess()

useFlashToasts()

const canEditTemplates = computed(() => canEdit('shift_templates'))
// Die Routen der Zeitvorlagen verlangen weiterhin das Bearbeitungsrecht des Bereichs „Allgemein“
const canEditTimePresets = computed(() => canEdit('general'))

const view = ref(activeTemplateView('single-shift-presets.index', window.location.search))

// --- Schichtvorlagen: Suche, Gewerk, Sortierung ----------------------------------------------
const query = ref('')
const selectedCraftId = ref('all')
const sortBy = ref('start_time')

const sortOptions = computed(() => [
    {value: 'start_time', label: t('Sort: Start')},
    {value: 'name', label: t('Sort by: Name')},
])

const filtered = computed(() => query.value.trim() !== '' || selectedCraftId.value !== 'all')

function craftById(id) {
    return props.crafts.find((craft) => craft.id === id) ?? null
}

function craftOptionLabel(craft) {
    return craft.abbreviation ? `${craft.name} (${craft.abbreviation})` : craft.name
}

const visiblePresets = computed(() => {
    const needle = normalizeName(query.value)
    const rows = (props.presets ?? []).filter((preset) => {
        if (selectedCraftId.value !== 'all' && preset.craft_id !== selectedCraftId.value) return false
        if (needle === '') return true

        return normalizeName(preset.name).includes(needle)
            || normalizeName(craftById(preset.craft_id)?.name).includes(needle)
    })

    return sortPresets(rows, sortBy.value)
})

function resetFilter() {
    query.value = ''
    selectedCraftId.value = 'all'
}

function qualificationText(preset) {
    const list = preset.shifts_qualifications ?? preset.shift_qualifications ?? []

    return list
        .map((qualification) => {
            const name = props.shiftQualifications.find((entry) => entry.id === qualification.id)?.name
                ?? qualification.name
                ?? ''
            const quantity = qualification.pivot?.quantity ?? qualification.quantity ?? 1

            return name ? `${quantity} × ${name}` : ''
        })
        .filter(Boolean)
        .join(', ')
}

function groupCount(preset) {
    return Number(props.presetGroupCounts?.[preset.id] ?? 0)
}

// --- Anlegen, Bearbeiten, Löschen -------------------------------------------------------------
const editing = ref(null)
const editingTimePreset = ref(null)

function presetSaved() {
    const wasEdit = Boolean(editing.value?.preset)
    editing.value = null
    showAppToast('success', t(wasEdit ? 'Shift template saved' : 'Shift template created'))
    router.reload({only: ['presets', 'presetGroupCounts']})
}

const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const count = groupCount(deleting.value)
    const text = t(
        'The shift template “{name}” is deleted permanently. Shifts already created from it are kept.',
        {name: deleting.value.name}
    )
    if (count === 0) {
        return text
    }

    return text + ' ' + t('It is removed from {count} template groups.', {count}, count)
})

function deletePreset() {
    if (!deleting.value || deletingInProgress.value) return
    const name = deleting.value.name
    router.delete(route('single-shift-presets.destroy', {singleShiftPreset: deleting.value.id}), {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            deletingInProgress.value = true
        },
        onSuccess: () => showAppToast('success', t('“{name}” has been deleted.', {name})),
        onFinish: () => {
            deletingInProgress.value = false
            deleting.value = null
        },
    })
}
</script>
