<template>
    <ShiftSettingsHeader title="Day Services" description="Manage day services that can be assigned in the shift plan.">
        <template #actions>
            <BaseUIButton
                v-if="canEditDayServices"
                variant="primary"
                icon="IconCirclePlus"
                label="New Day Service"
                @click="editing = {dayService: null}"
            />
        </template>

        <SettingsGuideBanner
            storage-key="settings-guide.shift.day-services"
            title="How day services work"
            class="mb-4"
            :paragraphs="[
                'Day services are assigned in the shift plan: switch to day service mode there and click on a person\'s day cell to assign a day service as a tile.',
                'Assigned day services also appear in the PDF export of the operational plan.'
            ]"
            footnote="Deleting a day service removes all of its assignments."
        />

        <SettingsCard
            :title="$t('Day Services')"
            :description="$t('Each day service has a name, an icon and a colour for its tile in the shift plan.')"
            :count="sortedDayServices.length"
        >
            <ul
                v-if="sortedDayServices.length > 0"
                class="divide-y divide-border-subtle border-y border-border-subtle"
            >
                <SettingsRow
                    v-for="dayService in sortedDayServices"
                    :key="dayService.id"
                    :name="dayService.name"
                    :clickable="canEditDayServices"
                    @open="editing = {dayService}"
                >
                    <template #leading>
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-md border"
                            :style="iconStyle(dayService)"
                        >
                            <PropertyIcon :name="dayService.icon" class="size-4.5" aria-hidden="true" />
                        </span>
                    </template>
                    <template #meta>
                        <span>{{ usageText(dayService) }}</span>
                    </template>
                    <template v-if="canEditDayServices" #actions>
                        <SettingsRowAction
                            icon="IconEdit"
                            :label="$t('Edit')"
                            :subject="dayService.name"
                            @click="editing = {dayService}"
                        />
                        <SettingsRowAction
                            icon="IconTrash"
                            :label="$t('Delete')"
                            :subject="dayService.name"
                            danger
                            @click="deleting = dayService"
                        />
                    </template>
                </SettingsRow>
            </ul>

            <SettingsListEmpty
                v-else
                :text="$t('No day services yet')"
                :action-label="canEditDayServices ? 'New Day Service' : ''"
                @action="editing = {dayService: null}"
            />
        </SettingsCard>

        <AddEditDayServiceModal
            v-if="editing"
            :key="editing.dayService?.id ?? 'new'"
            :day-service-to-edit="editing.dayService"
            :other-names="namesExcept(dayServices, editing.dayService?.id ?? null)"
            @closed="editing = null"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete Day Service')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteDayService"
            @closed="deleting = null"
        />
    </ShiftSettingsHeader>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ShiftSettingsHeader from '@/Pages/Settings/Components/ShiftSettingsHeader.vue'
import AddEditDayServiceModal from '@/Pages/Settings/Components/AddEditDayServiceModal.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import PropertyIcon from '@/Artwork/Icon/PropertyIcon.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {useShiftSettingsAccess} from '@/Composeables/useShiftSettingsAccess.js'
import {showAppToast} from '@/Helper/appToast.js'
import {namesExcept, sortByName} from '@/Artwork/Settings/settingsList.js'

defineOptions({name: 'DayServiceIndex'})

const props = defineProps({
    /** [{id, name, icon, hex_color}] */
    dayServices: {type: Array, default: () => []},
    /** Zuweisungen je Tagesdienst: {<id>: Anzahl} */
    assignmentCounts: {type: [Object, Array], default: () => ({})},
})

const {t} = useI18n()
const {canEdit} = useShiftSettingsAccess()

const canEditDayServices = computed(() => canEdit('day_services'))
const sortedDayServices = computed(() => sortByName(props.dayServices ?? []))

function iconStyle(dayService) {
    const color = dayService.hex_color || '#0d6be3'

    return {backgroundColor: color + '30', borderColor: color + '70', color}
}

function assignmentCount(dayService) {
    return Number(props.assignmentCounts?.[dayService.id] ?? 0)
}

function usageText(dayService) {
    const count = assignmentCount(dayService)

    return count > 0 ? t('Assigned {count} times', {count}, count) : t('Not assigned yet')
}

const editing = ref(null)
const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => {
    if (!deleting.value) return ''
    const count = assignmentCount(deleting.value)
    const text = t('The day service “{name}” is deleted permanently.', {name: deleting.value.name})
    if (count === 0) {
        return text + ' ' + t('It is not assigned to anyone.')
    }

    return text + ' ' + t('{count} assignments in the shift plan are removed.', {count}, count)
})

function deleteDayService() {
    if (!deleting.value || deletingInProgress.value) return
    const name = deleting.value.name
    router.delete(route('day-service.destroy', deleting.value.id), {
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
