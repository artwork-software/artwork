<template>
    <div class="artwork-container">
        <ToolbarHeader
            :icon="IconCalendarEvent"
            :title="heading.title"
            icon-bg-class="bg-special-orange-surface text-special-orange"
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
</template>

<script setup>
import {computed} from 'vue'
import {usePage} from '@inertiajs/vue3'
import {IconCalendarEvent} from '@tabler/icons-vue'
import ToolbarHeader from '@/Artwork/Toolbar/ToolbarHeader.vue'
import BaseTabs from '@/Artwork/Tabs/BaseTabs.vue'
import {usePermission} from '@/Composeables/Permission.js'
import {
    buildEventSettingTabs,
    resolveEventSettingHeading,
} from '@/Pages/Settings/EventSettingComponents/eventSettingTabs.js'

/**
 * Gemeinsamer Kopf der Termin-Einstellungen: Titel, Beschreibung, Aktionen und Reiter.
 * Ohne `title`/`description` zeigt der Kopf die Texte des aktiven Reiters.
 */
defineOptions({name: 'EventSettingHeader'})

const props = defineProps({
    /** Übersetzungsschlüssel oder bereits übersetzter Text */
    title: {type: String, default: ''},
    description: {type: String, default: ''},
})

const {canAny, hasAdminRole} = usePermission(usePage().props)

// Reiter ohne Recht führen auf eine 403-Seite und werden deshalb ausgeblendet
const tabs = computed(() => buildEventSettingTabs(
    (pattern) => route().current(pattern),
    (permissions) => hasAdminRole() || canAny(permissions),
    (routeName) => route(routeName),
))

const heading = computed(() => resolveEventSettingHeading(tabs.value, props))
</script>
