<template>
    <ShiftSettingsHeader
        title="Shift Settings"
        description="Crafts, functions, qualifications and the general behaviour of the shift plan."
    >
        <SettingsGuideBanner
            storage-key="settings-guide.shift.general"
            title="How the shift settings work"
            class="mb-4"
            :paragraphs="[
                'This tab bundles the master data for shift planning: crafts, craft functions and global qualifications. Crafts and their functions are the basis of every shift: each shift belongs to a craft and its staffing demand is defined per craft function.',
                'You also configure the general behaviour here, such as the permission model, the release workflow, overbooking and the shift plan subscription. Switches are saved immediately; forms with several fields have a Save button.'
            ]"
        />

        <SettingsSegmented
            class="mb-4"
            :model-value="section"
            :options="sectionOptions"
            @update:model-value="selectSection"
        />

        <!-- v-show statt v-if: ungespeicherte Eingaben eines Unterreiters bleiben beim Wechsel erhalten -->
        <ShiftSettingsGeneralSection
            v-show="section === 'general'"
            :shift-settings="shiftSettings"
            :night-times="nightTimes"
            :can-edit="canEditGeneral"
            :is-admin="isAdmin"
        />

        <ShiftSettingsCraftsCard
            v-show="section === 'crafts'"
            :crafts="crafts"
            :users-with-permission="usersWithPermission"
            :shift-qualifications="shiftQualifications"
            :can-edit="canEditGeneral"
        />

        <div v-show="section === 'qualifications'" class="space-y-4">
            <CraftFunctionsCard
                :shift-qualifications="shiftQualifications"
                :can-edit="canEditGeneral"
                :can-manage="isAdmin"
            />
            <GlobalQualificationsSettingsCard
                :global-qualifications="globalQualifications"
                :can-edit="canEditGeneral"
            />
        </div>

        <ShiftSettingsPlanningSection
            v-show="section === 'planning'"
            :shift-settings="shiftSettings"
            :can-edit="canEditGeneral"
        />

        <ShiftSettingsReleaseSection
            v-show="section === 'release'"
            :shift-settings="shiftSettings"
            :workflow-active="Boolean($page.props.shiftCommitWorkflow)"
            :shift-commit-workflow-users="shiftCommitWorkflowUsers"
            :can-edit="canEditGeneral"
        />
    </ShiftSettingsHeader>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ShiftSettingsHeader from '@/Pages/Settings/Components/ShiftSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsSegmented from '@/Artwork/Settings/SettingsSegmented.vue'
import ShiftSettingsGeneralSection from '@/Pages/Settings/ShiftSettingsComponents/ShiftSettingsGeneralSection.vue'
import ShiftSettingsCraftsCard from '@/Pages/Settings/ShiftSettingsComponents/ShiftSettingsCraftsCard.vue'
import CraftFunctionsCard from '@/Pages/Settings/ShiftSettingsComponents/CraftFunctionsCard.vue'
import GlobalQualificationsSettingsCard from '@/Pages/Settings/ShiftSettingsComponents/GlobalQualificationsSettingsCard.vue'
import ShiftSettingsPlanningSection from '@/Pages/Settings/ShiftSettingsComponents/ShiftSettingsPlanningSection.vue'
import ShiftSettingsReleaseSection from '@/Pages/Settings/ShiftSettingsComponents/ShiftSettingsReleaseSection.vue'
import {useShiftSettingsAccess} from '@/Composeables/useShiftSettingsAccess.js'
import {useFlashToasts} from '@/Composeables/useShiftSettingsFeedback.js'
import {searchWithTab} from '@/Composeables/urlTab.js'
import {
    SHIFT_SETTINGS_DEFAULT_SECTION,
    SHIFT_SETTINGS_SECTIONS,
    shiftSettingsSectionFromSearch,
} from '@/Pages/Settings/Components/shiftSettingTabs.js'

/**
 * Seite „Schicht-Einstellungen“: Die Abschnitte sind in Unterreiter gegliedert. Der gewählte
 * Unterreiter steht in der Adresse (?tab=…) und übersteht damit Neuladen und Speichern.
 */
defineOptions({name: 'ShiftSettings'})

defineProps({
    /** Gewerke in ihrer Reihenfolge, je Gewerk mit shifts_count */
    crafts: {type: Array, default: () => []},
    usersWithPermission: {type: Array, default: () => []},
    /** Gewerks-Funktionen in ihrer Reihenfolge, je Funktion mit shifts_qualifications_count */
    shiftQualifications: {type: Array, default: () => []},
    shiftSettings: {type: Object, required: true},
    shiftCommitWorkflowUsers: {type: Array, default: () => []},
    globalQualifications: {type: Array, default: () => []},
    nightTimes: {type: Object, default: () => ({})},
})

const {t} = useI18n()
const {canEdit, isAdmin: isAdminRef} = useShiftSettingsAccess()

const canEditGeneral = computed(() => canEdit('general'))
const isAdmin = computed(() => isAdminRef.value)

// Die Seite ist in AppLayout als „zeigt Flash selbst“ geführt: alle Server-Meldungen als Toast
useFlashToasts({includeStrings: true})

const section = ref(shiftSettingsSectionFromSearch(window.location.search))

const sectionOptions = computed(() => SHIFT_SETTINGS_SECTIONS.map((entry) => ({
    value: entry.key,
    label: t(entry.label),
})))

function selectSection(key) {
    if (key === section.value) return
    section.value = key
    // nur die Adresse anpassen, kein Seitenaufruf
    const url = window.location.pathname + searchWithTab(window.location.search, key, SHIFT_SETTINGS_DEFAULT_SECTION)
    router.replace({url, preserveState: true, preserveScroll: true})
}
</script>
