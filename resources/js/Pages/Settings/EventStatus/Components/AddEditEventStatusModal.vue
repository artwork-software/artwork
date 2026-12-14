<template>
    <ArtworkBaseModal
        :title="eventStatusToEdit ? 'Edit event status' : 'Create event status'"
        modal-size="sm:max-w-lg"
        @close="closeModal"
    >
        <form id="eventStatusForm" class="space-y-4" @submit.prevent="addOrUpdateEventStatus">
            <div class="flex items-end gap-x-4">
                <div class="shrink-0">
                    <ColorPickerComponent :color="eventStatus.color" @update-color="setColor" />
                </div>
                <div class="w-full">
                    <BaseInput
                        id="eventStatusName"
                        v-model="eventStatus.name"
                        label="Name"
                        required
                        :maxlength="255"
                        :error="nameError"
                        autofocus
                    />
                </div>
            </div>
            <p v-if="eventStatus.errors.color" class="text-xs text-danger">{{ eventStatus.errors.color }}</p>

            <div>
                <ArtworkBaseToggle
                    id="eventStatusDefault"
                    v-model="eventStatus.default"
                    label="Should this status be set as the default?"
                    use-translation
                    :disabled="defaultLocked"
                />
                <p v-if="defaultLocked" class="mt-1 text-xs text-text-subtle">
                    {{ $t(firstStatus
                        ? 'The first status is always the default status.'
                        : 'There is always one default status. Set another status as default instead.') }}
                </p>
                <p v-else-if="eventStatus.default" class="mt-1 text-xs text-text-subtle">
                    {{ $t('The previous default status loses this mark.') }}
                </p>
                <p v-if="eventStatus.errors.default" class="mt-1 text-xs text-danger">{{ eventStatus.errors.default }}</p>
            </div>
        </form>
        <template #footer>
            <BaseUIButton
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="eventStatus.processing"
                @click="closeModal"
            />
            <BaseUIButton
                type="submit"
                form="eventStatusForm"
                :label="eventStatusToEdit ? 'Save' : 'Create'"
                variant="primary"
                :icon="eventStatusToEdit ? 'IconDeviceFloppy' : 'IconCirclePlus'"
                :processing="eventStatus.processing"
                :disabled="!canSubmit"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import {computed} from 'vue'
import {useForm} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import ColorPickerComponent from '@/Components/Globale/ColorPickerComponent.vue'
import {isNewDuplicateName} from '@/Pages/Settings/EventType/eventSettingsLists.js'

defineOptions({name: 'AddEditEventStatusModal'})

const props = defineProps({
    eventStatusToEdit: {
        type: Object,
        required: false,
        default: null,
    },
    /** Namen der übrigen Status für die Dublettenprüfung */
    otherNames: {
        type: Array,
        default: () => [],
    },
    /** Es gibt noch keinen Status: der erste wird immer Standard */
    firstStatus: {
        type: Boolean,
        default: false,
    },
})

const emit = defineEmits(['closeModal'])

const {t} = useI18n()

const isCurrentDefault = Boolean(props.eventStatusToEdit?.default)

const eventStatus = useForm({
    id: props.eventStatusToEdit?.id ?? null,
    name: props.eventStatusToEdit?.name ?? '',
    color: props.eventStatusToEdit?.color ?? '#cccccc',
    default: props.eventStatusToEdit ? isCurrentDefault : props.firstStatus,
})

// Der Standard lässt sich nicht abwählen, nur auf einen anderen Status übertragen
const defaultLocked = computed(() => isCurrentDefault || (!props.eventStatusToEdit && props.firstStatus))

const isDuplicate = computed(() => (
    isNewDuplicateName(props.otherNames, eventStatus.name, props.eventStatusToEdit?.name ?? '')
))

const nameError = computed(() => (
    isDuplicate.value ? t('An event status with this name already exists.') : eventStatus.errors.name
))

const canSubmit = computed(() => (
    String(eventStatus.name ?? '').trim() !== '' && !isDuplicate.value && !eventStatus.processing
))

function closeModal() {
    emit('closeModal')
}

function setColor(color) {
    eventStatus.color = color
}

function addOrUpdateEventStatus() {
    if (!canSubmit.value) {
        return
    }
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            eventStatus.reset()
            closeModal()
        },
    }

    if (props.eventStatusToEdit) {
        eventStatus.patch(route('event_status.update', {eventStatus: eventStatus.id}), options)
        return
    }
    eventStatus.post(route('event_status.store'), options)
}
</script>
