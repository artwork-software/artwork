<template>
    <AppLayout :title="$t('Standard values')">
        <EventSettingHeader
            title="Standard values"
            description="Set what is pre-filled when an event is created and how events behave in general."
        >
            <SettingsGuideBanner
                class="mb-4"
                storage-key="settings-guide.event.standard-values"
                title="How does this area work?"
                :paragraphs="[
                    'Everything on this tab is only a default: the values pre-fill the form when an event is created and can be changed there at any time.',
                    'Existing events are not affected. Default values are saved with the Save button, the switches under Behaviour take effect immediately.',
                ]"
            />

            <div class="space-y-4">
                <!-- Standardwerte: ein Formular mit einem Speichern-Knopf -->
                <SettingsCard
                    :title="$t('Default values for new events')"
                    :description="$t('These values are pre-filled when you create an event. They can be changed in every event.')"
                >
                    <form id="standardEventValuesForm" class="max-w-xl space-y-5" novalidate @submit.prevent="saveDefaults">
                        <div>
                            <BaseInput
                                id="event_time_length_minutes"
                                v-model="form.event_time_length_minutes"
                                type="number"
                                label="Default event duration (minutes)"
                                :min="DURATION_MIN"
                                :max="DURATION_MAX"
                                required
                                :error="form.errors.event_time_length_minutes ?? ''"
                                @update:model-value="form.clearErrors('event_time_length_minutes')"
                            />
                            <p class="mt-1 text-xs text-text-subtle">
                                {{ $t('The default event duration specified here will be preselected when you create an event in artwork.') }}
                                {{ $t('Allowed are {min} to {max} minutes.', {min: DURATION_MIN, max: DURATION_MAX}) }}
                            </p>
                        </div>

                        <div>
                            <BaseInput
                                id="event_start_time"
                                v-model="form.event_start_time"
                                type="time"
                                label="Default start time"
                                required
                                :error="form.errors.event_start_time ?? ''"
                                @update:model-value="form.clearErrors('event_start_time')"
                            />
                            <p class="mt-1 text-xs text-text-subtle">
                                {{ $t('The default start time determines which time should be prefilled when you create a new event in artwork.') }}
                            </p>
                        </div>

                        <div>
                            <BaseCheckbox
                                id="event_all_day_default"
                                v-model="form.event_all_day_default"
                                :label="$t('Full day as default')"
                                :description="$t('If activated, the Full day checkbox is preselected when creating a new event.')"
                            />
                            <p v-if="form.errors.event_all_day_default" class="mt-1 text-[11.5px] text-danger">
                                {{ form.errors.event_all_day_default }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-border-subtle pt-4">
                            <span v-if="form.isDirty" class="mr-auto text-xs text-text-subtle" role="status">
                                {{ $t('Unsaved changes') }}
                            </span>
                            <BaseUIButton
                                variant="ghost"
                                hide-icon
                                label="Discard"
                                :disabled="!form.isDirty || form.processing"
                                @click="discardDefaults"
                            />
                            <BaseUIButton
                                type="submit"
                                form="standardEventValuesForm"
                                variant="primary"
                                icon="IconDeviceFloppy"
                                label="Save"
                                :processing="form.processing"
                                :disabled="!form.isDirty || form.processing"
                            />
                        </div>
                    </form>
                </SettingsCard>

                <!-- Verhalten: Schalter speichern sofort -->
                <SettingsCard
                    :title="$t('Behaviour')"
                    :description="$t('These switches apply to the whole instance and are saved immediately.')"
                >
                    <div class="divide-y divide-border-subtle">
                        <div class="pb-5">
                            <ArtworkBaseToggle
                                id="enable_admission"
                                :model-value="enableAdmission"
                                :label="$t('Admission')"
                                :description="$t('Would you like to use the ‘Admission’ field for events in {0}?', [pageTitle])"
                                :disabled="savingSwitch === 'enable_admission'"
                                @update:model-value="toggleAdmission"
                            />
                            <SettingsGuideBanner
                                class="mt-4"
                                variant="static"
                                title="Where the admission time appears"
                                :paragraphs="[
                                    'When the field is active, an optional admission time can be entered in the event creation form and in bulk editing. It refers to the start day of the event.',
                                    'The admission time is shown on event tiles in the calendar and the shift plan. Users can hide it via the calendar display settings.',
                                ]"
                            />
                        </div>

                        <div class="pt-5">
                            <ArtworkBaseToggle
                                id="always_direct_booking"
                                :model-value="alwaysDirectBooking"
                                :label="$t('Events always bookable directly')"
                                :description="$t('If active, there are no room requests and no event verification. Everyone who may create events books directly in the calendar and in the planning calendar.')"
                                :disabled="savingSwitch === 'always_direct_booking'"
                                @update:model-value="toggleDirectBooking"
                            />
                            <SettingsGuideBanner
                                class="mt-4"
                                variant="static"
                                title="What the setting changes"
                                :paragraphs="[
                                    'The menu item \'Event Verifications\' disappears for everyone. The event dialog never switches to request mode; planned events are confirmed as fixed events without a verification step.',
                                    'The room settings \'Can be booked by anyone\' and \'Authorized to request\' as well as the permissions \'Request room occupancy\', \'Plan events directly\' (direct booking part) and \'Plan directly in the planning calendar\' have no effect while the setting is active. The permissions page marks them accordingly. Room admins can still edit other people\'s events in their rooms.',
                                    'When you switch the setting on, all open room requests are accepted and all open verification requests are approved. You are asked to confirm this first.',
                                ]"
                            />
                        </div>
                    </div>
                </SettingsCard>
            </div>

            <!-- Warnung vor dem Einschalten: Altbestand wird übernommen -->
            <ArtworkBaseModal
                v-if="showDirectBookingConfirm"
                title="Events always bookable directly"
                modal-size="sm:max-w-xl"
                @close="cancelDirectBooking"
            >
                <div class="space-y-4 text-sm text-text">
                    <p>{{ $t('From now on there are no room requests and no event verification. Everyone who may create events books directly.') }}</p>
                    <div class="rounded-lg border border-warning-border bg-warning-surface px-3 py-2 text-warning">
                        <p class="font-semibold">{{ $t('Existing requests will be accepted when you switch on the setting:') }}</p>
                        <ul class="mt-1 list-disc pl-5">
                            <li>{{ $t('{0} open room requests become firmly booked events.', [openRoomRequestsCount]) }}</li>
                            <li>{{ $t('{0} planned events with an open verification request become fixed events.', [pendingVerificationsCount]) }}</li>
                        </ul>
                        <p class="mt-1">{{ $t('This is written to the event history but sends no notifications. It cannot be undone by switching the setting off again.') }}</p>
                    </div>
                </div>
                <template #footer>
                    <BaseUIButton variant="ghost" hide-icon label="Cancel" @click="cancelDirectBooking" />
                    <BaseUIButton variant="primary" hide-icon label="Switch on and accept requests" @click="confirmDirectBooking" />
                </template>
            </ArtworkBaseModal>
        </EventSettingHeader>
    </AppLayout>
