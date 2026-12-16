<template>
    <ToolSettingsHeader>
        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.tool.file-settings"
            title="How does this area work?"
            :paragraphs="[
                'For each application area you define which file types may be uploaded and how large a file may be. Both limits are enforced server-side on every upload.',
                'The maximum possible limit is additionally restricted by the server configuration (e.g. nginx client_max_body_size, PHP upload_max_filesize/post_max_size).',
                'Changes are saved automatically.',
            ]"
        />
        <ReadOnlyNotice v-if="!canEdit" class="mb-4" permission="Tool settings" />
        <!-- Transparenz über die Serverobergrenze (Abnahme RG-04): PHP-Limit ist auslesbar,
             nginx kann zusätzlich begrenzen -->
        <div
            v-if="serverUploadLimitMb"
            class="mb-4 flex items-start gap-x-2 rounded-lg border border-info-border bg-info-surface/70 px-3 py-2 text-xs text-text-muted"
        >
            <IconInfoCircle stroke-width="1.5" class="mt-0.5 size-4 shrink-0 text-info" aria-hidden="true" />
            <span>
                {{ $t('With the current server settings a maximum of {0} MB per file is possible. If you need larger uploads, ask your IT to raise the server limits first.', [serverUploadLimitMb]) }}
            </span>
        </div>

        <div class="space-y-4 pb-8">
            <SettingsCard
                v-for="area in areaList"
                :key="area.name"
                :title="$t(area.name)"
                :description="$t(AREA_DESCRIPTIONS[area.name] ?? '')"
            >
                <div class="grid max-w-4xl grid-cols-1 gap-6 lg:grid-cols-2">
                    <div>
                        <ArtworkBaseListbox
                            :model-value="selectedOptions(area)"
                            :items="optionsFor(area)"
                            multiple
                            label="Allowed file types"
                            placeholder="Select file types"
                            :selected-formatter="selectionSummary"
                            :disabled="!canEdit || savingArea !== null"
                            @update:model-value="saveFileTypes(area, $event)"
                        />
                        <ul v-if="area.fileTypes.length > 0" class="mt-2 flex flex-wrap gap-1.5">
                            <li v-for="fileType in area.fileTypes" :key="fileType.name">
                                <BaseChip>
                                    {{ fileTypeLabel(fileType.name) }}
                                    <button
                                        v-if="canEdit"
                                        type="button"
                                        class="-mr-1 rounded-full p-0.5 text-text-subtle hover:bg-danger-surface hover:text-danger disabled:cursor-not-allowed disabled:opacity-40"
                                        :aria-label="$t('Remove file type') + ': ' + fileTypeLabel(fileType.name)"
                                        :disabled="savingArea !== null"
                                        v-tooltip.top="{ value: $t('Remove file type'), class: 'aw-tooltip' }"
                                        @click="removeFileType(area, fileType.name)"
                                    >
                                        <IconX class="size-3.5" stroke-width="1.5" aria-hidden="true" />
                                    </button>
                                </BaseChip>
                            </li>
                        </ul>
                        <p v-else class="mt-2 text-xs text-warning">
                            {{ $t('No file type is allowed: uploads in this area are rejected.') }}
                        </p>
                        <p v-if="errors[area.name]?.fileTypes" class="mt-1 text-[11.5px] text-danger" role="alert">
                            {{ errors[area.name].fileTypes }}
                        </p>
                    </div>

                    <div>
                        <label
                            :for="'file-size-input-' + area.name"
                            class="mb-1 block font-lexend text-xs font-medium text-text"
                        >
                            {{ $t('Max file size in MB') }}
                        </label>
                        <div class="flex items-start gap-x-4">
                            <!-- Regler ändert beim Ziehen nur den Entwurf, gespeichert wird beim Loslassen -->
                            <input
                                type="range"
                                class="mt-2 w-full cursor-pointer accent-accent-600 disabled:cursor-not-allowed"
                                :min="MIN_FILE_SIZE_MB"
                                :max="MAX_FILE_SIZE_MB"
                                step="1"
                                :value="parseFileSize(drafts[area.name]) ?? area.fileSize"
                                :aria-label="$t('Max file size in MB') + ': ' + $t(area.name)"
                                :disabled="!canEdit || savingArea !== null"
                                @input="drafts[area.name] = Number($event.target.value)"
                                @change="saveFileSize(area)"
                            >
                            <BaseInput
                                :id="'file-size-input-' + area.name"
                                v-model="drafts[area.name]"
                                type="number"
                                label="MB"
                                :show-label="false"
                                without-translation
                                :min="MIN_FILE_SIZE_MB"
                                :max="MAX_FILE_SIZE_MB"
                                :step="1"
                                class="!w-28 shrink-0"
                                :show-loading="savingArea === area.name"
                                :disabled="!canEdit || savingArea !== null"
                                @focusout="saveFileSize(area)"
                                @keydown.enter="$event.target.blur()"
                            />
                        </div>
                        <p v-if="errors[area.name]?.fileSize" class="mt-1 text-[11.5px] text-danger" role="alert">
                            {{ errors[area.name].fileSize }}
                        </p>
                        <p class="mt-1 text-xs text-text-subtle">
                            {{ $t('Allowed: {0} to {1} MB per file.', [MIN_FILE_SIZE_MB, MAX_FILE_SIZE_MB]) }}
                            {{ $t('The value is saved when you leave the field.') }}
                        </p>
                        <!-- Eingestellter Wert liegt über der Serverobergrenze: greift erst nach IT-Anpassung -->
                        <p
                            v-if="serverUploadLimitMb && area.fileSize > serverUploadLimitMb"
                            class="mt-1 flex items-start gap-x-1 text-xs text-warning"
                        >
                            <IconAlertTriangle stroke-width="1.5" class="size-4 shrink-0" aria-hidden="true" />
                            {{ $t('The server currently only accepts up to {0} MB — values above this only take effect after your IT raises the server limits.', [serverUploadLimitMb]) }}
                        </p>
                    </div>
                </div>
            </SettingsCard>
        </div>
    </ToolSettingsHeader>
