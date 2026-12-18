<template>
    <ProjectSettingsHeader
        title="Project creation"
        description="Control which fields the project creation dialog asks for and which of them are mandatory."
    >
        <SettingsGuideBanner
            class="mb-4"
            variant="static"
            title="How does this area work?"
            :paragraphs="[
                'The switches under “Fields in the creation dialog” decide which optional fields are offered when a project is created.',
                'The rules apply to the whole instance. Every switch on this tab is saved immediately.',
            ]"
        />
        <ReadOnlyNotice v-if="!canEdit" class="mb-4" permission="Project settings" />

        <div class="space-y-4 pb-8">
            <SettingsCard
                :title="$t('Fields in the creation dialog')"
                :description="$t('Switch on the fields that should be offered when a project is created.')"
            >
                <div class="divide-y divide-border-subtle">
                    <div v-for="entry in CREATION_FIELD_SWITCHES" :key="entry.field" class="py-4 first:pt-0 last:pb-0">
                        <ArtworkBaseToggle
                            :id="'project-creation-' + entry.field"
                            :model-value="settings[entry.field]"
                            :label="$t(entry.label)"
                            :description="$t(entry.description)"
                            :disabled="!canEdit || savingField !== null"
                            @update:model-value="saveSwitch(entry.field, $event)"
                        />
                        <p v-if="entry.hint" class="mt-1 max-w-3xl text-xs text-text-subtle">{{ $t(entry.hint) }}</p>
                        <p v-if="errors[entry.field]" class="mt-1 text-[11.5px] text-danger" role="alert">
                            {{ errors[entry.field] }}
                        </p>
                    </div>
                </div>
            </SettingsCard>

            <SettingsCard
                :title="$t('Rules')"
                :description="$t('These switches apply to the whole instance and are saved immediately.')"
            >
                <div class="divide-y divide-border-subtle">
                    <div v-for="entry in CREATION_RULE_SWITCHES" :key="entry.field" class="py-4 first:pt-0 last:pb-0">
                        <ArtworkBaseToggle
                            :id="'project-creation-' + entry.field"
                            :model-value="settings[entry.field]"
                            :label="$t(entry.label)"
                            :description="$t(entry.description)"
                            :disabled="!canEdit || savingField !== null"
                            @update:model-value="saveSwitch(entry.field, $event)"
                        />
                        <p v-if="errors[entry.field]" class="mt-1 text-[11.5px] text-danger" role="alert">
                            {{ errors[entry.field] }}
                        </p>
                    </div>
                </div>
            </SettingsCard>
        </div>
    </ProjectSettingsHeader>
</template>

<script setup>
import {computed, ref, watch} from 'vue'
import {router, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ProjectSettingsHeader from '@/Pages/Settings/Components/ProjectSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import ReadOnlyNotice from '@/Artwork/Feedback/ReadOnlyNotice.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import {usePermission} from '@/Composeables/Permission.js'
import {showAppToast, toastValidationErrors} from '@/Helper/appToast.js'
import {
    CREATION_FIELD_SWITCHES,
    CREATION_RULE_SWITCHES,
    normalizeCreationSettings,
    withSwitch,
} from '@/Pages/Settings/ProjectSettingComponents/projectCreationSettings.js'

/**
 * Projekt-Einstellungen, Reiter „Projekterstellung“: Schalter speichern sofort, bei einem Fehler
 * springt der Schalter zurück und der Fehler steht am Schalter und in einer Meldung.
 */
defineOptions({name: 'ProjectCreationSettings'})

const props = defineProps({
    createSettings: {type: Object, default: () => ({})},
})

const {t} = useI18n()
const {can, hasAdminRole} = usePermission(usePage().props)
const canEdit = computed(() => hasAdminRole() || can('change project settings'))

const settings = ref(normalizeCreationSettings(props.createSettings))
watch(() => props.createSettings, (value) => {
    settings.value = normalizeCreationSettings(value)
})

const savingField = ref(null)
const errors = ref({})

function saveSwitch(field, value) {
    if (savingField.value !== null) return
    const previous = {...settings.value}
    let saved = false
    settings.value = withSwitch(settings.value, field, value)
    errors.value = {}

    router.patch(route('project_settings.update'), settings.value, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            savingField.value = field
        },
        onSuccess: () => {
            saved = true
            showAppToast('success', t('Setting saved'))
        },
        onError: (serverErrors) => {
            errors.value = serverErrors ?? {}
            toastValidationErrors(serverErrors, 'The setting could not be saved.')
        },
        // Abgelehnt oder nicht angekommen: der Schalter zeigt wieder den gespeicherten Stand
        onFinish: () => {
            savingField.value = null
            if (!saved) {
                settings.value = previous
            }
        },
    })
}
</script>
