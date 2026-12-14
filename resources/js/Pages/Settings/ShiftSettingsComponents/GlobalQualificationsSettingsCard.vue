<template>
    <SettingsCard
        :title="$t('Global qualifications')"
        :description="$t('Global qualifications are cross-craft attributes of people, for example a driving licence or first aid training. They do not create any demand of their own.')"
        :count="sortedQualifications.length"
    >
        <template v-if="canEdit" #actions>
            <BaseUIButton
                variant="primary"
                icon="IconCirclePlus"
                label="New global qualification"
                @click="editing = {globalQualification: null}"
            />
        </template>

        <ul
            v-if="sortedQualifications.length > 0"
            class="divide-y divide-border-subtle border-y border-border-subtle"
        >
            <SettingsRow
                v-for="globalQualification in sortedQualifications"
                :key="globalQualification.id"
                :name="globalQualification.name"
                :icon="globalQualification.icon ?? ''"
                :clickable="canEdit"
                @open="editing = {globalQualification}"
            >
                <template v-if="canEdit" #actions>
                    <SettingsRowAction
                        icon="IconEdit"
                        :label="$t('Edit')"
                        :subject="globalQualification.name"
                        @click="editing = {globalQualification}"
                    />
                    <SettingsRowAction
                        icon="IconTrash"
                        :label="$t('Delete')"
                        :subject="globalQualification.name"
                        danger
                        @click="deleting = globalQualification"
                    />
                </template>
            </SettingsRow>
        </ul>

        <SettingsListEmpty
            v-else
            :text="$t('No global qualifications have been created yet.')"
            :action-label="canEdit ? 'New global qualification' : ''"
            @action="editing = {globalQualification: null}"
        />

        <CreateOrUpdateGlobalQualificationModal
            v-if="editing"
            :key="editing.globalQualification?.id ?? 'new'"
            v-bind="editing.globalQualification ? {globalQualification: editing.globalQualification} : {}"
            :other-names="namesExcept(globalQualifications, editing.globalQualification?.id ?? null)"
            @close="editing = null"
        />

        <ConfirmDeleteModal
            v-if="deleting"
            :title="$t('Delete global qualification')"
            :description="deleteDescription"
            :loading="deletingInProgress"
            @delete="deleteGlobalQualification"
            @closed="deleting = null"
        />
    </SettingsCard>
</template>

<script setup>
import {computed, defineAsyncComponent, ref} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRow from '@/Artwork/Settings/SettingsRow.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {showAppToast} from '@/Helper/appToast.js'
import {namesExcept, sortByName} from '@/Artwork/Settings/settingsList.js'

/**
 * Globale Qualifikationen der Schicht-Einstellungen: Zeilenliste mit Anlegen, Bearbeiten und Löschen.
 */
defineOptions({name: 'GlobalQualificationsSettingsCard'})

const props = defineProps({
    globalQualifications: {type: Array, default: () => []},
    canEdit: {type: Boolean, default: false},
})

const CreateOrUpdateGlobalQualificationModal = defineAsyncComponent({
    loader: () => import('@/Pages/Settings/ShiftSettingsComponents/Components/CreateOrUpdateGlobalQualificationModal.vue'),
    delay: 200,
})

const {t} = useI18n()

const sortedQualifications = computed(() => sortByName(props.globalQualifications ?? []))

const editing = ref(null)
const deleting = ref(null)
const deletingInProgress = ref(false)

const deleteDescription = computed(() => deleting.value
    ? t('The global qualification “{name}” is deleted permanently.', {name: deleting.value.name})
    : '')

function deleteGlobalQualification() {
    if (!deleting.value || deletingInProgress.value) return
    const name = deleting.value.name
    router.delete(route('global-qualification.delete', {globalQualification: deleting.value.id}), {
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
