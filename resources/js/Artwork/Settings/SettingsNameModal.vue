<template>
    <ArtworkBaseModal :title="title" :description="description" modal-size="sm:max-w-md" @close="$emit('close')">
        <form :id="formId" class="space-y-4" @submit.prevent="submit">
            <div class="flex items-end gap-3">
                <ColorPickerComponent v-if="withColor" :color="color" @update-color="color = $event" />
                <BaseInput
                    :id="formId + '-name'"
                    v-model="name"
                    :label="nameLabel"
                    required
                    :error="nameError"
                />
            </div>
            <slot :name-value="name" />
        </form>
        <template #footer>
            <BaseUIButton label="Cancel" is-cancel-button hide-icon :disabled="processing" @click="$emit('close')" />
            <BaseUIButton
                variant="primary"
                type="submit"
                :form="formId"
                label="Save"
                icon="IconCheck"
                :disabled="!canSave"
                :processing="processing"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed, nextTick, onMounted, ref} from 'vue'
import {useI18n} from 'vue-i18n'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import ColorPickerComponent from '@/Components/Globale/ColorPickerComponent.vue'
import {isDuplicateName} from '@/Artwork/Settings/settingsList.js'

/**
 * Dialog für Stammdaten mit Name und optionaler Farbe: Dublettenprüfung, Fehler am Feld,
 * Ladezustand, Enter speichert. `title`, `description` und `nameLabel` sind Übersetzungsschlüssel.
 */
defineOptions({name: 'SettingsNameModal'})

const props = defineProps({
    title: {type: String, required: true},
    description: {type: String, default: ''},
    nameLabel: {type: String, default: 'Name'},
    initialName: {type: String, default: ''},
    withColor: {type: Boolean, default: false},
    initialColor: {type: String, default: '#3073AE'},
    /** Namen der übrigen Einträge für die Dublettenprüfung */
    otherNames: {type: Array, default: () => []},
    /** Fehlermeldung des Servers zum Namen */
    error: {type: String, default: ''},
    processing: {type: Boolean, default: false},
    maxLength: {type: Number, default: 255},
})

const emit = defineEmits(['save', 'close'])

const {t} = useI18n()
const formId = `settings-name-${Math.random().toString(36).slice(2, 9)}`
const name = ref(props.initialName)
const color = ref(props.initialColor)

const duplicate = computed(() => isDuplicateName(props.otherNames, name.value))
const nameError = computed(() => {
    if (duplicate.value) return t('An entry with this name already exists.')
    if (name.value.length > props.maxLength) return t('The name is too long.')
    return props.error
})
const canSave = computed(() => name.value.trim() !== '' && !duplicate.value && name.value.length <= props.maxLength)

onMounted(() => nextTick(() => document.getElementById(formId + '-name')?.focus()))

function submit() {
    if (!canSave.value || props.processing) return
    emit('save', {name: name.value.trim(), color: color.value})
}
</script>
