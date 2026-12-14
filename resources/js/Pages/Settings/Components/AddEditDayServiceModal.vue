<template>
    <ArtworkBaseModal
        :title="dayServiceToEdit ? 'Day Service edit' : 'Day Service create'"
        :description="dayServiceToEdit ? '' : 'You can create a new day service here.'"
        modal-size="sm:max-w-xl"
        @close="closeModal"
    >
        <form id="dayServiceForm" novalidate @submit.prevent="createOrUpdate">
            <div class="flex items-end gap-3">
                <div class="rounded-full" :class="{ 'ring-2 ring-danger ring-offset-2': dayServiceForm.errors.icon }">
                    <IconSelector :current-icon="dayServiceForm.icon" @update:model-value="addIconToForm" />
                </div>
                <ColorPickerComponent :color="dayServiceForm.hex_color" @update-color="addColor" />
                <div class="w-full">
                    <BaseInput
                        id="dayServiceName"
                        v-model="dayServiceForm.name"
                        label="Name of the day service"
                        required
                        :error="nameError"
                        @update:model-value="dayServiceForm.clearErrors('name')"
                    />
                </div>
            </div>
            <p v-if="dayServiceForm.errors.icon" class="mt-2 text-[11.5px] text-danger">
                {{ dayServiceForm.errors.icon }}
            </p>
            <p v-if="dayServiceForm.errors.hex_color" class="mt-2 text-[11.5px] text-danger">
                {{ dayServiceForm.errors.hex_color }}
            </p>
        </form>
        <template #footer>
            <BaseUIButton
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="dayServiceForm.processing"
                @click="closeModal"
            />
            <BaseUIButton
                type="submit"
                form="dayServiceForm"
                variant="primary"
                :label="dayServiceToEdit ? 'Save' : 'Create'"
                :icon="dayServiceToEdit ? 'IconDeviceFloppy' : 'IconCirclePlus'"
                :processing="dayServiceForm.processing"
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
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import IconSelector from '@/Components/Icon/IconSelector.vue'
import ColorPickerComponent from '@/Components/Globale/ColorPickerComponent.vue'
import {isDuplicateName} from '@/Artwork/Settings/settingsList.js'
import {showAppToast} from '@/Helper/appToast.js'

/**
 * Dialog zum Anlegen und Bearbeiten eines Tagesdienstes: Dublettenprüfung, Fehler am Feld,
 * Ladezustand; schließt erst nach erfolgreichem Speichern.
 */
defineOptions({name: 'AddEditDayServiceModal'})

const props = defineProps({
    /** {id, name, icon, hex_color} oder null für einen neuen Tagesdienst */
    dayServiceToEdit: {type: Object, default: null},
    /** Namen der übrigen Tagesdienste für die Dublettenprüfung */
    otherNames: {type: Array, default: () => []},
})

const emit = defineEmits(['closed'])
const {t} = useI18n()

const dayServiceForm = useForm({
    id: props.dayServiceToEdit?.id ?? null,
    name: props.dayServiceToEdit?.name ?? '',
    icon: props.dayServiceToEdit?.icon ?? '',
    hex_color: props.dayServiceToEdit?.hex_color ?? '#0d6be3',
})

const duplicate = computed(() => isDuplicateName(props.otherNames, dayServiceForm.name))
const nameError = computed(() => duplicate.value
    ? t('An entry with this name already exists.')
    : (dayServiceForm.errors.name ?? ''))
const canSave = computed(() => String(dayServiceForm.name ?? '').trim() !== ''
    && !duplicate.value
    && !dayServiceForm.processing)

function addIconToForm(icon) {
    dayServiceForm.icon = icon
    dayServiceForm.clearErrors('icon')
}

function addColor(color) {
    dayServiceForm.hex_color = color
    dayServiceForm.clearErrors('hex_color')
}

function closeModal() {
    if (dayServiceForm.processing) return
    emit('closed', false)
}

function createOrUpdate() {
    if (!canSave.value) return
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showAppToast('success', t(props.dayServiceToEdit?.id ? 'Day service saved' : 'Day service created'))
            emit('closed', false)
        },
    }
    if (props.dayServiceToEdit?.id) {
        dayServiceForm.patch(route('day-service.update', {dayService: props.dayServiceToEdit.id}), options)
    } else {
        dayServiceForm.post(route('day-service.store'), options)
    }
}
</script>
