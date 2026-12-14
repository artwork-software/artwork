<template>
    <ArtworkBaseModal
        :title="shiftGroup?.id ? 'Edit Shift Group' : 'Create Shift Group'"
        :description="shiftGroup?.id ? 'Edit the details of the shift group.' : 'Create a new shift group to categorize shifts.'"
        modal-size="sm:max-w-xl"
        @close="close"
    >
        <form id="shiftGroupForm" novalidate @submit.prevent="save">
            <div class="flex items-end gap-3">
                <IconSelector :current-icon="shiftGroupForm.icon" @update:model-value="setIcon" />
                <ColorPickerComponent :color="shiftGroupForm.color" @update-color="setColor" />
                <div class="w-full">
                    <BaseInput
                        id="shiftGroupName"
                        v-model="shiftGroupForm.name"
                        label="Name of the shift group"
                        required
                        :error="nameError"
                        @update:model-value="shiftGroupForm.clearErrors('name')"
                    />
                </div>
            </div>
            <p v-if="shiftGroupForm.errors.icon" class="mt-2 text-[11.5px] text-danger">{{ shiftGroupForm.errors.icon }}</p>
            <p v-if="shiftGroupForm.errors.color" class="mt-2 text-[11.5px] text-danger">{{ shiftGroupForm.errors.color }}</p>
        </form>
        <template #footer>
            <BaseUIButton
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="shiftGroupForm.processing"
                @click="close"
            />
            <BaseUIButton
                type="submit"
                form="shiftGroupForm"
                variant="primary"
                :label="shiftGroup?.id ? 'Save' : 'Create'"
                :icon="shiftGroup?.id ? 'IconDeviceFloppy' : 'IconCirclePlus'"
                :processing="shiftGroupForm.processing"
                :disabled="!canSave"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed} from 'vue'
import {useForm} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import IconSelector from '@/Components/Icon/IconSelector.vue'
import ColorPickerComponent from '@/Components/Globale/ColorPickerComponent.vue'
import {isDuplicateName} from '@/Artwork/Settings/settingsList.js'
import {showAppToast} from '@/Helper/appToast.js'

/**
 * Dialog zum Anlegen und Bearbeiten einer Schichtgruppe: Dublettenprüfung, Fehler am Feld,
 * Ladezustand; schließt erst nach erfolgreichem Speichern.
 */
defineOptions({name: 'CreateOrUpdateShiftGroupModal'})

const props = defineProps({
    shiftGroup: {
        type: Object,
        default: () => ({id: null, name: '', color: '#9E1C60', icon: null}),
    },
    /** Namen der übrigen Gruppen für die Dublettenprüfung */
    otherNames: {type: Array, default: () => []},
})

const emit = defineEmits(['close'])
const {t} = useI18n()

const shiftGroupForm = useForm({
    id: props.shiftGroup.id ?? null,
    name: props.shiftGroup.name ?? '',
    color: props.shiftGroup.color ?? '#9E1C60',
    icon: props.shiftGroup.icon ?? null,
})

const duplicate = computed(() => isDuplicateName(props.otherNames, shiftGroupForm.name))
const nameError = computed(() => duplicate.value
    ? t('An entry with this name already exists.')
    : (shiftGroupForm.errors.name ?? ''))
const canSave = computed(() => String(shiftGroupForm.name ?? '').trim() !== ''
    && !duplicate.value
    && !shiftGroupForm.processing)

function setIcon(iconName) {
    shiftGroupForm.icon = iconName
    shiftGroupForm.clearErrors('icon')
}

function setColor(color) {
    shiftGroupForm.color = color
    shiftGroupForm.clearErrors('color')
}

function close() {
    if (shiftGroupForm.processing) return
    emit('close')
}

function save() {
    if (!canSave.value) return
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showAppToast('success', t(shiftGroupForm.id ? 'Shift group saved' : 'Shift group created'))
            emit('close')
        },
    }
    if (shiftGroupForm.id) {
        shiftGroupForm.patch(route('shift-groups.update', {shiftGroup: shiftGroupForm.id}), options)
    } else {
        shiftGroupForm.post(route('shift-groups.store'), options)
    }
}
</script>
