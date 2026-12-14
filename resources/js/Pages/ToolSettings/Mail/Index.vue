<template>
    <ToolSettingsHeader>
        <SettingsGuideBanner
            class="mb-4"
            storage-key="settings-guide.tool.mail"
            title="How does this area work?"
            :paragraphs="[
                'These settings control the mail account for all outgoing emails. Empty fields fall back to the server configuration (.env) — the effective fallback values are shown below the fields.',
                'User name and password belong together: both come either from here or from the server configuration. For a server other than the one in the server configuration, its access data are never used.',
                'Changes take effect immediately after saving.',
            ]"
        />

        <div class="space-y-4 pb-8">
            <p v-if="!mailSettings.can_manage"
               class="rounded-lg border border-border-subtle bg-surface-canvas p-3 text-sm text-text-subtle">
                {{ $t('Only administrators can change the mail settings and send test emails.') }}
            </p>

            <form id="mailSettingsForm" class="space-y-4" novalidate @submit.prevent="save">
                <SettingsCard :title="$t('SMTP server')">
                    <div class="grid max-w-3xl grid-cols-1 gap-4">
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                            <div>
                                <BaseInput id="mail_host" v-model="form.host" label="Host" :error="form.errors.host ?? ''"
                                           :disabled="!mailSettings.can_manage"/>
                                <p v-if="mailSettings.fallback.host" class="text-xs text-text-subtle mt-1">
                                    {{ $t('Fallback: {value}', { value: mailSettings.fallback.host }) }}
                                </p>
                            </div>
                            <div>
                                <BaseInput id="mail_port" v-model="form.port" type="number" label="Port" :error="form.errors.port ?? ''"
                                           :disabled="!mailSettings.can_manage"/>
                                <p v-if="mailSettings.fallback.port" class="text-xs text-text-subtle mt-1">
                                    {{ $t('Fallback: {value}', { value: mailSettings.fallback.port }) }}
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                            <div>
                                <ArtworkBaseListbox
                                    :model-value="selectedEncryption"
                                    :items="encryptionOptions"
                                    label="Encryption"
                                    use-translations
                                    :disabled="!mailSettings.can_manage"
                                    @update:model-value="form.encryption = $event?.id ?? ''"
                                />
                                <p v-if="form.errors.encryption" class="mt-1 text-[11.5px] text-danger" role="alert">
                                    {{ form.errors.encryption }}
                                </p>
                                <p v-if="mailSettings.fallback.encryption" class="text-xs text-text-subtle mt-1">
                                    {{ $t('Fallback: {value}', { value: mailSettings.fallback.encryption }) }}
                                </p>
                            </div>
                            <div>
                                <!-- Kein Browser-Autofill: sonst landet der artwork-Login als SMTP-Zugang (Sentry, Theaterhaus Jena) -->
                                <BaseInput id="mail_username" v-model="form.username" label="Username" :error="form.errors.username ?? ''"
                                           :disabled="!mailSettings.can_manage"
                                           autocomplete="off" data-1p-ignore data-lpignore="true"/>
                            </div>
                        </div>

                        <div>
                            <BaseInput id="mail_password" v-model="form.password" type="password"
                                       autocomplete="new-password" data-1p-ignore data-lpignore="true"
                                       label="Password" :error="form.errors.password ?? ''"
                                       :disabled="form.clear_password || !mailSettings.can_manage"
                                       :placeholder="mailSettings.has_password ? '••••••••' : ''"/>
                            <p class="text-xs text-text-subtle mt-1">
                                {{ mailSettings.has_password
                                    ? $t('A password is stored. Leave blank to keep it, or enter a new one to replace it.')
                                    : $t('If you enter a user name, enter its password too. Leave both blank to use the server configuration (.env).') }}
                            </p>
                            <p v-if="mailSettings.has_password" class="text-xs text-text-subtle mt-1">
                                {{ $t('If you change the host, enter the password again.') }}
                            </p>
                            <BaseCheckbox
                                v-if="mailSettings.has_password"
                                id="mail_clear_password"
                                v-model="form.clear_password"
                                class="mt-2"
                                :label="$t('Remove stored password (fall back to the server configuration)')"
                                :disabled="!mailSettings.can_manage"
                            />
                        </div>

                        <p v-if="mailSettings.authentication.password_missing"
                           class="rounded-lg border border-danger-border bg-danger-surface p-3 text-sm text-danger" role="alert">
                            {{ $t('A user name is stored but no password. Enter the password, otherwise the mail server will reject the login.') }}
                        </p>
                        <p v-else class="text-xs text-text-subtle">
                            {{ authenticationHint }}
                        </p>
                    </div>
                </SettingsCard>

                <SettingsCard :title="$t('Sender (From)')">
                    <div class="grid max-w-3xl grid-cols-1 gap-4">
                        <SettingsGuideBanner
                            variant="static"
                            title="Interaction with Communication & Legal"
                            :paragraphs="[
                                'Most notifications use the support email address from Communication & Legal as their sender. The fields here only override that if you set them deliberately.',
                            ]"
                        />
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                            <div>
                                <BaseInput id="mail_from_address" v-model="form.from_address" label="From address" :error="form.errors.from_address ?? ''"
                                           :disabled="!mailSettings.can_manage"/>
                                <p v-if="mailSettings.fallback.from_address" class="text-xs text-text-subtle mt-1">
                                    {{ $t('Fallback: {value}', { value: mailSettings.fallback.from_address }) }}
                                </p>
                            </div>
                            <div>
                                <BaseInput id="mail_from_name" v-model="form.from_name" label="From name" :error="form.errors.from_name ?? ''"
                                           :disabled="!mailSettings.can_manage"/>
                                <p v-if="mailSettings.fallback.from_name" class="text-xs text-text-subtle mt-1">
                                    {{ $t('Fallback: {value}', { value: mailSettings.fallback.from_name }) }}
                                </p>
                            </div>
                        </div>
                    </div>
                </SettingsCard>

                <div v-if="mailSettings.can_manage" class="flex flex-wrap items-center justify-end gap-3">
                    <span v-if="form.isDirty" class="mr-auto text-xs text-text-subtle" role="status">
                        {{ $t('Unsaved changes') }}
                    </span>
                    <BaseUIButton
                        type="submit"
                        form="mailSettingsForm"
                        variant="primary"
                        icon="IconDeviceFloppy"
                        label="Save"
                        :processing="form.processing"
                        :disabled="form.processing"
                    />
                </div>
            </form>

            <SettingsCard
                :title="$t('Test mail')"
                :description="$t('Send a test email using the saved settings. Save your changes first.')"
            >
                <div class="flex max-w-3xl flex-col gap-3 sm:flex-row sm:items-start">
                    <div class="flex-1">
                        <BaseInput id="mail_test_recipient" v-model="testRecipient" type="email" label="Recipient"
                                   :error="testError"
                                   :disabled="!mailSettings.can_manage"
                                   @update:model-value="testError = ''"/>
                    </div>
                    <BaseUIButton
                        v-if="mailSettings.can_manage"
                        class="sm:mt-5"
                        variant="secondary"
                        icon="IconSend"
                        label="Test mail"
                        :processing="testing"
                        :disabled="testing || !testRecipient"
                        @click="sendTestMail"
                    />
                </div>
            </SettingsCard>
        </div>
    </ToolSettingsHeader>
