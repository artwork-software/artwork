<template>
    <ShiftSettingsHeader :title="$t('Work Time Pattern')" :description="$t('Define weekly target hours that can be assigned to users.')">
        <template v-if="canEdit" #actions>
            <BaseUIButton variant="primary" icon="IconCirclePlus" label="Add Work Time Pattern" @click="editing = {pattern: null}" />
        </template>

        <SettingsGuideBanner
            storage-key="settings-guide.shift.work-time-patterns"
            title="How work time patterns work"
            class="mb-4"
            :paragraphs="[
                'Create a pattern here and then assign it to people in their user profile. There it takes effect in the hour account: it defines the daily target hours from which overtime and undertime are calculated.',
                'The fields per weekday are daily target hours, not times of day — 8:00 therefore means a target of eight hours on that day.'
            ]"
        />

        <SettingsCard :title="$t('Work time patterns')" :count="workTimePatterns.length">
            <div v-if="workTimePatterns.length > 5" class="max-w-md">
                <BaseInput
                    id="work-time-pattern-search"
                    v-model="query"
                    label="Search work time patterns"
                    :show-label="false"
                    :placeholder="$t('Search work time patterns')"
                    is-small
                />
            </div>

            <ul
                v-if="visiblePatterns.length > 0"
                class="divide-y divide-border-subtle border-y border-border-subtle"
                :class="workTimePatterns.length > 5 ? 'mt-4' : ''"
            >
                <SettingsRow
                    v-for="pattern in visiblePatterns"
                    :key="pattern.id"
                    :name="pattern.name"
                    icon="IconClockHour4"
                    :clickable="canEdit"
                    @open="editing = {pattern}"
                >
                    <template #chips>
                        <BaseChip>{{ $t('{hours} h per week', {hours: weeklyTotal(pattern)}) }}</BaseChip>
                    </template>
                    <template #meta>
                        <span>{{ usageText(pattern) }}</span>
                        <span v-if="workingDays(pattern).length > 0" aria-hidden="true">·</span>
                        <span v-if="workingDays(pattern).length > 0">{{ daysText(pattern) }}</span>
                        <span v-if="pattern.description" aria-hidden="true">·</span>
                        <span v-if="pattern.description" class="max-w-full truncate" :title="pattern.description">{{ pattern.description }}</span>
                    </template>
                    <template v-if="canEdit" #actions>
                        <SettingsRowAction icon="IconEdit" :label="$t('Edit')" :subject="pattern.name" @click="editing = {pattern}" />
                        <SettingsRowAction icon="IconTrash" :label="$t('Delete')" :subject="pattern.name" danger @click="deleting = pattern" />
                    </template>
                </SettingsRow>
            </ul>

            <SettingsListEmpty
                v-else
                :class="workTimePatterns.length > 5 ? 'mt-4' : ''"
                :text="$t('A work time pattern defines the daily target hours of a person. Without a pattern, the hour account cannot calculate overtime or undertime.')"
                :filtered-text="$t('No work time pattern matches your search.')"
                :filtered="query.trim() !== ''"
                :action-label="canEdit ? 'Add Work Time Pattern' : ''"
                @reset="query = ''"
                @action="editing = {pattern: null}"
            />
        </SettingsCard>

        <CreateOrUpdateWorkTimePatternModal
            v-if="editing"
            :key="editing.pattern?.id ?? 'new'"
            :work-time-pattern="editing.pattern"
            :other-names="namesExcept(workTimePatterns, editing.pattern?.id ?? null)"
            @close="editing = null"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete Work Time Pattern')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deletePattern"
            @closed="closeDeleting"
        />
    </ShiftSettingsHeader>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ShiftSettingsHeader from '@/Pages/Settings/Components/ShiftSettingsHeader.vue'
import CreateOrUpdateWorkTimePatternModal from '@/Pages/Settings/WorkTimePattern/Components/CreateOrUpdateWorkTimePatternModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {matchesQuery, namesExcept} from '@/Artwork/Settings/settingsList.js'
import {useShiftSettingsAccess} from '@/Composeables/useShiftSettingsAccess.js'
import {weeklyTotal, workingDays} from '@/Pages/Settings/WorkTimePattern/workTimePatternList.js'

const props = defineProps({
    /** Muster mit users_count (Personen, deren Arbeitszeit das Muster verwendet) */
    workTimePatterns: {type: Array, default: () => []},
})

const {t} = useI18n()

// Wer nur ansehen darf, bekommt keine Knöpfe (Spiegel der Middleware shift-settings-area:work-time-patterns,edit)
const {canEdit: canEditArea} = useShiftSettingsAccess()
const canEdit = computed(() => canEditArea('work_time_patterns'))

const query = ref('')
const visiblePatterns = computed(() => matchesQuery(props.workTimePatterns, query.value, ['name', 'description']))

function usageText(pattern) {
    const count = pattern.users_count ?? 0
    return count > 0
        ? t('Used by 1 person | Used by {count} people', {count}, count)
        : t('Not assigned to anyone yet')
}

/** „Mo 08:00, Di 08:00 …“: nur Tage mit Sollzeit */
function daysText(pattern) {
    return workingDays(pattern).map((day) => `${t(day.short)} ${day.value}`).join(', ')
}

// --- Anlegen und Bearbeiten ------------------------------------------------------------
const editing = ref(null)

// --- Löschen ---------------------------------------------------------------------------
const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const count = deleting.value.users_count ?? 0
    const text = t('The work time pattern “{name}” is deleted permanently.', {name: deleting.value.name})
    return count > 0
        ? text + ' ' + t(
            '1 person uses it: their daily target hours stay as they are, only the link to the pattern is removed. | {count} people use it: their daily target hours stay as they are, only the link to the pattern is removed.',
            {count},
            count
        )
        : text + ' ' + t('Nobody uses it.')
})

function closeDeleting() {
    if (deletingInProgress.value) return
    deleting.value = null
}

function deletePattern() {
    if (deletingInProgress.value) return
    deletingInProgress.value = true
    router.delete(route('shift.work-time-pattern.destroy', {userWorkTimePattern: deleting.value.id}), {
        preserveScroll: true,
        onFinish: () => {
            deletingInProgress.value = false
            deleting.value = null
        },
    })
}
</script>
