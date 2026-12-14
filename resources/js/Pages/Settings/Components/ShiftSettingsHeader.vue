<template>
    <app-layout :title="pageTitle">
        <div class="artwork-container">
            <ToolbarHeader
                :icon="IconSettings"
                :title="heading.title"
                icon-bg-class="bg-success-surface text-success"
                :description="heading.description"
                :search-enabled="false"
            >
                <template #actions>
                    <slot name="actions"></slot>
                </template>
            </ToolbarHeader>

            <!-- Tabs outside the header card -->
            <BaseTabs :tabs="tabs" />

            <div class="mt-6">
                <slot></slot>
            </div>
        </div>
    </app-layout>
</template>

<script setup>
import {computed} from 'vue'
import {usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import {IconSettings} from '@tabler/icons-vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import ToolbarHeader from '@/Artwork/Toolbar/ToolbarHeader.vue'
import BaseTabs from '@/Artwork/Tabs/BaseTabs.vue'
import {isWorkTimeAccountingEnabled} from '@/Helper/workTimeAccounting.js'
import {useShiftSettingsAccess} from '@/Composeables/useShiftSettingsAccess.js'
import {
    buildShiftSettingTabs,
    resolveShiftSettingHeading,
} from '@/Pages/Settings/Components/shiftSettingTabs.js'

/**
 * Gemeinsamer Kopf der Schicht-Einstellungen: Titel, Beschreibung, Aktionen und Reiter.
 * Ohne `title`/`description` zeigt der Kopf die Texte des aktiven Reiters. Beide dürfen
 * Übersetzungsschlüssel oder bereits übersetzte Texte sein.
 */
defineOptions({name: 'ShiftSettingsHeader'})

const props = defineProps({
    title: {type: String, default: ''},
    description: {type: String, default: ''},
})

const {t} = useI18n()
const page = usePage()
const {canView, has} = useShiftSettingsAccess()

// Reiter ohne Recht führen auf eine 403-Seite und werden deshalb ausgeblendet. Unterseiten
// markieren ihren Reiter über die Routenmuster in shiftSettingTabs.js.
const tabs = computed(() => buildShiftSettingTabs({
    isCurrent: (pattern) => route().current(pattern),
    canViewArea: canView,
    hasPermission: has,
    resolveHref: (routeName) => route(routeName),
    workTimeAccountingEnabled: isWorkTimeAccountingEnabled(page.props),
}))

const heading = computed(() => {
    const resolved = resolveShiftSettingHeading(tabs.value, props)

    return {title: t(resolved.title), description: t(resolved.description)}
})

const pageTitle = computed(() => {
    const base = t('Shift Settings')

    return heading.value.title !== base ? base + ' - ' + heading.value.title : base
})
</script>