</template>

<script setup>
import {computed, reactive, ref, watch} from 'vue'
import {router, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import {IconAlertTriangle, IconInfoCircle, IconX} from '@tabler/icons-vue'
import ToolSettingsHeader from '@/Pages/ToolSettings/ToolSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import ReadOnlyNotice from '@/Artwork/Feedback/ReadOnlyNotice.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import ArtworkBaseListbox from '@/Artwork/Listbox/ArtworkBaseListbox.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseChip from '@/Artwork/Chips/BaseChip.vue'
import {usePermission} from '@/Composeables/Permission.js'
import {showAppToast, toastValidationErrors} from '@/Helper/appToast.js'
import {
    MAX_FILE_SIZE_MB,
    MIN_FILE_SIZE_MB,
    areaErrors,
    cloneArea,
    fileTypesFromSelection,
    parseFileSize,
    selectableFileTypes,
} from '@/Pages/System/FileSettings/fileSettings.js'

/**
 * Tool-Einstellungen, Reiter „Datei-Einstellungen“: jede Änderung speichert sofort (Dateitypen bei der
 * Auswahl, die Größe beim Verlassen des Feldes bzw. Loslassen des Reglers). Lehnt der Server ab, springt
 * der Bereich auf den gespeicherten Stand zurück und der Fehler steht am Feld und in einer Meldung.
 */
defineOptions({name: 'FileSettingsIndex'})

const props = defineProps({
    areas: {type: [Array, Object], required: true},
    imageFileTypes: {type: [Array, Object], required: true},
    otherFileTypes: {type: [Array, Object], required: true},
    brandingFileTypes: {type: [Array, Object], required: true},
})

const AREA_DESCRIPTIONS = {
    project: 'Applies to files uploaded in projects.',
    room: 'Applies to files uploaded for rooms.',
    branding: 'Applies to the logos and the login illustration in the Branding tab.',
    contract: 'Applies to contract documents.',
}

const {t} = useI18n()
const page = usePage()
const {can, hasAdminRole} = usePermission(page.props)
const canEdit = computed(() => hasAdminRole() || can('change tool settings'))

// Effektives PHP-Upload-Limit des Servers (geteilte Inertia-Prop; nginx kann zusätzlich begrenzen)
const serverUploadLimitMb = computed(() => page.props.server_upload_limit_mb ?? null)

const areaList = ref(Object.values(props.areas).map(cloneArea))
// Entwurf der Dateigröße je Bereich: Regler und Zahlenfeld teilen sich den Wert
const drafts = reactive(Object.fromEntries(areaList.value.map((area) => [area.name, area.fileSize])))
const errors = ref({})
const savingArea = ref(null)

watch(() => props.areas, (areas) => {
    if (savingArea.value !== null) return
    areaList.value = Object.values(areas).map(cloneArea)
    areaList.value.forEach((area) => {
        drafts[area.name] = area.fileSize
    })
})

function fileTypeLabel(fileType) {
    return fileType === '*' ? t('All file types') : fileType
}

function optionsFor(area) {
    return selectableFileTypes(area, props).map((option) => ({...option, name: fileTypeLabel(option.id)}))
}

function selectedOptions(area) {
    const selected = area.fileTypes.map((fileType) => fileType.name)
    return optionsFor(area).filter((option) => selected.includes(option.id))
}

function selectionSummary(selection) {
    return t('1 file type selected | {count} file types selected', {count: selection.length}, selection.length)
}

function saveFileTypes(area, selection) {
    save(area, {fileTypes: fileTypesFromSelection(selection)})
}

function removeFileType(area, fileType) {
    save(area, {fileTypes: area.fileTypes.filter((entry) => entry.name !== fileType)})
}

function saveFileSize(area) {
    if (savingArea.value !== null) return
    const fileSize = parseFileSize(drafts[area.name])
    if (fileSize === null) {
        errors.value = {
            ...errors.value,
            [area.name]: {
                ...(errors.value[area.name] ?? {}),
                fileSize: t('Please enter a whole number between {min} and {max}.', {
                    min: MIN_FILE_SIZE_MB,
                    max: MAX_FILE_SIZE_MB,
                }),
            },
        }
        return
    }
    drafts[area.name] = fileSize
    if (fileSize === area.fileSize) {
        errors.value = {...errors.value, [area.name]: {...(errors.value[area.name] ?? {}), fileSize: ''}}
        return
    }
    save(area, {fileSize})
}

function save(area, changes) {
    if (savingArea.value !== null || !canEdit.value) return
    const previous = cloneArea(area)
    let saved = false
    Object.assign(area, changes)
    errors.value = {...errors.value, [area.name]: {}}
    savingArea.value = area.name

    router.put(route('tool.file-settings.store'), {data: cloneArea(area)}, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            saved = true
            showAppToast('success', t('Setting saved'))
        },
        onError: (serverErrors) => {
            errors.value = {...errors.value, [area.name]: areaErrors(serverErrors)}
            toastValidationErrors(serverErrors, 'The setting could not be saved.')
        },
        // Abgelehnt oder nicht angekommen: der Bereich zeigt wieder den gespeicherten Stand
        onFinish: () => {
            savingArea.value = null
            if (!saved) {
                Object.assign(area, previous)
                drafts[area.name] = previous.fileSize
            }
        },
    })
}
</script>
