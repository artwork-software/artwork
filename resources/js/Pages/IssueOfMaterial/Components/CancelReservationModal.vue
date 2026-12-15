<template>
    <ArtworkBaseModal
        :title="$t('Cancel reservation')"
        :description="$t('The reservation of {name} is removed and the articles are free again.', { name: rental.external_name || rental.name })"
        modal-size="sm:max-w-lg"
        @close="$emit('close')"
    >
        <form id="cancel-reservation-form" class="space-y-4" @submit.prevent="submit">
            <dl class="rounded-md border border-border-subtle bg-surface-sunken p-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-text-muted">{{ $t('Period') }}</dt>
                    <dd class="tabular-nums text-text">{{ rental.issue_date_formatted }} – {{ rental.return_date_formatted }}</dd>
                </div>
                <div class="mt-1 flex justify-between gap-4">
                    <dt class="text-text-muted">{{ $t('Articles') }}</dt>
                    <dd class="text-right text-text">{{ articleSummary }}</dd>
                </div>
            </dl>
            <template v-if="rental.shop_request_notifiable">
                <BaseTextarea
                    id="cancel-reservation-reason"
                    v-model="reason"
                    :label="$t('Reason (optional)')"
                    without-translation
                    :rows="3"
                />
                <BaseCheckbox
                    id="cancel-reservation-notify"
                    v-model="notify"
                    :label="$t('Inform the requester by e-mail')"
                    :description="$t('The e-mail contains the reason. The status link of the request then shows the cancellation.')"
                />
            </template>
            <p v-if="rental.paid_at" class="rounded-md border border-warning-border bg-warning-surface p-3 text-sm text-warning" role="alert">
                {{ $t('This rental carries a paid note. Refund the amount outside of artwork.') }}
            </p>
            <p v-if="error" class="text-sm text-danger" role="alert">{{ error }}</p>
        </form>

        <template #footer>
            <BaseUIButton is-cancel-button hide-icon label="Keep reservation" use-translation :disabled="busy" @click="$emit('close')" />
            <BaseUIButton
                type="submit"
                form="cancel-reservation-form"
                variant="danger"
                icon="IconCalendarX"
                label="Cancel reservation"
                use-translation
                :processing="busy"
                :disabled="busy"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseTextarea from '@/Artwork/Inputs/BaseTextarea.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import { failedRequestMessage } from '@/Helper/appToast'

defineOptions({ name: 'CancelReservationModal' })

const props = defineProps({
    rental: { type: Object, required: true },
})
const emit = defineEmits(['close'])

const articleSummary = computed(() => (props.rental.articles ?? [])
    .map((article) => `${article.pivot?.quantity ?? 1} × ${article.name}`)
    .join(', '))
const reason = ref('')
// wer über den Shop mit E-Mail angefragt hat, erfährt in der Regel von der Absage
const notify = ref(!!props.rental.shop_request_notifiable)
const busy = ref(false)
const error = ref('')

const submit = async () => {
    busy.value = true
    error.value = ''
    try {
        await axios.post(route('extern-issue-of-material.cancel-reservation', props.rental.id), {
            reason: reason.value,
            notify_requester: notify.value,
        }, { skipErrorToast: true })
        router.reload()
        emit('close')
    } catch (requestError) {
        error.value = failedRequestMessage(requestError)
    } finally {
        busy.value = false
    }
}
</script>