</template>

<script>
import {defineComponent} from "vue";
import {useForm} from "@inertiajs/vue3";
import ToolSettingsHeader from "@/Pages/ToolSettings/ToolSettingsHeader.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BaseCheckbox from "@/Artwork/Inputs/BaseCheckbox.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import ArtworkBaseListbox from "@/Artwork/Listbox/ArtworkBaseListbox.vue";
import SettingsCard from "@/Artwork/Settings/SettingsCard.vue";
import SettingsGuideBanner from "@/Artwork/Guide/SettingsGuideBanner.vue";
import {showAppToast, toastValidationErrors} from "@/Helper/appToast.js";

const ENCRYPTION_OPTIONS = [
    {id: '', name: 'Fallback (.env)'},
    {id: 'tls', name: 'TLS'},
    {id: 'ssl', name: 'SSL'},
];

export default defineComponent({
    name: 'MailSettingsIndex',
    components: {
        ToolSettingsHeader,
        BaseInput,
        BaseCheckbox,
        BaseUIButton,
        ArtworkBaseListbox,
        SettingsCard,
        SettingsGuideBanner,
    },
    props: {
        mailSettings: {
            type: Object,
            required: true,
        },
    },
    data() {
        return {
            form: useForm({
                host: this.mailSettings.host ?? '',
                port: this.mailSettings.port ?? '',
                encryption: this.mailSettings.encryption ?? '',
                username: this.mailSettings.username ?? '',
                password: '',
                clear_password: false,
                from_address: this.mailSettings.from_address ?? '',
                from_name: this.mailSettings.from_name ?? '',
            }),
            encryptionOptions: ENCRYPTION_OPTIONS,
            testRecipient: this.$page.props.auth?.user?.email ?? '',
            testing: false,
            testError: '',
        };
    },
    computed: {
        selectedEncryption() {
            return ENCRYPTION_OPTIONS.find((option) => option.id === (this.form.encryption ?? '')) ?? ENCRYPTION_OPTIONS[0];
        },
        authenticationHint() {
            switch (this.mailSettings.authentication.source) {
                case 'settings':
                    return this.$t('Saved state: login with the user name and password stored here.');
                case 'env':
                    return this.$t('Saved state: login with the access data from the server configuration (.env).');
                default:
                    return this.$t('Saved state: emails are sent without login. Many mail servers reject this.');
            }
        },
    },
    methods: {
        save() {
            if (this.form.processing || !this.mailSettings.can_manage) {
                return;
            }

            // Erfolg meldet der Server als Flash, AppLayout zeigt ihn als Meldung
            this.form.patch(route('tool.mail.update'), {
                preserveScroll: true,
                onSuccess: () => {
                    // Gespeicherter Stand wird zur neuen Ausgangslage; das Passwort kommt nie zurück
                    this.form.defaults({
                        host: this.mailSettings.host ?? '',
                        port: this.mailSettings.port ?? '',
                        encryption: this.mailSettings.encryption ?? '',
                        username: this.mailSettings.username ?? '',
                        password: '',
                        clear_password: false,
                        from_address: this.mailSettings.from_address ?? '',
                        from_name: this.mailSettings.from_name ?? '',
                    });
                    this.form.reset();
                },
                onError: (errors) => toastValidationErrors(errors),
            });
        },
        async sendTestMail() {
            if (!this.testRecipient || !this.mailSettings.can_manage || this.testing) {
                return;
            }

            this.testing = true;
            this.testError = '';

            try {
                const response = await axios.post(route('tool.mail.test'), {
                    recipient: this.testRecipient,
                }, { skipErrorToast: true }); // Fehler steht am Feld und in der Meldung

                if (response.data.success) {
                    showAppToast('success', response.data.message);
                } else {
                    this.testError = response.data.message;
                    showAppToast('error', response.data.message);
                }
            } catch (error) {
                this.testError = error.response?.data?.errors?.recipient?.[0]
                    || error.response?.data?.message
                    || this.$t('Sending the test email failed.');
                showAppToast('error', this.testError);
            } finally {
                this.testing = false;
            }
        },
    },
});
</script>