</template>

<script setup>
import {computed, ref} from 'vue'
import {router, useForm, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import AppLayout from '@/Layouts/AppLayout.vue'
import EventSettingHeader from '@/Pages/Settings/EventSettingComponents/EventSettingHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseCheckbox from '@/Artwork/Inputs/BaseCheckbox.vue'
import ArtworkBaseToggle from '@/Artwork/Toggles/ArtworkBaseToggle.vue'
import ArtworkBaseModal from '@/Artwork/Modals/ArtworkBaseModal.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import {useUnsavedChangesGuard} from '@/Composeables/useUnsavedChangesGuard.js'
import {showAppToast} from '@/Helper/appToast.js'
import {
    DURATION_MAX,
    DURATION_MIN,
    normalizeDefaults,
    validateDefaults,
} from '@/Pages/Settings/EventSettingComponents/standardEventValues.js'

const {t} = useI18n()
const page = usePage()

const pageTitle = computed(() => page.props.page_title)
const openRoomRequestsCount = computed(() => page.props.openRoomRequestsCount ?? 0)
const pendingVerificationsCount = computed(() => page.props.pendingVerificationsCount ?? 0)

// --- Standardwerte: ein Formular, ein Speichern-Knopf ------------------------------------
const form = useForm(normalizeDefaults(page.props))

useUnsavedChangesGuard(() => form.isDirty)

const CLIENT_ERROR_TEXTS = {
    event_time_length_minutes: 'Please enter a duration between 1 and 1440 minutes.',
    event_start_time: 'Please enter a valid time (HH:MM).',
}

function saveDefaults() {
    form.clearErrors()
    const invalidFields = validateDefaults(form.data())
    if (invalidFields.length > 0) {
        invalidFields.forEach((field) => form.setError(field, t(CLIENT_ERROR_TEXTS[field])))
        return
    }

    form
        .transform((data) => ({...data, event_time_length_minutes: Number(data.event_time_length_minutes)}))
        .patch(route('event.standard.values.update'), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                // Gespeicherter Stand wird zur neuen Ausgangslage (isDirty wieder false)
                const saved = normalizeDefaults(page.props)
                form.defaults(saved)
                form.reset()
            },
        })
}

function discardDefaults() {
    form.reset()
    form.clearErrors()
}

// --- Verhalten: Schalter speichern sofort, bei Fehler zurück auf den alten Stand ----------
const enableAdmission = ref(Boolean(page.props.event_admission_module))
const alwaysDirectBooking = ref(Boolean(page.props.event_direct_booking_only))
const savingSwitch = ref(null)
const showDirectBookingConfirm = ref(false)

function saveSwitch(field, state, value) {
    const previous = !value
    let saved = false
    state.value = value
    savingSwitch.value = field
    router.patch(route('event.standard.values.update'), {[field]: value}, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => { saved = true },
        onError: () => showAppToast('error', t('Failed to save')),
        onFinish: () => {
            if (!saved) state.value = previous
            savingSwitch.value = null
        },
    })
}

function toggleAdmission(value) {
    saveSwitch('enable_admission', enableAdmission, value)
}

// Einschalten erst nach Bestätigung (offene Raumanfragen und Verifizierungen werden übernommen),
// Ausschalten sofort
function toggleDirectBooking(value) {
    if (value) {
        alwaysDirectBooking.value = true
        showDirectBookingConfirm.value = true
        return
    }
    saveSwitch('always_direct_booking', alwaysDirectBooking, false)
}

function confirmDirectBooking() {
    showDirectBookingConfirm.value = false
    saveSwitch('always_direct_booking', alwaysDirectBooking, true)
}

function cancelDirectBooking() {
    showDirectBookingConfirm.value = false
    alwaysDirectBooking.value = false
}
</script>
