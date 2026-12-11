<template>
    <ArtworkBaseModal
        :title="isEdit ? 'Edit global qualification' : 'Create global qualification'"
        :description="isEdit ? $t('Here you can edit the global qualification {0}.', [globalQualification.name]) : 'You can create a global qualification here.'"
        modal-size="sm:max-w-lg"
        @close="close"
    >
        <form :id="formId" @submit.prevent="save">
            <div class="flex items-start gap-4">
                <div class="mt-5 shrink-0">
                    <IconSelector :current-icon="globalQualificationForm.icon" @update:modelValue="addIconToForm" />
                </div>
                <div class="w-full">
                    <BaseInput
                        id="global-qualification-name"
                        v-model="globalQualificationForm.name"
                        label="Name of the global qualification"
                        required
                        :error="nameError"
                    />
                </div>
            </div>
            <p v-if="iconError" class="mt-2 text-xs text-danger">{{ iconError }}</p>
        </form>

        <template #footer>
            <BaseUIButton
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="globalQualificationForm.processing"
                @click="close"
            />
            <BaseUIButton
                variant="primary"
                type="submit"
                :form="formId"
                :label="isEdit ? 'Save' : 'Create'"
                icon="IconCheck"
                :disabled="!canSave"
                :processing="globalQualificationForm.processing"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed, ref} from 'vue'
import {useForm, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import IconSelector from '@/Components/Icon/IconSelector.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import {showAppToast} from '@/Helper/appToast.js'
import {isDuplicateName, namesExcept} from '@/Artwork/Settings/settingsList.js'

const props = defineProps({
    globalQualification: {
        type: Object,
        required: false,
        default: () => ({
            id: null,
            name: '',
            icon: null,
        }),
    },
    /**
     * Namen der übrigen Qualifikationen für die Dublettenprüfung. Ohne Angabe nimmt der Dialog die
     * Liste aus den Seitendaten der Schicht-Einstellungen (`globalQualifications`).
     */
    otherNames: {type: Array, default: null},
})

const emit = defineEmits(['close'])

const {t} = useI18n()
const formId = 'global-qualification-form'
const isEdit = computed(() => !!props.globalQualification?.id)

const globalQualificationForm = useForm({
    id: props.globalQualification?.id ?? null,
    name: props.globalQualification?.name ?? '',
    icon: props.globalQualification?.icon ?? null,
})

// Fehlendes Symbol erst nach dem ersten Speicherversuch melden
const submitted = ref(false)

const knownNames = computed(() => {
    if (Array.isArray(props.otherNames)) return props.otherNames
    const all = usePage().props.globalQualifications
    return Array.isArray(all) ? namesExcept(all, props.globalQualification?.id ?? null) : []
})

const duplicate = computed(() => isDuplicateName(knownNames.value, globalQualificationForm.name))
const nameError = computed(() => {
    if (duplicate.value) return t('A qualification with this name already exists.')
    return globalQualificationForm.errors.name ?? ''
})
const iconError = computed(() => {
    if (submitted.value && !globalQualificationForm.icon) return t('Please choose an icon for the qualification.')
    return globalQualificationForm.errors.icon ?? ''
})

const canSave = computed(() => String(globalQualificationForm.name ?? '').trim() !== '' && !duplicate.value)

const addIconToForm = (iconName) => {
    globalQualificationForm.icon = iconName
    globalQualificationForm.clearErrors('icon')
}

function close() {
    if (globalQualificationForm.processing) return
    emit('close', false)
}

const save = () => {
    if (!canSave.value || globalQualificationForm.processing) return
    submitted.value = true
    if (!globalQualificationForm.icon) return

    const options = {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => {
            showAppToast('success', isEdit.value ? t('Qualification saved') : t('Qualification created'))
            emit('close', false)
        },
    }

    globalQualificationForm.transform((data) => ({...data, name: String(data.name ?? '').trim()}))

    if (isEdit.value) {
        globalQualificationForm.patch(
            route('global-qualification.update', {globalQualification: props.globalQualification.id}),
            options
        )
        return
    }
    globalQualificationForm.post(route('global-qualification.store'), options)
}
</script>
