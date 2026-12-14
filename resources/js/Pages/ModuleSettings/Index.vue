<template>
    <ToolSettingsHeader>
        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.tool.module-settings"
            title="How does this area work?"
            :paragraphs="[
                'Choose which modules appear in the main navigation. Unchecking a module hides its menu entry immediately — for all users.',
                'Hiding a module does not change any permissions: all data is kept and reappears as soon as you re-enable the module here.',
            ]"
        />

        <div class="pb-8">
            <SettingsCard
                :title="$t('Modules in the main navigation')"
                :description="$t('Every switch is saved immediately and applies to everyone.')"
                :count="switches.length"
            >
                <div v-if="switches.length > MODULE_SEARCH_THRESHOLD" class="mb-4 max-w-md">
                    <BaseInput
                        id="module-settings-search"
                        v-model="query"
                        label="Search modules"
                        :show-label="false"
                        :placeholder="$t('Search modules')"
                        is-small
                    />
                </div>

                <div v-if="visibleSwitches.length > 0" class="divide-y divide-border-subtle">
                    <div v-for="entry in visibleSwitches" :key="entry.menu" class="py-4 first:pt-0 last:pb-0">
                        <ArtworkBaseToggle
                            :id="'module-' + entry.menu"
                            :model-value="entry.enabled"
                            :label="$t(entry.menu)"
                            :description="entry.enabled ? $t('Visible in the main navigation') : $t('Hidden from the main navigation')"
                            :disabled="!canEdit || savingMenu !== null"
                            @update:model-value="saveSwitch(entry.menu, $event)"
                        />
                        <p v-if="errorMenu === entry.menu && errorText" class="mt-1 text-[11.5px] text-danger" role="alert">
                            {{ errorText }}
                        </p>
                    </div>
                </div>
                <SettingsListEmpty
                    v-else
                    :text="$t('No modules available.')"
                    :filtered-text="$t('No module matches your search.')"
                    :filtered="query.trim() !== ''"
                    @reset="query = ''"
                />
            </SettingsCard>
        </div>
    </ToolSettingsHeader>
</template>

<script setup>
import {computed, ref, watch} from 'vue'
import {router, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ToolSettingsHeader from '@/Pages/ToolSettings/ToolSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsListEmpty from '@/Artwork/Settings/SettingsListEmpty.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import {usePermission} from '@/Composeables/Permission.js'
import {showAppToast} from '@/Helper/appToast.js'
import {
    MODULE_SEARCH_THRESHOLD,
    filterModules,
    moduleSwitches,
    withModuleSwitch,
} from '@/Pages/ToolSettings/toolSettingsUx.js'

/**
 * Tool-Einstellungen, Reiter „Modul-Sichtbarkeiten“: Jeder Schalter speichert sofort. Lehnt der
 * Server ab oder kommt die Anfrage nicht an, springt der Schalter auf den gespeicherten Stand
 * zurück, und der Fehler steht am Schalter und in einer Meldung.
 */
defineOptions({name: 'ModuleSettingsIndex'})

const props = defineProps({
    moduleSettings: {type: Object, required: true},
})

const {t} = useI18n()
const {can, hasAdminRole} = usePermission(usePage().props)
const canEdit = computed(() => hasAdminRole() || can('change tool settings'))

const switches = ref(moduleSwitches(props.moduleSettings))
watch(() => props.moduleSettings, (value) => {
    switches.value = moduleSwitches(value)
})

const query = ref('')
const visibleSwitches = computed(() => filterModules(switches.value, query.value, t))

const savingMenu = ref(null)
const errorMenu = ref(null)
const errorText = ref('')

function saveSwitch(menu, enabled) {
    if (savingMenu.value !== null || !canEdit.value) return
    const previous = switches.value
    let saved = false
    switches.value = withModuleSwitch(switches.value, menu, enabled)
    errorMenu.value = null
    errorText.value = ''

    router.patch(route('tool.module-settings.update'), {menu, enabled}, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            savingMenu.value = menu
        },
        onSuccess: () => {
            saved = true
            showAppToast('success', t('Setting saved'))
        },
        onError: (errors) => {
            const first = Object.values(errors ?? {}).flat().find(Boolean)
            errorMenu.value = menu
            errorText.value = first || t('The setting could not be saved.')
            showAppToast('error', errorText.value)
        },
        // Abgelehnt oder nicht angekommen (auch 403/500): der Schalter zeigt wieder den gespeicherten Stand
        onFinish: () => {
            savingMenu.value = null
            if (!saved) {
                switches.value = previous
                if (errorMenu.value === null) {
                    errorMenu.value = menu
                    errorText.value = t('The setting could not be saved.')
                }
            }
        },
    })
}
</script>
