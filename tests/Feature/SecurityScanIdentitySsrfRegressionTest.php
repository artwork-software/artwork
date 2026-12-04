<?php

namespace Tests\Feature;

use Artwork\Core\Validation\Rules\PublicUrlRule;
use Artwork\Modules\ExternalAccess\Settings\ExternalAccessSettings;
use Artwork\Modules\ExternalUserManagement\Api\OidcApi;
use Artwork\Modules\ExternalUserManagement\Models\ExternalUserSource;
use Artwork\Modules\ExternalUserManagement\Service\CredentialLoginService;
use Artwork\Modules\ExternalUserManagement\Service\ExternalUserSyncService;
use Artwork\Modules\ExternalUserManagement\Service\LdapService;
use Artwork\Modules\ExternalUserManagement\Socialite\GenericOidcProvider;
use Artwork\Modules\ExternalUserManagement\Support\OidcEndpointGuard;
use Artwork\Core\Mail\MailService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectFile;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\Webhook\Enums\WebhookDeliveryStatus;
use Artwork\Modules\Webhook\Jobs\SendWebhookJob;
use Artwork\Modules\Webhook\Models\WebhookDelivery;
use Artwork\Modules\Webhook\Models\WebhookEndpoint;
use Artwork\Modules\Webhook\Services\WebhookSignature;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Once;
use Illuminate\Support\Str;
use Laravel\Passport\Client as PassportClient;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use RuntimeException;

/**
 * Sicherheits-Scan 02.12.2026, Runde B2: LDAP-Zuordnung (F51, F55), Personal-Access-Client (F52),
 * SSRF bei OIDC und Webhooks (F65, F85, F87) und ID-Ermittlung über 404/403 (F91, F92).
 */
final class SecurityScanIdentitySsrfRegressionTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Öffentlich ist alles außer den Hosts, die ausdrücklich intern heißen.
        PublicUrlRule::resolveUsing(static fn (string $host): array => str_contains($host, 'intern')
            ? ['10.0.0.5']
            : ['203.0.113.10']);
    }

    // ---------------------------------------------------------------------------------------
    // F51: änderbarer LDAP-Identifier
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function a_duplicated_mutable_identifier_does_not_log_in_as_the_bound_account(): void
    {
        $source = $this->ldapSource(['identifier_attribute' => 'mail']);
        $victim = $this->ldapBoundUser($source, 'kollegin@haus.test', 'kollegin@haus.test');

        $this->mockDirectory(
            $this->profile('kollegin@haus.test', 'kollegin@haus.test'),
            identifierCount: 2
        );

        $this->assertNull(app(CredentialLoginService::class)->attempt('angreifer', 'eigenes-passwort'));
        $this->assertSame('kollegin@haus.test', $victim->fresh()->auth_provider_id);
    }

    #[Test]
    public function a_unique_mutable_identifier_still_logs_in(): void
    {
        $source = $this->ldapSource(['identifier_attribute' => 'mail']);
        $member = $this->ldapBoundUser($source, 'kollegin@haus.test', 'kollegin@haus.test');

        $this->mockDirectory($this->profile('kollegin@haus.test', 'kollegin@haus.test'), identifierCount: 1);

        $resolved = app(CredentialLoginService::class)->attempt('kollegin', 'verzeichnis-passwort');

        $this->assertSame($member->id, $resolved?->id);
    }

    #[Test]
    public function the_sync_skips_entries_that_share_an_identifier(): void
    {
        $source = $this->ldapSource(['identifier_attribute' => 'mail']);
        $victim = $this->ldapBoundUser($source, 'kollegin@haus.test', 'kollegin@haus.test');
        $victim->forceFill(['first_name' => 'Kim'])->save();

        $result = $this->syncLdap($source, [
            $this->profile('kollegin@haus.test', 'kollegin@haus.test', 'Kim'),
            $this->profile('KOLLEGIN@haus.test', 'kollegin@haus.test', 'Mallory'),
        ]);

        $this->assertSame(0, $result['synced']);
        $this->assertSame(2, $result['skipped']);
        $this->assertSame('Kim', $victim->fresh()->first_name);
    }

    // ---------------------------------------------------------------------------------------
    // F55: Verknüpfung und Re-Key über das mail-Attribut
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function a_local_account_is_not_linked_when_several_directory_entries_carry_its_address(): void
    {
        $this->ldapSource();
        $victim = User::factory()->create(['email' => 'budget@haus.test']);

        $this->mockDirectory($this->profile('guid-angreifer', 'budget@haus.test'), emailCount: 2);

        $this->assertNull(app(CredentialLoginService::class)->attempt('angreifer', 'eigenes-passwort'));
        $this->assertSame('local', $victim->fresh()->auth_provider);
    }

    #[Test]
    public function a_local_account_keeps_its_local_login_when_the_directory_link_is_ambiguous(): void
    {
        $this->ldapSource();
        $member = User::factory()->create([
            'email' => 'budget@haus.test',
            'password' => bcrypt('lokales-passwort'),
        ]);

        $this->mockDirectory($this->profile('guid-budget', 'budget@haus.test'), emailCount: 2);

        $resolved = app(CredentialLoginService::class)->attempt('budget@haus.test', 'lokales-passwort');

        $this->assertSame($member->id, $resolved?->id);
        $this->assertSame('local', $member->fresh()->auth_provider);
    }

    #[Test]
    public function a_local_account_is_linked_when_the_directory_address_is_unique(): void
    {
        $this->ldapSource();
        $member = User::factory()->create(['email' => 'budget@haus.test']);

        $this->mockDirectory($this->profile('guid-budget', 'budget@haus.test'), emailCount: 1);

        $resolved = app(CredentialLoginService::class)->attempt('budget', 'verzeichnis-passwort');

        $this->assertSame($member->id, $resolved?->id);
        $this->assertSame('guid-budget', $member->fresh()->auth_provider_id);
    }

    #[Test]
    public function a_bound_account_is_not_rekeyed_while_its_directory_identity_still_exists(): void
    {
        $source = $this->ldapSource();
        $victim = $this->ldapBoundUser($source, 'guid-kollegin', 'kollegin@haus.test');

        $this->mockDirectory(
            $this->profile('guid-angreifer', 'kollegin@haus.test'),
            emailCount: 1,
            identifierCount: 1
        );

        $this->assertNull(app(CredentialLoginService::class)->attempt('angreifer', 'eigenes-passwort'));
        $this->assertSame('guid-kollegin', $victim->fresh()->auth_provider_id);
    }

    #[Test]
    public function a_bound_account_is_rekeyed_once_its_previous_directory_identity_is_gone(): void
    {
        $source = $this->ldapSource();
        $member = $this->ldapBoundUser($source, 'guid-alt', 'kollegin@haus.test');

        $this->mockDirectory(
            $this->profile('guid-neu', 'kollegin@haus.test'),
            emailCount: 1,
            identifierCount: 0
        );

        $resolved = app(CredentialLoginService::class)->attempt('kollegin', 'verzeichnis-passwort');

        $this->assertSame($member->id, $resolved?->id);
        $this->assertSame('guid-neu', $member->fresh()->auth_provider_id);
    }

    // ---------------------------------------------------------------------------------------
    // F52: Personal-Access-Client
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function the_upgraded_personal_access_client_no_longer_serves_the_authorization_code_flow(): void
    {
        $client = Passport::client()->newQuery()->forceCreate([
            'name' => 'Alter Personal Access Client',
            'secret' => null,
            'provider' => config('auth.guards.api.provider'),
            'redirect_uris' => ['http://localhost'],
            'grant_types' => ['authorization_code', 'implicit', 'personal_access', 'device_code', 'refresh_token'],
            'revoked' => false,
        ]);
        $machineClient = Passport::client()->newQuery()->forceCreate([
            'name' => 'Ticketing',
            'secret' => 'geheim',
            'provider' => null,
            'redirect_uris' => [],
            'grant_types' => ['client_credentials'],
            'revoked' => false,
        ]);
        $this->actingAs(User::factory()->create());

        $this->assertSame(200, $this->get($this->authorizeUrl($client))->getStatusCode());

        $migration = require database_path(
            'migrations/2026_12_02_200000_restrict_personal_access_client_to_personal_access_grant.php'
        );
        $migration->up();
        $migration->up();

        /** @var PassportClient $fresh */
        $fresh = $client->fresh();
        $this->assertSame(['personal_access'], $fresh->grant_types);
        $this->assertSame([], $fresh->redirect_uris);
        $this->assertSame(['client_credentials'], $machineClient->fresh()->grant_types);
        // Passport merkt sich den Client per once() für die Dauer des Prozesses.
        Once::flush();
        $this->assertNotSame(200, $this->get($this->authorizeUrl($client))->getStatusCode());
    }

    #[Test]
    public function personal_access_tokens_still_work_after_the_correction(): void
    {
        if (!is_readable(Passport::keyPath('oauth-private.key'))) {
            $this->artisan('passport:keys');
        }
        $client = app(ClientRepository::class)->createPersonalAccessGrantClient(
            'Test Personal Access Client',
            config('auth.guards.api.provider')
        );

        $migration = require database_path(
            'migrations/2026_12_02_200000_restrict_personal_access_client_to_personal_access_grant.php'
        );
        $migration->up();

        $this->assertSame(['personal_access'], $client->fresh()->grant_types);
        $token = User::factory()->create()->createToken('Gerät', ['app']);
        $this->assertNotEmpty($token->accessToken);
    }

    // ---------------------------------------------------------------------------------------
    // F65: OIDC-Token- und Userinfo-Endpunkte
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function oidc_endpoints_on_other_internal_hosts_are_refused(): void
    {
        Http::fake([
            'https://idp.example.com/*' => Http::response([
                'authorization_endpoint' => 'https://idp.example.com/authorize',
                'token_endpoint' => 'https://consul.intern.example/v1/agent',
                'userinfo_endpoint' => 'https://idp.example.com/userinfo',
            ]),
        ]);

        $this->expectException(RuntimeException::class);

        app(OidcApi::class)->testConnection(
            $this->oidcSource('https://idp.example.com/.well-known/openid-configuration')
        );
    }

    #[Test]
    public function oidc_endpoints_on_public_hosts_pass_and_are_pinned(): void
    {
        Http::fake([
            'https://idp.example.com/*' => Http::response([
                'authorization_endpoint' => 'https://idp.example.com/authorize',
                'token_endpoint' => 'https://oauth2.example.org/token',
                'userinfo_endpoint' => 'https://idp.example.com/userinfo',
            ]),
        ]);

        $this->assertTrue(app(OidcApi::class)->testConnection(
            $this->oidcSource('https://idp.example.com/.well-known/openid-configuration')
        ));

        $options = OidcEndpointGuard::requestOptions('https://oauth2.example.org/token', 'https://idp.example.com/x');
        $this->assertFalse($options['allow_redirects']);
        $this->assertSame(['oauth2.example.org:443:203.0.113.10'], $options['curl'][CURLOPT_RESOLVE]);
    }

    #[Test]
    public function an_internal_idp_saved_before_the_url_check_keeps_working_on_its_own_host_only(): void
    {
        $discovery = 'https://sso.intern.example/.well-known/openid-configuration';

        $this->assertSame(
            ['allow_redirects' => false],
            OidcEndpointGuard::requestOptions('https://sso.intern.example/token', $discovery)
        );

        $this->expectException(RuntimeException::class);
        OidcEndpointGuard::requestOptions('https://vault.intern.example/token', $discovery);
    }

    #[Test]
    public function the_socialite_client_follows_no_redirects_and_checks_every_target(): void
    {
        $provider = app(\Laravel\Socialite\Contracts\Factory::class)->buildProvider(GenericOidcProvider::class, [
            'client_id' => 'artwork',
            'client_secret' => 'secret',
            'redirect' => 'https://artwork.example/callback',
        ]);
        $provider->setDiscoveryUrl('https://idp.example.com/.well-known/openid-configuration');

        $method = new ReflectionMethod($provider, 'getHttpClient');
        /** @var Client $client */
        $client = $method->invoke($provider);

        $this->assertFalse($client->getConfig('allow_redirects'));

        $this->expectException(RuntimeException::class);
        $client->get('https://metadata.intern.example/latest/');
    }

    // ---------------------------------------------------------------------------------------
    // F85: Webhook zur Sendezeit
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function a_webhook_whose_host_now_resolves_internally_is_not_delivered(): void
    {
        Http::fake();
        $delivery = $this->webhookDelivery('https://hooks.example.com/artwork');

        // DNS-Rebinding nach dem Speichern.
        PublicUrlRule::resolveUsing(static fn (): array => ['127.0.0.1']);

        try {
            (new SendWebhookJob($delivery->getKey()))->handle(app(WebhookSignature::class));
            $this->fail('Die Zustellung an ein internes Ziel hätte scheitern müssen.');
        } catch (RuntimeException) {
        }

        Http::assertNothingSent();
        $fresh = $delivery->fresh();
        $this->assertSame(WebhookDeliveryStatus::FAILED, $fresh->status);
        $this->assertStringContainsString('not allowed', (string) $fresh->error);
    }

    #[Test]
    public function a_webhook_to_a_public_host_is_still_delivered_pinned(): void
    {
        Http::fake(['*' => Http::response('', 200)]);
        $delivery = $this->webhookDelivery('https://hooks.example.com/artwork');

        (new SendWebhookJob($delivery->getKey()))->handle(app(WebhookSignature::class));

        $this->assertSame(WebhookDeliveryStatus::SUCCESS, $delivery->fresh()->status);
        $this->assertSame(
            ['hooks.example.com:443:203.0.113.10'],
            PublicUrlRule::pinnedRequestOptions('https://hooks.example.com/artwork')['curl'][CURLOPT_RESOLVE]
        );
    }

    // ---------------------------------------------------------------------------------------
    // F87: Verbindungstest einer ungespeicherten Konfiguration
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function the_unsaved_config_test_refuses_internal_discovery_urls(): void
    {
        Http::fake();
        $this->actingAsAdmin();

        $this->postJson(route('tool.external-user-management.sources.test-connection-config'), [
            'type' => 'identity_provider',
            'config' => ['discovery_url' => 'https://keycloak.intern.example/.well-known/openid-configuration'],
        ])->assertUnprocessable()->assertJsonValidationErrors('config.discovery_url');

        $this->postJson(route('tool.external-user-management.sources.test-connection-config'), [
            'type' => 'identity_provider',
            'config' => ['issuer' => 'https://10.0.0.5:8443/realms/x'],
        ])->assertUnprocessable()->assertJsonValidationErrors('config.issuer');

        Http::assertNothingSent();
    }

    #[Test]
    public function the_unsaved_config_test_still_checks_public_identity_providers(): void
    {
        Http::fake([
            'https://idp.example.com/*' => Http::response([
                'authorization_endpoint' => 'https://idp.example.com/authorize',
                'token_endpoint' => 'https://idp.example.com/token',
                'userinfo_endpoint' => 'https://idp.example.com/userinfo',
            ]),
        ]);
        $this->actingAsAdmin();

        $this->postJson(route('tool.external-user-management.sources.test-connection-config'), [
            'type' => 'identity_provider',
            'config' => ['discovery_url' => 'https://idp.example.com/.well-known/openid-configuration'],
        ])->assertOk()->assertJson(['success' => true]);
    }

    // ---------------------------------------------------------------------------------------
    // F91: externe Routen
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function anonymous_external_requests_do_not_reveal_whether_a_project_exists(): void
    {
        $this->enableExternalAccess();
        $project = Project::factory()->create();
        $tab = ProjectTab::factory()->create();
        $missingProjectId = Project::query()->max('id') + 1000;

        $existing = $this->get('/external/projects/' . $project->id . '/tabs/' . $tab->id);
        $missing = $this->get('/external/projects/' . $missingProjectId . '/tabs/' . $tab->id);

        $existing->assertRedirect(route('external.login.form'));
        $missing->assertRedirect(route('external.login.form'));

        $this->getJson('/external/projects/' . $project->id . '/tabs/' . $tab->id)->assertUnauthorized();
        $this->getJson('/external/projects/' . $missingProjectId . '/tabs/' . $tab->id)->assertUnauthorized();
    }

    // ---------------------------------------------------------------------------------------
    // F92: signierter App-Download
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function unsigned_app_downloads_answer_the_same_for_existing_and_missing_files(): void
    {
        $file = $this->projectFile();
        $missingId = ProjectFile::query()->withTrashed()->max('id') + 1000;

        $this->get('/api/app/v1/files/' . $file->id)->assertForbidden();
        $this->get('/api/app/v1/files/' . $missingId)->assertForbidden();
    }

    #[Test]
    public function signed_app_downloads_still_work(): void
    {
        Storage::fake();
        $file = $this->projectFile();
        $member = User::factory()->create();
        Project::query()->findOrFail($file->project_id)->users()->attach($member->id);
        Storage::put($file->storagePath(), 'content');

        $url = URL::temporarySignedRoute('app.v1.files.download', now()->addMinutes(5), [
            'projectFile' => $file->id,
            'user' => $member->id,
        ]);

        $this->get($url)->assertOk();
    }

    // ---------------------------------------------------------------------------------------
    // Hilfen
    // ---------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $config
     */
    private function ldapSource(array $config = []): ExternalUserSource
    {
        return ExternalUserSource::query()->create([
            'name' => 'Verzeichnis',
            'active' => true,
            'type' => 'ldap',
            'config' => array_merge(['host' => 'ldap.haus.test', 'base_dn' => 'dc=haus,dc=test'], $config),
        ]);
    }

    private function oidcSource(string $discoveryUrl): ExternalUserSource
    {
        $source = new ExternalUserSource();
        $source->type = 'identity_provider';
        $source->config = ['discovery_url' => $discoveryUrl];

        return $source;
    }

    private function ldapBoundUser(ExternalUserSource $source, string $subject, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->forceFill([
            'auth_provider' => 'ldap',
            'auth_provider_id' => $subject,
            'auth_provider_issuer' => $source->resolvedIssuer(),
            'ad_managed' => true,
            'ad_identifier' => $subject,
        ])->save();

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(string $identifier, string $email, string $firstName = 'Kim'): array
    {
        return [
            'identifier' => $identifier,
            'email' => $email,
            'email_verified' => true,
            'first_name' => $firstName,
            'last_name' => 'Klar',
            'groups' => [],
            'meta_data' => ['distinguished_name' => 'uid=' . Str::slug($identifier) . ',dc=haus,dc=test'],
        ];
    }

    /**
     * Verzeichnis-Attrappe: der Bind gelingt und liefert $profile; die Zählungen beantworten, wie oft
     * Adresse bzw. Identifier im Verzeichnis vorkommen.
     *
     * @param array<string, mixed> $profile
     */
    private function mockDirectory(array $profile, int $emailCount = 1, int $identifierCount = 1): void
    {
        $this->mock(LdapService::class, function ($mock) use ($profile, $emailCount, $identifierCount): void {
            $mock->shouldReceive('authenticateAndFetch')->andReturn($profile);
            $mock->shouldReceive('countEntriesWithEmail')->andReturn($emailCount);
            $mock->shouldReceive('countEntriesWithIdentifier')->andReturn($identifierCount);
        });
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @return array{total:int, synced:int, skipped:int}
     */
    private function syncLdap(ExternalUserSource $source, array $entries): array
    {
        $this->mock(MailService::class, function ($mock): void {
            $mock->shouldReceive('sendExternalUserImported');
        });
        $this->mock(LdapService::class, function ($mock) use ($entries): void {
            $mock->shouldReceive('fetchUsers')->andReturn(collect($entries));
            $mock->shouldReceive('countEntriesWithEmail')->andReturn(1);
            $mock->shouldReceive('countEntriesWithIdentifier')->andReturn(0);
        });

        return app(ExternalUserSyncService::class)->syncSource($source);
    }

    private function authorizeUrl(PassportClient $client): string
    {
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return '/oauth/authorize?' . http_build_query([
            'client_id' => $client->getKey(),
            'response_type' => 'code',
            'redirect_uri' => 'http://localhost',
            'scope' => 'calendar:read',
            'state' => Str::random(40),
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);
    }

    private function webhookDelivery(string $url): WebhookDelivery
    {
        $endpoint = WebhookEndpoint::create([
            'name' => 'Empfänger ' . Str::random(6),
            'url' => $url,
            'secret' => 'secret-' . Str::random(16),
            'subscribed_events' => ['webhook.test'],
            'is_active' => true,
        ]);

        return WebhookDelivery::create([
            'webhook_endpoint_id' => $endpoint->getKey(),
            'event_name' => 'webhook.test',
            'payload' => ['foo' => 'bar'],
            'status' => WebhookDeliveryStatus::PENDING,
        ]);
    }

    private function projectFile(): ProjectFile
    {
        $project = Project::factory()->create();

        return ProjectFile::query()->forceCreate([
            'project_id' => $project->id,
            'name' => 'Plan.pdf',
            'basename' => uniqid() . 'Plan.pdf',
        ]);
    }

    private function enableExternalAccess(): void
    {
        $settings = app(ExternalAccessSettings::class);
        $settings->enabled = true;
        $settings->save();
    }
}
