<template>
    <ToolSettingsHeader>
        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.tool.communication-and-legal"
            title="How does this area work?"
            :paragraphs="[
                'The details on this page appear in system emails, on the login page and in generated PDFs.',
                'This tab is only saved when you click the save button.',
            ]"
        />
        <ReadOnlyNotice v-if="!canEdit" class="mb-4" permission="Tool settings" />

        <form id="communicationAndLegalForm" class="space-y-4 pb-8" novalidate @submit.prevent="save">
            <SettingsCard
                :title="$t('Organization')"
                :description="$t('Name of your organization and the title shown in the browser tab.')"
            >
                <div class="grid max-w-3xl grid-cols-1 gap-4 lg:grid-cols-2">
                    <BaseInput
                        id="page_title"
                        v-model="form.page_title"
                        label="Page Title"
                        :error="form.errors.page_title ?? ''"
                        :disabled="!canEdit"
                        @update:model-value="form.clearErrors('page_title')"
                    />
                    <BaseInput
                        id="businessName"
                        v-model="form.businessName"
                        label="Our Organization"
                        :error="form.errors.businessName ?? ''"
                        :disabled="!canEdit"
                        @update:model-value="form.clearErrors('businessName')"
                    />
                </div>
            </SettingsCard>

            <SettingsCard
                :title="$t('Legal links')"
                :description="$t('Linked on the login page and in the footer of every email. Only https addresses are accepted.')"
            >
                <div class="grid max-w-3xl grid-cols-1 gap-4 lg:grid-cols-2">
                    <BaseInput
                        id="impressumLink"
                        v-model="form.impressumLink"
                        label="Link to Legal Notice"
                        placeholder="https://"
                        :error="form.errors.impressumLink ?? ''"
                        :disabled="!canEdit"
                        @update:model-value="form.clearErrors('impressumLink')"
                    />
                    <BaseInput
                        id="privacyLink"
                        v-model="form.privacyLink"
                        label="Link to Privacy Policy"
                        placeholder="https://"
                        :error="form.errors.privacyLink ?? ''"
                        :disabled="!canEdit"
                        @update:model-value="form.clearErrors('privacyLink')"
                    />
                </div>
            </SettingsCard>

            <SettingsCard
                :title="$t('Contact for permissions')"
                :description="$t('Shown whenever artwork refuses an action because a permission is missing or a module is switched off.')"
            >
                <div class="max-w-3xl">
                    <BaseInput
                        id="permissionContactHint"
                        v-model="form.permissionContactHint"
                        label="Who grants permissions in your house?"
                        :maxlength="PERMISSION_CONTACT_HINT_MAX_LENGTH"
                        :error="form.errors.permissionContactHint ?? ''"
                        :disabled="!canEdit"
                        @update:model-value="form.clearErrors('permissionContactHint')"
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('For example a team, a name or a phone number. If the field is empty, the message asks people to contact a person with admin rights.') }}
                    </p>
                </div>
            </SettingsCard>

            <SettingsCard
                :title="$t('Emails')"
                :description="$t('Sender addresses and the footer that is added to every email.')"
            >
                <div class="max-w-3xl space-y-4">
                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                        <BaseInput
                            id="invitationEmail"
                            v-model="form.invitationEmail"
                            type="email"
                            label="Invitation Email"
                            :error="form.errors.invitationEmail ?? ''"
                            :disabled="!canEdit"
                            @update:model-value="form.clearErrors('invitationEmail')"
                        />
                        <div>
                            <BaseInput
                                id="businessEmail"
                                v-model="form.businessEmail"
                                type="email"
                                label="Business Email"
                                :error="form.errors.businessEmail ?? ''"
                                :disabled="!canEdit"
                                @update:model-value="form.clearErrors('businessEmail')"
                            />
                            <p class="mt-1 text-xs text-text-subtle">
                                {{ $t('This address is the sender of almost all system notifications.') }}
                            </p>
                        </div>
                    </div>
                    <div>
                        <BaseTextarea
                            id="emailFooter"
                            v-model="form.emailFooter"
                            label="Email-Footer"
                            :rows="4"
                            auto-grow
                            :max-rows="12"
                            :maxlength="EMAIL_FOOTER_MAX_LENGTH"
                            show-counter
                            :error="form.errors.emailFooter ?? ''"
                            :disabled="!canEdit"
                            @update:model-value="form.clearErrors('emailFooter')"
                        />
                        <p class="mt-1 text-xs text-text-subtle">
                            {{ $t('Several lines are possible, for example name, address and contact. Line breaks are kept in the emails; formatting and HTML are not.') }}
                        </p>
                    </div>
                </div>
            </SettingsCard>

            <SettingsCard
                :title="$t('Playing time window')"
                :description="$t('Default period of the BI evaluations and the shift plan key figures.')"
            >
                <SettingsGuideBanner
                    class="mb-4"
                    variant="inline"
                    storage-key="settings-guide.tool.communication-and-legal.playing-time-window"
                    title="What is the playing time window for?"
                    :paragraphs="[
                        'This period is the default date range of the BI dashboards, the BI exports and the shift KPI evaluation.',
                        'The playing time window also drives the shift plan key figures (free Sundays, 1.5-day combinations, days off) in the staff info window. The start must be before the end.',
                    ]"
                />
                <div class="grid max-w-3xl grid-cols-1 gap-4 lg:grid-cols-2">
                    <BaseInput
                        id="playingTimeWindowStart"
                        v-model="form.playingTimeWindowStart"
                        type="date"
                        label="Playing time window start"
                        :error="form.errors.playingTimeWindowStart ?? ''"
                        :disabled="!canEdit"
                        @update:model-value="form.clearErrors('playingTimeWindowStart', 'playingTimeWindowEnd')"
                    />
                    <BaseInput
                        id="playingTimeWindowEnd"
                        v-model="form.playingTimeWindowEnd"
                        type="date"
                        label="Playing time window end"
                        :error="form.errors.playingTimeWindowEnd ?? ''"
                        :disabled="!canEdit"
                        @update:model-value="form.clearErrors('playingTimeWindowEnd')"
                    />
                </div>
            </SettingsCard>

            <SettingsCard
                :title="$t('Letterhead')"
                :description="$t('Sender details for generated PDFs.')"
            >
                <SettingsGuideBanner
                    class="mb-4"
                    variant="inline"
                    storage-key="settings-guide.tool.communication-and-legal.letterhead"
                    title="Where is the letterhead used?"
                    :paragraphs="[
                        'The letterhead appears only in PDF exports, for example the per diem statements of artist residencies.',
                    ]"
                />
                <div class="grid max-w-3xl grid-cols-1 gap-4 lg:grid-cols-2">
                    <BaseInput
                        id="letterheadName"
                        v-model="form.letterheadName"
                        label="Name in letterhead"
                        :error="form.errors.letterheadName ?? ''"
                        :disabled="!canEdit"
                        @update:model-value="form.clearErrors('letterheadName')"
                    />
                    <BaseInput
                        id="letterheadStreet"
                        v-model="form.letterheadStreet"
                        label="Street for letterhead + house number"
                        :error="form.errors.letterheadStreet ?? ''"
                        :disabled="!canEdit"
                        @update:model-value="form.clearErrors('letterheadStreet')"
                    />
                    <BaseInput
                        id="letterheadZipCode"
                        v-model="form.letterheadZipCode"
                        label="Zip code for letterhead"
                        :error="form.errors.letterheadZipCode ?? ''"
                        :disabled="!canEdit"
                        @update:model-value="form.clearErrors('letterheadZipCode')"
                    />
                    <BaseInput
                        id="letterheadCity"
                        v-model="form.letterheadCity"
                        label="City for letterhead"
                        :error="form.errors.letterheadCity ?? ''"
                        :disabled="!canEdit"
                        @update:model-value="form.clearErrors('letterheadCity')"
                    />
                    <BaseInput
                        id="letterheadEmail"
                        v-model="form.letterheadEmail"
                        type="email"
                        label="Email for letterhead"
                        :error="form.errors.letterheadEmail ?? ''"
                        :disabled="!canEdit"
                        @update:model-value="form.clearErrors('letterheadEmail')"
                    />
                </div>
            </SettingsCard>

            <div
                v-if="canEdit"
                class="sticky bottom-0 z-10 flex flex-wrap items-center justify-end gap-3 rounded-lg border border-border-subtle bg-surface px-5 py-3 shadow-raised"
            >
                <span v-if="form.isDirty" class="mr-auto text-xs text-text-subtle" role="status">
                    {{ $t('Unsaved changes') }}
                </span>
                <BaseUIButton
                    variant="ghost"
                    hide-icon
                    label="Discard"
                    :disabled="!form.isDirty || form.processing"
                    @click="discard"
                />
                <BaseUIButton
                    type="submit"
                    form="communicationAndLegalForm"
                    variant="primary"
                    icon="IconDeviceFloppy"
                    label="Save"
                    :processing="form.processing"
                    :disabled="!form.isDirty || form.processing"
                />
            </div>
        </form>
    </ToolSettingsHeader>
