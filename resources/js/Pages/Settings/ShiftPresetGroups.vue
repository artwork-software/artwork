<template>
    <ShiftSettingsHeader
        title="Templates"
        description="Shift templates, template groups and time presets for quick planning."
    >
        <template #actions>
            <BaseUIButton
                v-if="canEditTemplates"
                variant="primary"
                icon="IconCirclePlus"
                label="New group"
                @click="editing = {group: null}"
            />
        </template>

        <SettingsGuideBanner
            storage-key="settings-guide.shift.preset-groups"
            title="How shift preset groups work"
            class="mb-4"
            :paragraphs="[
                'Groups bundle templates that belong together — for example all shifts of one event type. In the shift plan you can then apply a whole group at once instead of picking each template individually.',
                'Groups also keep the template list manageable when many templates exist.'
            ]"
            footnote="Deleting a group only removes the grouping — the templates themselves are kept."
        />

        <ShiftTemplateSubTabs class="mb-4" active="groups" />

        <SettingsCard
            :title="$t('Shift preset groups')"
            :description="$t('Groups that bundle several shift templates so they can be applied together')"
            :count="groups.length"
        >
            <ul
                v-if="groups.length > 0"
                class="divide-y divide-border-subtle border-y border-border-subtle"
            >
                <SettingsRow
                    v-for="group in groups"
                    :key="group.id"
                    :name="group.name"
                    icon="IconFolders"
                    :clickable="canEditTemplates"
                    @open="editing = {group}"
                >
                    <template #chips>
                        <BaseChip v-for="craft in presetGroupSummary(group).crafts.slice(0, 4)" :key="craft">
                            {{ craft }}
                        </BaseChip>
                    </template>
                    <template #meta>
                        <span>{{ presetCountText(group) }}</span>
                        <template v-if="presetGroupSummary(group).timeRange">
                            <span aria-hidden="true">·</span>
                            <span class="tabular-nums">{{ presetGroupSummary(group).timeRange }}</span>
                        </template>
                        <template v-if="presetNames(group)">
                            <span aria-hidden="true">·</span>
                            <span class="truncate">{{ presetNames(group) }}</span>
                        </template>
                    </template>
                    <template v-if="canEditTemplates" #actions>
                        <SettingsRowAction
                            icon="IconEdit"
                            :label="$t('Edit')"
                            :subject="group.name"
                            @click="editing = {group}"
                        />
                        <SettingsRowAction
                            icon="IconTrash"
                            :label="$t('Delete')"
                            :subject="group.name"
                            danger
                            @click="deleting = group"
                        />
                    </template>
                </SettingsRow>
            </ul>

            <SettingsListEmpty
                v-else
                :text="$t('No groups yet.')"
                :action-label="canEditTemplates ? 'New group' : ''"
                @action="editing = {group: null}"
            />
        </SettingsCard>

        <ShiftPresetGroupAddEditModal
            v-if="editing"
            :key="editing.group?.id ?? 'new'"
            :single-shift-presets="presets"
            :preset-group="editing.group"
            :other-names="namesExcept(groups, editing.group?.id ?? null)"
            @close="editing = null"
            @saved="editing = null"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete group')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteGroup"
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
import ShiftPresetGroupAddEditModal from '@/Pages/Settings/ShiftPresetGroupAddEditModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {useShiftSettingsAccess} from '@/Composeables/useShiftSettingsAccess.js'
import {useFlashToasts} from '@/Composeables/useShiftSettingsFeedback.js'
import {namesExcept} from '@/Artwork/Settings/settingsList.js'
import {presetGroupSummary} from '@/Pages/Settings/ShiftSettingsComponents/shiftSettingsLists.js'

/**
 * Reiter „Vorlagen“, Ansicht „Vorlagengruppen“ (Route shift-preset-groups.index).
 */
defineOptions({name: 'ShiftPresetGroups'})

defineProps({
    /** Gruppen mit presets_count und ihren Vorlagen */
    groups: {type: Array, default: () => []},
    /** Alle Schichtvorlagen für die Auswahl im Dialog */
    presets: {type: Array, default: () => []},
})

const {t} = useI18n()
const {canEdit} = useShiftSettingsAccess()

// Erfolg meldet der Server als Objekt-Flash (shift_preset_group), den der globale Toast nicht zeigt
useFlashToasts()

const canEditTemplates = computed(() => canEdit('shift_templates'))

function presetCount(group) {
    return group.presets_count ?? group.presets?.length ?? 0
}

function presetCountText(group) {
    const count = presetCount(group)

    return count > 0 ? t('{count} shift templates', {count}, count) : t('No shift templates assigned')
}

/** Die ersten Vorlagen der Gruppe mit Namen, der Rest als Zahl */
function presetNames(group) {
    const names = (group.presets ?? []).map((preset) => preset.name).filter(Boolean)
    if (names.length <= 3) return names.join(', ')

    return names.slice(0, 3).join(', ') + ' ' + t('and {count} more', {count: names.length - 3})
}

const editing = ref(null)
const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const count = presetCount(deleting.value)
    const text = t('The group “{name}” is deleted permanently.', {name: deleting.value.name})
    if (count === 0) {
        return text + ' ' + t('It contains no shift templates.')
    }

    return text + ' ' + t('Its {count} shift templates are kept and only lose this grouping.', {count}, count)
})

function deleteGroup() {
    if (!deleting.value || deletingInProgress.value) return
    router.delete(route('shift-preset-groups.destroy', deleting.value.id), {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            deletingInProgress.value = true
        },
        onFinish: () => {
            deletingInProgress.value = false
            deleting.value = null
        },
    })
}
</script>
