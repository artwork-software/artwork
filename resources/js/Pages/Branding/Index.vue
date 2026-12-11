<template>
    <ToolSettingsHeader>
        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.tool.branding"
            title="How does this area work?"
            :paragraphs="[
                'The big logo appears on the login page and in all email communication, the small logo in the app header, and the illustration on the login page.',
                'Every upload is saved automatically as soon as you select a file.',
            ]"
            footnote="Which file types are allowed and how large the files may be is defined in the File settings tab."
        />

        <div class="space-y-4 pb-8">
            <SettingsCard
                v-for="image in BRANDING_IMAGES"
                :key="image.field"
                :title="$t(image.title)"
                :description="$t(image.description)"
            >
                <template v-if="canEdit" #actions>
                    <BaseUIButton
                        variant="secondary"
                        icon="IconUpload"
                        :label="imageUrl(image) ? 'Replace image' : 'Select file'"
                        :processing="uploadingField === image.field"
                        :disabled="isBusy || !uploadPossible"
                        @click="openFileDialog(image.field)"
                    />
                    <SettingsRowAction
                        v-if="imageUrl(image)"
                        icon="IconTrash"
                        :label="$t(image.removeTitle)"
                        danger
                        :disabled="isBusy"
                        @click="imageToRemove = image"
                    />
                </template>

                <div
                    class="flex min-h-40 w-full max-w-md items-center justify-center rounded-md border-2 border-dashed bg-surface-sunken p-3 transition-colors"
                    :class="[
                        dragOverField === image.field ? 'border-accent-600' : 'border-border',
                        canEdit && uploadPossible && !isBusy ? 'cursor-pointer' : '',
                    ]"
                    :role="canEdit ? 'button' : undefined"
                    :tabindex="canEdit ? 0 : undefined"
                    :aria-label="canEdit ? $t(image.title) + ': ' + $t('Upload by click or drag & drop') : undefined"
                    :aria-describedby="'branding-hint-' + image.field"
                    @click="openFileDialog(image.field)"
                    @keydown.enter.prevent="openFileDialog(image.field)"
                    @keydown.space.prevent="openFileDialog(image.field)"
                    @dragover.prevent="onDragOver(image.field)"
                    @dragleave.prevent="dragOverField = null"
                    @drop.stop.prevent="onDrop(image.field, $event)"
                >
                    <img
                        v-if="imageUrl(image)"
                        :src="imageUrl(image)"
                        :alt="$t(image.title)"
                        class="max-h-48 w-auto max-w-full rounded-md object-contain"
                    >
                    <span v-else class="px-4 text-center text-sm text-text-subtle">
                        {{ canEdit
                            ? $t('No image of your own yet: the default image is used. Click or drop a file here.')
                            : $t('No image of your own yet: the default image is used.') }}
                    </span>
                    <input
                        :ref="(element) => setFileInput(image.field, element)"
                        type="file"
                        class="sr-only"
                        tabindex="-1"
                        aria-hidden="true"
                        :accept="acceptedTypes"
                        @click.stop
                        @change="onFileSelected(image.field, $event)"
                    >
                </div>

                <p :id="'branding-hint-' + image.field" class="mt-2 text-xs text-text-subtle">
                    {{ uploadPossible
                        ? $t('Allowed formats: {formats}. Maximum size: {size} MB.', {formats: formats, size: brandingUpload.maxFileSizeMb})
                        : $t('No image format is enabled for branding in the file settings.') }}
                </p>
                <p v-if="errors[image.field]" class="mt-1 text-[11.5px] text-danger" role="alert">
                    {{ errors[image.field] }}
                </p>
            </SettingsCard>
        </div>

        <ConfirmDeleteModal
            v-if="imageToRemove"
            :title="$t(imageToRemove.removeTitle)"
            :description="$t('Do you really want to remove this image? Afterwards the default image is used again.')"
            :button="$t('Remove')"
            :loading="removing"
            @delete="removeImage"
            @closed="closeRemoveDialog"
        />
    </ToolSettingsHeader>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ToolSettingsHeader from '@/Pages/ToolSettings/ToolSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import SettingsRowAction from '@/Artwork/Settings/SettingsRowAction.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import ConfirmDeleteModal from '@/Layouts/Components/ConfirmDeleteModal.vue'
import {usePermission} from '@/Composeables/Permission.js'
import {showAppToast} from '@/Helper/appToast.js'
import {
    BRANDING_IMAGES,
    acceptAttribute,
    brandingFileProblem,
    formatLabel,
} from '@/Pages/Branding/brandingUpload.js'

