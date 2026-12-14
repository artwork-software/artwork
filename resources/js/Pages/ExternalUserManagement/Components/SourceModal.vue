<template>
    <ArtworkBaseModal
        :open="show"
        @close="$emit('close')"
        :title="modalTitle"
        :description="modalDescription"
    >
        <form id="externalUserSourceForm" @submit.prevent="saveSource" class="space-y-6">
            <!-- Name -->
            <div>
                <BaseInput
                    id="name"
                    :label="$t('Name')"
                    v-model="form.name"
                    :error="form.errors.name"
                    required
                />
            </div>

            <!-- Type -->
            <div>
                <ArtworkBaseListbox
                    v-model="selectedType"
                    :items="typeOptions"
                    option-key="id"
                    by="id"
                    label="Source Type"
                />
                <p v-if="form.errors.type" class="mt-1 text-[11.5px] text-danger" role="alert">{{ form.errors.type }}</p>
            </div>

            <!-- Active Toggle -->
            <BaseCheckbox
                id="active"
                v-model="form.active"
                :label="$t('Active')"
            />

            <!-- ==================== LDAP ==================== -->
            <template v-if="form.type === 'ldap'">
                <!-- Host -->
                <div>
                    <BaseInput
                        id="host"
                        :label="$t('LDAP/AD Host')"
                        v-model="form.config.host"
                        :error="form.errors['config.host']"
                        :placeholder="$t('ldaps://ad.domain.tld or ldap://ad.domain.tld')"
                        required
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('Example: ldaps://ad.domain.tld or ldap://ad.domain.tld') }}
                    </p>
                </div>

                <!-- Port -->
                <div>
                    <BaseInput
                        id="port"
                        type="number"
                        :label="$t('Port')"
                        v-model.number="form.config.port"
                        :error="form.errors['config.port']"
                        placeholder="389"
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('Default: 389 (LDAP) or 636 (LDAPS)') }}
                    </p>
                </div>

                <!-- Base DN -->
                <div>
                    <BaseInput
                        id="base_dn"
                        :label="$t('Base DN')"
                        v-model="form.config.base_dn"
                        :error="form.errors['config.base_dn']"
                        placeholder="DC=domain,DC=tld"
                        required
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('Example: DC=domain,DC=tld') }}
                    </p>
                </div>

                <!-- Bind DN -->
                <div>
                    <BaseInput
                        id="bind_dn"
                        :label="$t('Bind DN (Service Account)')"
                        v-model="form.config.bind_dn"
                        :error="form.errors['config.bind_dn']"
                        placeholder="CN=ServiceAccount,OU=ServiceAccounts,DC=domain,DC=tld"
                        required
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('Distinguished Name of the service account for LDAP queries') }}
                    </p>
                </div>

                <!-- Bind Password -->
                <div>
                    <BaseInput
                        id="bind_password"
                        type="password"
                        :label="$t('Password')"
                        v-model="form.config.bind_password"
                        :error="form.errors['config.bind_password']"
                        required
                    />
                    <p v-if="source" class="mt-1 text-xs text-warning">
                        {{ $t('For security reasons the stored password is never displayed – every edit of this connection requires re-entering it.') }}
                    </p>
                </div>

                <!-- SSL/TLS Options -->
                <div class="space-y-3">
                    <BaseCheckbox
                        id="use_ssl"
                        v-model="form.config.use_ssl"
                        :label="$t('Use SSL (LDAPS)')"
                    />
                    <BaseCheckbox
                        id="use_tls"
                        v-model="form.config.use_tls"
                        :label="$t('Use StartTLS')"
                    />
                    <p class="text-xs text-warning">
                        {{ $t('Recommended: the bind sends the password in clear text – use SSL (LDAPS) or StartTLS.') }}
                    </p>
                    <p v-if="!form.config.use_ssl && !form.config.use_tls" class="text-xs font-semibold text-danger">
                        {{ $t('Without SSL (LDAPS) or StartTLS, passwords are sent to the directory in clear text.') }}
                    </p>
                </div>

                <!-- User Filter -->
                <div>
                    <BaseTextarea
                        id="user_filter"
                        :label="$t('LDAP Filter (User Query)')"
                        :modelValue="form.config.user_filter"
                        @update:modelValue="form.config.user_filter = $event"
                        rows="3"
                        placeholder="(objectClass=user)"
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('LDAP filter to determine which users should be synchronized. Example: (objectClass=user) or (&(objectClass=user)(memberOf=CN=Artwork_Users,OU=Groups,DC=domain,DC=tld))') }}
                    </p>
                </div>

                <!-- Identifier Attribute (LDAP) -->
                <div>
                    <BaseInput
                        id="identifier_attribute"
                        :label="$t('Identifier Attribute')"
                        v-model="form.config.identifier_attribute"
                        :error="form.errors['config.identifier_attribute']"
                        placeholder="objectGUID"
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('LDAP attribute used as unique identifier (default: objectGUID)') }}
                    </p>
                </div>

                <!-- Allowed Domains (LDAP, optional) -->
                <div>
                    <BaseInput
                        id="ldap_allowed_domains"
                        :label="$t('Allowed Email Domains')"
                        v-model="allowedDomainsText"
                        :error="form.errors['config.allowed_domains']"
                        placeholder="example.com, partner.org"
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('Optional. If set, the sync and the directory sign-in only accept people with an email address from these domains. Leave empty to allow all domains.') }}
                    </p>
                </div>

                <!-- Default Role -->
                <div>
                    <ArtworkBaseListbox
                        v-model="selectedDefaultRole"
                        :items="roleOptions"
                        option-key="key"
                        by="key"
                        label="Default Role"
                    />
                    <p v-if="form.errors['config.default_role_id']" class="mt-1 text-[11.5px] text-danger" role="alert">
                        {{ form.errors['config.default_role_id'] }}
                    </p>
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('Role assigned to accounts newly provisioned through this connection.') }}
                    </p>
                </div>
            </template>

            <!-- ==================== OIDC / Identity Provider ==================== -->
            <template v-else>
                <!-- Provider preset selection -->
                <div>
                    <SettingsSegmented
                        v-model="form.config.provider_preset"
                        :options="providerPresets"
                        :label="$t('Provider')"
                    />
                </div>

                <!-- Microsoft Tenant ID -->
                <div v-if="form.config.provider_preset === 'microsoft'">
                    <BaseInput
                        id="tenant_id"
                        :label="$t('Tenant ID')"
                        v-model="form.config.tenant_id"
                        :error="form.errors['config.tenant_id']"
                        placeholder="00000000-0000-0000-0000-000000000000"
                        required
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('Azure AD / Entra tenant ID – it is part of the authority URL.') }}
                        {{ $t('common, organizations and consumers are not allowed because any Microsoft account could sign in through them.') }}
                    </p>
                </div>

                <!-- Discovery URL (Custom only) -->
                <div v-if="form.config.provider_preset === 'custom'">
                    <BaseInput
                        id="discovery_url"
                        :label="$t('Discovery URL')"
                        v-model="form.config.discovery_url"
                        :error="form.errors['config.discovery_url']"
                        placeholder="https://idp.example.com/.well-known/openid-configuration"
                        required
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('URL of the OpenID Connect discovery document (.well-known/openid-configuration)') }}
                    </p>
                </div>

                <!-- Client ID -->
                <div>
                    <BaseInput
                        id="client_id"
                        :label="$t('Client ID')"
                        v-model="form.config.client_id"
                        :error="form.errors['config.client_id']"
                        required
                    />
                </div>

                <!-- Client Secret -->
                <div>
                    <BaseInput
                        id="client_secret"
                        type="password"
                        :label="$t('Client Secret')"
                        v-model="form.config.client_secret"
                        :error="form.errors['config.client_secret']"
                        required
                    />
                    <p v-if="source" class="mt-1 text-xs text-warning">
                        {{ $t('For security reasons the stored client secret is never displayed – every edit of this connection requires re-entering it.') }}
                    </p>
                </div>

                <!-- Advanced OIDC fields (Custom only – presets prefill these) -->
                <template v-if="form.config.provider_preset === 'custom'">
                    <!-- Scopes -->
                    <div>
                        <BaseInput
                            id="scopes"
                            :label="$t('Scopes')"
                            v-model="scopesText"
                            placeholder="openid, profile, email"
                        />
                        <p class="mt-1 text-xs text-text-subtle">
                            {{ $t('Comma-separated list of requested scopes (default: openid, profile, email)') }}
                        </p>
                    </div>

                    <!-- Identifier Claim -->
                    <div>
                        <ArtworkBaseListbox
                            v-model="selectedIdentifierClaim"
                            :items="identifierClaimOptions"
                            option-key="id"
                            by="id"
                            label="Identifier Claim"
                        />
                        <p v-if="form.errors['config.identifier_attribute']" class="mt-1 text-xs text-danger">
                            {{ form.errors['config.identifier_attribute'] }}
                        </p>
                        <p class="mt-1 text-xs text-text-subtle">
                            {{ $t('OIDC claim used as unique identifier (default: sub)') }}
                        </p>
                        <p v-if="hasLegacyOidcIdentifier" class="mt-1 text-xs font-semibold text-warning">
                            {{ $t('This connection identifies people by a claim they can change themselves. Recommended: sub or oid. After switching, people already linked must be linked again – only switch in coordination with your identity provider.') }}
                        </p>
                    </div>

                    <!-- Groups Claim -->
                    <div>
                        <BaseInput
                            id="groups_claim"
                            :label="$t('Groups Claim')"
                            v-model="form.config.groups_claim"
                            :error="form.errors['config.groups_claim']"
                            placeholder="groups"
                        />
                        <p class="mt-1 text-xs text-text-subtle">
                            {{ $t('OIDC claim containing the user\'s groups for role mapping (default: groups)') }}
                        </p>
                    </div>
                </template>

                <!-- Allowed Domains -->
                <div>
                    <BaseInput
                        id="allowed_domains"
                        :label="$t('Allowed Email Domains')"
                        v-model="allowedDomainsText"
                        :error="form.errors['config.allowed_domains']"
                        placeholder="example.com, partner.org"
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('Enter the permitted user email domains, for example company.com — not the Artwork domain. Only identities with an email address from these domains may sign in.') }}
                    </p>
                </div>

                <!-- Trust IdP email -->
                <div>
                    <BaseCheckbox
                        id="trust_idp_email"
                        v-model="form.config.trust_idp_email"
                        :label="$t('Trust email addresses from this identity provider')"
                    />
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('Without this option, new accounts are only created if the identity provider confirms the email address (email_verified). Microsoft Entra usually does not send this confirmation – enable the option only if the connection is limited to your own tenant or directory.') }}
                    </p>
                </div>

                <!-- Default Role -->
                <div>
                    <ArtworkBaseListbox
                        v-model="selectedDefaultRole"
                        :items="roleOptions"
                        option-key="key"
                        by="key"
                        label="Default Role"
                    />
                    <p v-if="form.errors['config.default_role_id']" class="mt-1 text-[11.5px] text-danger" role="alert">
                        {{ form.errors['config.default_role_id'] }}
                    </p>
                    <p class="mt-1 text-xs text-text-subtle">
                        {{ $t('Role assigned to accounts newly provisioned through this connection.') }}
                    </p>
                </div>

                <!-- Redirect URI hint -->
                <div v-if="source" class="rounded bg-surface-sunken border border-border-subtle p-3">
                    <p class="text-xs font-medium text-text-muted">{{ $t('Redirect URI (register this exact URL in the allowlist at your IdP)') }}</p>
                    <code class="mt-1 block break-all text-xs text-text-muted">{{ redirectUri }}</code>
                </div>
                <p v-else class="text-xs text-text-subtle">
                    {{ $t('The redirect URI becomes available after saving the source.') }}
                </p>
            </template>

            <!-- Connection Test Result -->
            <div v-if="testResult" class="rounded border p-3 text-sm"
                 :class="testResult.success ? 'border-border-subtle bg-surface-sunken text-text' : 'border-danger-border bg-danger-surface text-danger'"
                 :role="testResult.success ? 'status' : 'alert'">
                <p>{{ testResult.message }}</p>

                <!-- First found users (LDAP preview) -->
                <div v-if="testResult.users && testResult.users.length" class="mt-3">
                    <p class="text-xs font-semibold uppercase tracking-wide opacity-70">
                        {{ $t('First found users') }}
                    </p>
                    <ul class="mt-1 space-y-1">
                        <li v-for="(user, index) in testResult.users" :key="user.identifier || index"
                            class="text-sm">
                            <span class="font-medium">
                                {{ user.display_name || [user.first_name, user.last_name].filter(Boolean).join(' ') || user.dn }}
                            </span>
                            <span v-if="user.email" class="opacity-70"> · {{ user.email }}</span>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Error Messages -->
            <div v-if="form.hasErrors" class="bg-danger-surface border border-danger-border rounded p-4">
                <p class="text-sm font-medium text-danger">{{ $t('Please correct the following errors:') }}</p>
                <ul class="mt-2 list-disc list-inside text-sm text-danger">
                    <li v-for="(error, key) in form.errors" :key="key">
                        {{ Array.isArray(error) ? error[0] : error }}
                    </li>
                </ul>
            </div>
        </form>

        <template #footer>
            <BaseUIButton
                label="Cancel"
                is-cancel-button
                hide-icon
                :disabled="form.processing"
                @click="$emit('close')"
            />
            <BaseUIButton
                label="Test Connection"
                variant="secondary"
                icon="IconPlugConnected"
                :processing="testingConnection"
                :disabled="testingConnection || form.processing || !canTestConnection"
                @click="testConnection"
            />
            <BaseUIButton
                type="submit"
                form="externalUserSourceForm"
                :label="source ? 'Save' : 'Create'"
                variant="primary"
                icon="IconDeviceFloppy"
                :processing="form.processing"
                :disabled="form.processing || testingConnection"
            />
        </template>
    </ArtworkBaseModal>
