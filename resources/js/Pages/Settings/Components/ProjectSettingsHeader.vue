<template>
    <app-layout :title="pageTitle">
        <div class="artwork-container">
            <ToolbarHeader
                :icon="IconSettings"
                :title="heading.title"
                icon-bg-class="bg-accent-50 text-accent-700"
                :description="heading.description"
                :search-enabled="false"
            >
                <template #actions>
                    <slot name="actions"></slot>
                </template>
            </ToolbarHeader>

            <!-- Tabs outside the header card -->
            <BaseTabs :tabs="tabs" navigation-mode="links" />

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
import {usePermission} from '@/Composeables/Permission.js'
import {
    PROJECT_SETTING_FALLBACK,
    buildProjectSettingTabs,
    resolveProjectSettingHeading,
} from '@/Pages/Settings/Components/projectSettingTabs.js'

/**
 * Gemeinsamer Kopf der Projekt-Einstellungen: Titel, Beschreibung, Aktionen und Reiter.
 * Ohne `title`/`description` (oder nur mit den allgemeinen Texten der Projekt-Einstellungen)
 * zeigt der Kopf die Texte des aktiven Reiters.
 */
defineOptions({name: 'ProjectSettingsHeader'})

const props = defineProps({
    /** Übersetzungsschlüssel oder bereits übersetzter Text */
    title: {type: String, default: ''},
    description: {type: String, default: ''},
})

const {t} = useI18n()
const {canAny, hasAdminRole} = usePermission(usePage().props)

// Reiter ohne Recht führen auf eine 403-Seite und werden deshalb ausgeblendet
const tabs = computed(() => buildProjectSettingTabs(
    (pattern) => route().current(pattern),
    (permissions) => hasAdminRole() || canAny(permissions),
    (routeName) => route(routeName),
))

const GENERIC_KEYS = [PROJECT_SETTING_FALLBACK.title, PROJECT_SETTING_FALLBACK.description]

const heading = computed(() => resolveProjectSettingHeading(
    tabs.value,
    props,
    [...GENERIC_KEYS, ...GENERIC_KEYS.map((key) => t(key))],
))

// Browser-Titel: „Projekteinstellungen - <Reiter>“
const pageTitle = computed(() => {
    const area = t(PROJECT_SETTING_FALLBACK.title)
    const title = t(heading.value.title)
    return title && title !== area ? area + ' - ' + title : area
})
</script>