</template>

<script setup>
import {computed} from 'vue'
import {useForm, usePage} from '@inertiajs/vue3'
import {useI18n} from 'vue-i18n'
import ToolSettingsHeader from '@/Pages/ToolSettings/ToolSettingsHeader.vue'
import SettingsGuideBanner from '@/Artwork/Guide/SettingsGuideBanner.vue'
import ReadOnlyNotice from '@/Artwork/Feedback/ReadOnlyNotice.vue'
import SettingsCard from '@/Artwork/Settings/SettingsCard.vue'
import BaseInput from '@/Artwork/Inputs/BaseInput.vue'
import BaseTextarea from '@/Artwork/Inputs/BaseTextarea.vue'
import BaseUIButton from '@/Artwork/Buttons/BaseUIButton.vue'
import {usePermission} from '@/Composeables/Permission.js'
import {useUnsavedChangesGuard} from '@/Composeables/useUnsavedChangesGuard.js'
import {showAppToast, toastValidationErrors} from '@/Helper/appToast.js'
import {
    EMAIL_FOOTER_MAX_LENGTH,
    PERMISSION_CONTACT_HINT_MAX_LENGTH,
    formValuesFrom,
    invalidFields,
} from '@/Pages/CommunicationAndLegal/communicationAndLegal.js'

