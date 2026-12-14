<template>
    <ArtworkBaseModal
        :title="$t('Move the return date')"
        :description="$t('The articles stay reserved until the new date. Bookings of other issues in the added period are checked.')"
        modal-size="sm:max-w-lg"
        @close="$emit('close')"
    >
        <form id="extend-rental-form" @submit.prevent="submit(false)">
            <BaseInput
                id="extend-return-date"
                v-model="returnDate"
                type="date"
                :min="issue.issue_date ? String(issue.issue_date).slice(0, 10) : undefined"
                :label="$t('New return date')"
                without-translation
                required
                :error="error"
            />
        </form>

        <div v-if="conflicts.length" class="mt-4 rounded-md border border-warning-border bg-warning-surface p-3 text-sm text-warning" role="alert">
            <p class="font-semibold">{{ $t('Not everything is free in the added period:') }}</p>
            <ul class="mt-1 list-disc pl-5">
                <li v-for="conflict in conflicts" :key="conflict.article_id">
                    {{ $t('{name}: {quantity} lent, only {available} free', { name: conflict.name, quantity: conflict.quantity, available: conflict.available }) }}
                </li>
            </ul>
        </div>

        <template #footer>
            <BaseUIButton is-cancel-button hide-icon label="Cancel" use-translation :disabled="busy" @click="$emit('close')" />
            <BaseUIButton
                v-if="conflicts.length"
                type="button"
                variant="danger"
                hide-icon
                label="Move anyway"
                use-translation
                :processing="busy"
                :disabled="busy"
                @click="submit(true)"
            />
            <BaseUIButton
                v-else
                type="submit"
                form="extend-rental-form"
                variant="primary"
                icon="IconCalendarPlus"
                label="Move return date"
                use-translation
                :processing="busy"
                :disabled="busy || !returnDate"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import { failedRequestMessage } from '@/Helper/appToast'

defineOptions({ name: 'ExtendRentalModal' })

const props = defineProps({
    issue: { type: Object, required: true },
})
const emit = defineEmits(['close'])

const returnDate = ref(props.issue.return_date ? String(props.issue.return_date).slice(0, 10) : '')
const conflicts = ref([])
const error = ref('')
const busy = ref(false)

// ein anderes Datum hat andere Engpässe
watch(returnDate, () => { conflicts.value = []; error.value = '' })

const submit = async (force) => {
    busy.value = true
    error.value = ''
    try {
        await axios.post(route('extern-issue-of-material.extend', props.issue.id), {
            return_date: returnDate.value,
            force,
        }, { skipErrorToast: true })
        router.reload()
        emit('close')
    } catch (requestError) {
        if (requestError?.response?.status === 409) {
            conflicts.value = requestError.response.data.conflicts ?? []
        } else {
            error.value = failedRequestMessage(requestError)
        }
    } finally {
        busy.value = false
    }
}
</script>