</template>

<script>
import {defineComponent} from "vue";
import {useForm} from "@inertiajs/vue3";
import axios from "axios";
import ArtworkBaseModal from "@/Artwork/Modals/ArtworkBaseModal.vue";
import BaseInput from "@/Artwork/Inputs/BaseInput.vue";
import BaseTextarea from "@/Artwork/Inputs/BaseTextarea.vue";
import BaseUIButton from "@/Artwork/Buttons/BaseUIButton.vue";
import BaseCheckbox from "@/Artwork/Inputs/BaseCheckbox.vue";
import ArtworkBaseListbox from "@/Artwork/Listbox/ArtworkBaseListbox.vue";
import SettingsSegmented from "@/Artwork/Settings/SettingsSegmented.vue";

function defaultConfig() {
    return {
        // LDAP
        host: '',
        port: 389,
        base_dn: '',
        bind_dn: '',
        bind_password: '',
        use_ssl: false,
        use_tls: true,
        user_filter: '(objectClass=user)',
        identifier_attribute: 'objectGUID',
        // OIDC
        provider_preset: 'custom',
        tenant_id: '',
        discovery_url: '',
        client_id: '',
        client_secret: '',
        scopes: ['openid', 'profile', 'email'],
        groups_claim: 'groups',
        allowed_domains: [],
        trust_idp_email: false,
        // Shared
        default_role_id: null,
    };
}