/**
 * Tool-Einstellungen, Reiter „Kommunikation & Rechtliches“: ein Formular mit Speichern-Knopf. Fehler stehen
 * am Feld, ungespeicherte Änderungen halten den Seitenwechsel an. Der Mail-Fuß ist mehrzeilig.
 */
defineOptions({name: 'CommunicationAndLegalIndex'})

const {t} = useI18n()
const page = usePage()
const {can, hasAdminRole} = usePermission(page.props)
const canEdit = computed(() => hasAdminRole() || can('change tool settings'))

const form = useForm(formValuesFrom(page.props))

useUnsavedChangesGuard(() => form.isDirty)

function save() {
    if (form.processing || !canEdit.value) return
    form.clearErrors()

    const problems = invalidFields(form.data())
    if (Object.keys(problems).length > 0) {
        Object.entries(problems).forEach(([field, message]) => form.setError(field, t(message)))
        showAppToast('error', t('Please check the marked fields.'))
        return
    }

    form.patch(route('tool.communication-and-legal.update'), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: (response) => {
            // Gespeicherter Stand wird zur neuen Ausgangslage (isDirty wieder false)
            form.defaults(formValuesFrom(response.props))
            form.reset()
            showAppToast('success', response.props.flash?.success || t('Changes saved'))
        },
        onError: (errors) => toastValidationErrors(errors),
    })
}

function discard() {
    form.reset()
    form.clearErrors()
}
</script>
