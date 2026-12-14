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
                <template #subtitle>
                    <div>{{ $t(heading.description) }}</div>
                    <div class="mt-0.5 flex flex-wrap items-center gap-x-1.5">
                        <span>
                            {{ $t('Installed version') }}:
                            <span class="font-medium text-text">{{ artworkVersion ?? $t('unknown') }}</span>
                        </span>
                        <span aria-hidden="true">·</span>
                        <a
                            :href="changelogUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-0.5 font-medium text-accent-600 hover:text-accent-700"
                            :title="$t('If the changelog lists a newer version, its changes are not live on your installation yet.')"
                        >
                            {{ $t('Changelog') }}
                            <IconExternalLink class="size-3" aria-hidden="true" />
                        </a>
                    </div>
                </template>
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
import {IconExternalLink, IconSettings} from '@tabler/icons-vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import ToolbarHeader from '@/Artwork/Toolbar/ToolbarHeader.vue'
import BaseTabs from '@/Artwork/Tabs/BaseTabs.vue'
import {changelogManualPath, manualUrl} from '@/Helper/manualLinks.js'
import {usePermission} from '@/Composeables/Permission.js'
import {
    TOOL_SETTING_FALLBACK,
    buildToolSettingTabs,
    resolveToolSettingHeading,
} from '@/Pages/ToolSettings/toolSettingTabs.js'

/**
 * Gemeinsamer Kopf der Tool-Einstellungen: Titel, Beschreibung, installierte Version, Aktionen
 * und Reiter. Ohne `title`/`description` zeigt der Kopf die Texte des aktiven Reiters.
 */
defineOptions({name: 'ToolSettingsHeader'})

const props = defineProps({
    /** Übersetzungsschlüssel oder bereits übersetzter Text */
    title: {type: String, default: ''},
    description: {type: String, default: ''},
})

const {t, locale} = useI18n()
const page = usePage()
const {canAny, hasAdminRole} = usePermission(page.props)

// Reiter ohne Recht führen auf eine 403-Seite und werden deshalb ausgeblendet
const tabs = computed(() => buildToolSettingTabs(
    (pattern) => route().current(pattern),
    (permissions) => hasAdminRole() || canAny(permissions),
    (routeName) => route(routeName),
    page.props.ai?.visible === true,
))

const heading = computed(() => resolveToolSettingHeading(tabs.value, props))

// Browser-Titel: „Tooleinstellungen - <Reiter>“
const pageTitle = computed(() => {
    const area = t(TOOL_SETTING_FALLBACK.title)
    const title = t(heading.value.title)
    return title && title !== area ? area + ' - ' + title : area
})

const artworkVersion = computed(() => page.props.artworkVersion ?? null)
const changelogUrl = computed(() => manualUrl(changelogManualPath(artworkVersion.value), locale.value))
</script>