/**
 * Tool-Einstellungen, Reiter „Branding“: jedes Bild wird direkt nach der Auswahl hochgeladen. Die Seite
 * wartet auf die Antwort des Servers, zeigt Fehler am Bild und prüft Größe und Format schon vor dem Upload
 * gegen die Grenzen aus den Datei-Einstellungen.
 */
defineOptions({name: 'BrandingIndex'})

const props = defineProps({
    /** Grenzen aus den Datei-Einstellungen (Bereich Branding) */
    brandingUpload: {type: Object, default: () => ({maxFileSizeMb: 10, fileTypes: ['png', 'jpeg', 'jpg', 'webp']})},
})

const {t} = useI18n()
const page = usePage()
const {can, hasAdminRole} = usePermission(page.props)
const canEdit = computed(() => hasAdminRole() || can('change tool settings'))

const acceptedTypes = computed(() => acceptAttribute(props.brandingUpload.fileTypes))
const formats = computed(() => formatLabel(props.brandingUpload.fileTypes))
const uploadPossible = computed(() => acceptedTypes.value !== '')

const fileInputs = {}
const uploadingField = ref(null)
const dragOverField = ref(null)
const errors = ref({})
const imageToRemove = ref(null)
const removing = ref(false)
const isBusy = computed(() => uploadingField.value !== null || removing.value)

function imageUrl(image) {
    return page.props[image.pageProp] ?? null
}

function setFileInput(field, element) {
    if (element) {
        fileInputs[field] = element
    }
}

function openFileDialog(field) {
    if (!canEdit.value || isBusy.value || !uploadPossible.value) return
    fileInputs[field]?.click()
}

function onDragOver(field) {
    if (canEdit.value && !isBusy.value && uploadPossible.value) {
        dragOverField.value = field
    }
}

function onDrop(field, event) {
    dragOverField.value = null
    upload(field, event.dataTransfer?.files?.[0])
}

function onFileSelected(field, event) {
    const file = event.target.files?.[0]
    // Dieselbe Datei soll sich nach einem Fehler erneut auswählen lassen
    event.target.value = ''
    upload(field, file)
}

function problemMessage(problem) {
    switch (problem) {
        case 'size':
            return t('The file is too large. At most {size} MB are allowed.', {size: props.brandingUpload.maxFileSizeMb})
        case 'type':
            return t('This file format is not allowed. Allowed formats: {formats}.', {formats: formats.value})
        case 'no-types':
            return t('No image format is enabled for branding in the file settings.')
        default:
            return ''
    }
}

function firstError(serverErrors, field) {
    const message = serverErrors?.[field] ?? Object.values(serverErrors ?? {}).flat().find(Boolean)
    return Array.isArray(message) ? message[0] : (message ?? '')
}

function upload(field, file) {
    if (!canEdit.value || isBusy.value || !file) return

    const problem = brandingFileProblem(file, props.brandingUpload)
    if (problem) {
        const message = problemMessage(problem)
        errors.value = {...errors.value, [field]: message}
        showAppToast('error', message)
        return
    }

    errors.value = {...errors.value, [field]: ''}
    router.post(route('tool.branding.update'), {_method: 'PUT', [field]: file}, {
        forceFormData: true,
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            uploadingField.value = field
        },
        onSuccess: (response) => {
            showAppToast('success', response.props.flash?.success || t('Changes saved'))
        },
        onError: (serverErrors) => {
            const message = firstError(serverErrors, field) || t('The image could not be uploaded.')
            errors.value = {...errors.value, [field]: message}
            showAppToast('error', message)
        },
        onFinish: () => {
            uploadingField.value = null
        },
    })
}

function closeRemoveDialog() {
    if (!removing.value) {
        imageToRemove.value = null
    }
}

function removeImage() {
    if (removing.value || !imageToRemove.value) return
    const field = imageToRemove.value.field

    router.delete(route('tool.branding.destroy', {image: field}), {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            removing.value = true
        },
        onSuccess: (response) => {
            errors.value = {...errors.value, [field]: ''}
            showAppToast('success', response.props.flash?.success || t('Changes saved'))
        },
        onError: (serverErrors) => {
            showAppToast('error', firstError(serverErrors, field) || t('The image could not be removed.'))
        },
        onFinish: () => {
            removing.value = false
            imageToRemove.value = null
        },
    })
}
</script>