export default defineComponent({
    components: {
        ArtworkBaseModal,
        BaseInput,
        BaseTextarea,
        BaseUIButton,
        BaseCheckbox,
        ArtworkBaseListbox,
        SettingsSegmented,
    },
    props: {
        show: {
            type: Boolean,
            required: true
        },
        source: {
            type: Object,
            default: null
        },
        roles: {
            type: Array,
            default: () => []
        }
    },
    emits: ['close', 'saved'],
    data() {
        return {
            form: useForm({
                name: '',
                active: true,
                type: 'ldap',
                config: defaultConfig(),
            }),
            testingConnection: false,
            testResult: null,
        }
    },
    computed: {
        isOidc() {
            return this.form.type === 'identity_provider';
        },
        providerPresets() {
            return [
                { value: 'google', label: this.$t('Google') },
                { value: 'microsoft', label: this.$t('Microsoft') },
                { value: 'custom', label: this.$t('Custom') },
            ];
        },
        typeOptions() {
            return [
                { id: 'ldap', name: this.$t('LDAP / Active Directory') },
                { id: 'identity_provider', name: this.$t('Identity Provider (OIDC / SSO)') },
            ];
        },
        selectedType: {
            get() {
                return this.typeOptions.find((option) => option.id === this.form.type) ?? this.typeOptions[0];
            },
            set(option) {
                this.form.type = option?.id ?? 'ldap';
            }
        },
        // `key` statt `id`: „Keine Standardrolle“ hat die Rollen-ID null
        roleOptions() {
            return [
                { key: 'none', id: null, name: this.$t('No default role') },
                ...this.roles.map((role) => ({ key: 'role-' + role.id, id: role.id, name: role.name })),
            ];
        },
        selectedDefaultRole: {
            get() {
                const roleId = this.form.config.default_role_id;
                return this.roleOptions.find((option) => option.id !== null && String(option.id) === String(roleId))
                    ?? this.roleOptions[0];
            },
            set(option) {
                this.form.config.default_role_id = option?.id ?? null;
            }
        },
        identifierClaimOptions() {
            return this.oidcIdentifierOptions.map((claim) => ({ id: claim, name: claim }));
        },
        selectedIdentifierClaim: {
            get() {
                return this.identifierClaimOptions.find((option) => option.id === this.form.config.identifier_attribute)
                    ?? null;
            },
            set(option) {
                this.form.config.identifier_attribute = option?.id ?? 'sub';
            }
        },
        modalTitle() {
            if (this.isOidc) {
                return this.source ? this.$t('Edit Identity Provider') : this.$t('Add Identity Provider');
            }
            return this.source ? this.$t('Edit LDAP Source') : this.$t('Add LDAP Source');
        },
        modalDescription() {
            return this.isOidc
                ? this.$t('Configure an OpenID Connect / SSO login source')
                : this.$t('Configure a new LDAP / Active Directory connection');
        },
        scopesText: {
            get() {
                return (this.form.config.scopes || []).join(', ');
            },
            set(value) {
                this.form.config.scopes = this.splitList(value);
            }
        },
        allowedDomainsText: {
            get() {
                return (this.form.config.allowed_domains || []).join(', ');
            },
            set(value) {
                this.form.config.allowed_domains = this.splitList(value);
            }
        },
        storedOidcIdentifier() {
            return this.source?.type === 'identity_provider' ? this.source.config?.identifier_attribute : null;
        },
        hasLegacyOidcIdentifier() {
            return !!this.storedOidcIdentifier && !['sub', 'oid'].includes(this.storedOidcIdentifier);
        },
        oidcIdentifierOptions() {
            return this.hasLegacyOidcIdentifier ? ['sub', 'oid', this.storedOidcIdentifier] : ['sub', 'oid'];
        },
        redirectUri() {
            if (!this.source) {
                return '';
            }
            return route('auth.oidc.callback', { externalUserSource: this.source.id });
        },
        canTestConnection() {
            if (this.isOidc) {
                const preset = this.form.config.provider_preset;
                if (preset === 'google') {
                    return !!this.form.config.client_id;
                }
                if (preset === 'microsoft') {
                    return !!(this.form.config.tenant_id && this.form.config.client_id);
                }
                return !!(this.form.config.discovery_url && this.form.config.client_id);
            }
            return this.form.config.host &&
                this.form.config.port &&
                this.form.config.base_dn &&
                this.form.config.bind_dn &&
                this.form.config.bind_password;
        }
    },
    watch: {
        source: {
            immediate: true,
            handler(newSource) {
                if (newSource) {
                    this.form.name = newSource.name;
                    this.form.active = newSource.active;
                    this.form.type = newSource.type;
                    this.form.config = {
                        ...defaultConfig(),
                        ...newSource.config,
                        // Secrets nicht aus DB laden - müssen beim Bearbeiten neu eingegeben werden
                        bind_password: '',
                        client_secret: '',
                    };
                } else {
                    this.form.reset();
                    this.form.active = true;
                    this.form.type = 'ldap';
                    this.form.config = defaultConfig();
                }
            }
        },
        'form.type'(newType, oldType) {
            if (newType === oldType) {
                return;
            }
            // Sinnvolle Default-Werte für das Identifier-Feld je Typ setzen
            if (newType === 'identity_provider' && ['', 'objectGUID'].includes(this.form.config.identifier_attribute)) {
                this.form.config.identifier_attribute = 'sub';
            }
            if (newType === 'ldap' && ['', 'sub'].includes(this.form.config.identifier_attribute)) {
                this.form.config.identifier_attribute = 'objectGUID';
            }
        }
    },
    methods: {
        splitList(value) {
            return String(value || '')
                .split(',')
                .map((item) => item.trim())
                .filter((item) => item.length > 0);
        },
        buildConfigForType() {
            const c = this.form.config;
            if (this.isOidc) {
                return {
                    provider_preset: c.provider_preset,
                    tenant_id: c.tenant_id,
                    discovery_url: c.discovery_url,
                    client_id: c.client_id,
                    client_secret: c.client_secret,
                    scopes: c.scopes,
                    identifier_attribute: c.identifier_attribute,
                    groups_claim: c.groups_claim,
                    allowed_domains: c.allowed_domains,
                    trust_idp_email: !!c.trust_idp_email,
                    default_role_id: c.default_role_id,
                };
            }
            return {
                host: c.host,
                port: c.port,
                base_dn: c.base_dn,
                bind_dn: c.bind_dn,
                bind_password: c.bind_password,
                use_ssl: c.use_ssl,
                use_tls: c.use_tls,
                user_filter: c.user_filter,
                identifier_attribute: c.identifier_attribute,
                allowed_domains: c.allowed_domains,
                default_role_id: c.default_role_id,
            };
        },
        saveSource() {
            const routeName = this.source
                ? 'tool.external-user-management.sources.update'
                : 'tool.external-user-management.sources.store';

            const routeParams = this.source
                ? { externalUserSource: this.source.id }
                : {};

            const method = this.source ? 'put' : 'post';

            this.form
                .transform((data) => ({
                    ...data,
                    config: this.buildConfigForType(),
                }))[method](
                    route(routeName, routeParams),
                    {
                        preserveScroll: true,
                        onSuccess: () => {
                            this.$emit('saved');
                        }
                    }
                );
        },
        async testConnection() {
            if (!this.canTestConnection) {
                return;
            }

            this.testingConnection = true;
            this.testResult = null;

            try {
                const response = await axios.post(
                    route('tool.external-user-management.sources.test-connection-config'),
                    {
                        type: this.form.type,
                        config: this.buildConfigForType(),
                    },
                    { skipErrorToast: true } // Ergebnis steht im Modal
                );

                this.testResult = {
                    success: response.data.success,
                    message: response.data.message,
                    users: response.data.users || []
                };
            } catch (error) {
                this.testResult = {
                    success: false,
                    message: error.response?.data?.message || this.$t('Connection test failed'),
                    users: error.response?.data?.users || []
                };
            } finally {
                this.testingConnection = false;
            }
        }
    }
})
</script>
