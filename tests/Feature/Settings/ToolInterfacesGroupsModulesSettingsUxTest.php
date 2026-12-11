<?php

namespace Tests\Feature\Settings;

use Artwork\Modules\ExternalUserManagement\Models\ExternalUser;
use Artwork\Modules\ExternalUserManagement\Models\ExternalUserGroupMapping;
use Artwork\Modules\ExternalUserManagement\Models\ExternalUserSource;
use Artwork\Modules\ExternalUserManagement\Service\ExternalUserSyncService;
use Artwork\Modules\ExternalUserManagement\Service\LdapService;
use Artwork\Modules\GeneralSettings\Models\FormatSettings;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\SageApiSettings\Models\SageApiSettings;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\Webhook\Enums\WebhookDeliveryStatus;
use Artwork\Modules\Webhook\Models\WebhookDelivery;
use Artwork\Modules\Webhook\Models\WebhookEndpoint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Feature\FeatureTestCase;

/**
 * Tool-Einstellungen: Schnittstellen (Sage, Webhooks), externe Nutzerverwaltung
 * (Gruppenzuordnungen, letzter Abgleich), Modul-Sichtbarkeiten und regionale Formate.
 */
final class ToolInterfacesGroupsModulesSettingsUxTest extends FeatureTestCase
{
    private const string GROUP_DN = 'cn=technik,ou=groups,dc=example,dc=test';

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function sagePayload(array $overrides = []): array
    {
        return array_merge([
            'host' => 'https://sage.theater.example',
            'endpoint' => '/sdata/bookings',
            'user' => 'artwork',
            'password' => 'streng-geheim',
            'bookingDate' => '2026-12-01',
            'fetchTime' => '03:00',
            'enabled' => true,
            'verify_ssl' => true,
        ], $overrides);
    }

    private function ldapSource(string $name = 'Haus-LDAP'): ExternalUserSource
    {
        return ExternalUserSource::query()->create([
            'name' => $name,
            'active' => true,
            'type' => 'ldap',
            'config' => [
                'host' => 'ldaps://ldap.example.test',
                'bind_dn' => 'cn=service,dc=example,dc=test',
                'bind_password' => 'bind-geheimnis',
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function mapping(ExternalUserSource $source, array $overrides = []): ExternalUserGroupMapping
    {
        return ExternalUserGroupMapping::query()->create(array_merge([
            'source_id' => $source->id,
            'ad_group_dn' => self::GROUP_DN,
            'ad_group_name' => 'Technik',
            'permission_ids' => [],
            'role_ids' => [],
        ], $overrides));
    }

    /**
     * @param list<string> $groups
     */
    private function linkedAccount(ExternalUserSource $source, array $groups, ?User $user = null): ExternalUser
    {
        $user ??= User::factory()->create();

        return ExternalUser::query()->create([
            'source_id' => $source->id,
            'user_id' => $user->id,
            'identification' => 'guid-' . $user->id . '-' . $source->id,
            'meta_data' => ['security_groups' => $groups, 'mail' => $user->email],
        ]);
    }

    // --- Schnittstellen: Sage ---

    #[Test]
    public function the_sage_card_is_offered_before_anything_was_saved(): void
    {
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $this->get(route('tool.interfaces'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Interfaces/Index')
                ->where('canManageTokens', true)
                ->where('sageSettings', null));
    }

    #[Test]
    public function saving_the_sage_connection_stores_it_and_flashes_a_message(): void
    {
        config(['services.sage.enabled' => true]);
        Http::fake(['*' => Http::response(['$resources' => []])]);
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $this->from(route('tool.interfaces'))
            ->post(route('tool.interfaces.sage.update'), $this->sagePayload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('tool.interfaces'));

        $settings = SageApiSettings::query()->sole();
        $this->assertSame('https://sage.theater.example', $settings->host);
        $this->assertSame('streng-geheim', $settings->password);
        $this->assertTrue($settings->enabled);
        $this->assertTrue(session()->has('success') || session()->has('error'));
    }

    #[Test]
    public function the_sage_password_never_reaches_the_page_props(): void
    {
        SageApiSettings::query()->create($this->sagePayload());
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $response = $this->get(route('tool.interfaces'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sageSettings.host', 'https://sage.theater.example')
                ->where('sageSettings.has_password', true)
                ->where('sageSettings.enabled', true)
                ->missing('sageSettings.password'));

        $this->assertStringNotContainsString('streng-geheim', (string) $response->getContent());
    }

    #[Test]
    public function sage_validation_errors_are_reported_per_field(): void
    {
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $this->post(route('tool.interfaces.sage.update'), $this->sagePayload([
            'host' => 'http://sage.theater.example',
            'endpoint' => 'https://anderswo.example/sammeln',
            'user' => '',
            'bookingDate' => 'kein-datum',
            'enabled' => 'jein',
        ]))->assertSessionHasErrors(['host', 'endpoint', 'user', 'bookingDate', 'enabled']);

        $this->assertSame(0, SageApiSettings::query()->count());
    }

    #[Test]
    public function missing_sage_fields_are_validation_errors_and_not_server_errors(): void
    {
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $this->post(route('tool.interfaces.sage.update'), [])
            ->assertSessionHasErrors(['host', 'endpoint', 'user', 'password']);

        $this->assertSame(0, SageApiSettings::query()->count());
    }

    #[Test]
    public function the_first_sage_save_works_without_the_enabled_switch_in_the_request(): void
    {
        config(['services.sage.enabled' => true]);
        Http::fake(['*' => Http::response(['$resources' => []])]);
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $payload = $this->sagePayload();
        unset($payload['enabled'], $payload['verify_ssl'], $payload['bookingDate'], $payload['fetchTime']);

        $this->post(route('tool.interfaces.sage.update'), $payload)->assertSessionHasNoErrors();

        $settings = SageApiSettings::query()->sole();
        $this->assertFalse($settings->enabled);
        $this->assertNotSame(__('flash-messages.interfaces.failed_to_save'), session('error'));
    }

    #[Test]
    public function an_empty_password_keeps_the_stored_one_but_a_new_host_requires_it_again(): void
    {
        config(['services.sage.enabled' => true]);
        Http::fake(['*' => Http::response(['$resources' => []])]);
        SageApiSettings::query()->create($this->sagePayload());
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $this->post(route('tool.interfaces.sage.update'), $this->sagePayload([
            'password' => '',
            'user' => 'buchhaltung',
        ]))->assertSessionHasNoErrors();
        $settings = SageApiSettings::query()->sole();
        $this->assertSame('buchhaltung', $settings->user);
        $this->assertSame('streng-geheim', $settings->password);

        $this->post(route('tool.interfaces.sage.update'), $this->sagePayload([
            'password' => '',
            'host' => 'https://anderer-host.example',
        ]))->assertSessionHasErrors('password');
        $this->assertSame('https://sage.theater.example', SageApiSettings::query()->sole()->host);
    }

    #[Test]
    public function sage_settings_cannot_be_saved_without_the_tool_settings_permission(): void
    {
        $this->actingAsUserWith([PermissionEnum::WEBHOOKS_MANAGE->value]);

        $this->post(route('tool.interfaces.sage.update'), $this->sagePayload())->assertForbidden();
        $this->assertSame(0, SageApiSettings::query()->count());

        // Mit dem Webhook-Recht allein bleibt die Sage-Karte ohne Daten
        $this->get(route('tool.interfaces'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('canManageTokens', false)
                ->where('sageSettings', null));
    }

    // --- Schnittstellen: Webhooks ---

    #[Test]
    public function webhook_endpoints_come_with_their_delivery_count_and_without_their_secret(): void
    {
        $endpoint = WebhookEndpoint::query()->create([
            'name' => 'Ticketshop',
            'url' => 'https://shop.example.test/hooks',
            'secret' => 'signatur-geheimnis',
            'subscribed_events' => ['webhook.test'],
            'is_active' => true,
        ]);
        foreach ([1, 2] as $attempt) {
            WebhookDelivery::query()->create([
                'webhook_endpoint_id' => $endpoint->id,
                'event_name' => 'webhook.test',
                'payload' => ['n' => $attempt],
                'attempt' => $attempt,
                'status' => WebhookDeliveryStatus::SUCCESS,
            ]);
        }
        $this->actingAsUserWith([PermissionEnum::WEBHOOKS_MANAGE->value]);

        $response = $this->get(route('tool.interfaces'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('canManageWebhooks', true)
                ->where('webhookEndpoints.0.name', 'Ticketshop')
                ->where('webhookEndpoints.0.deliveries_count', 2)
                ->missing('webhookEndpoints.0.secret'));

        $this->assertStringNotContainsString('signatur-geheimnis', (string) $response->getContent());
    }

    // --- Externe Nutzerverwaltung ---

    #[Test]
    public function directory_secrets_and_directory_accounts_never_reach_the_page_props(): void
    {
        $source = $this->ldapSource();
        $this->linkedAccount($source, [self::GROUP_DN]);
        ExternalUserSource::query()->create([
            'name' => 'SSO',
            'active' => true,
            'type' => 'identity_provider',
            'config' => ['client_id' => 'artwork', 'client_secret' => 'oidc-geheimnis'],
        ]);
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $response = $this->get(route('tool.external-user-management'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('ExternalUserManagement/Index')
                ->has('sources', 2)
                ->where('sources.0.name', 'Haus-LDAP')
                ->where('sources.0.config.host', 'ldaps://ldap.example.test')
                ->missing('sources.0.config.bind_password')
                ->missing('sources.0.external_users')
                ->where('sources.0.external_users_count', 1)
                ->where('sources.1.config.client_id', 'artwork')
                ->missing('sources.1.config.client_secret'));

        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('bind-geheimnis', $content);
        $this->assertStringNotContainsString('oidc-geheimnis', $content);
    }

    #[Test]
    public function each_group_mapping_reports_the_accounts_that_were_in_its_group_at_the_last_sync(): void
    {
        $source = $this->ldapSource();
        $otherSource = $this->ldapSource('Zweites LDAP');
        $technik = $this->mapping($source);
        $empty = $this->mapping($source, [
            'ad_group_dn' => 'cn=leer,ou=groups,dc=example,dc=test',
            'ad_group_name' => 'Ohne Mitglieder',
        ]);

        $this->linkedAccount($source, [self::GROUP_DN, 'cn=alle,dc=example,dc=test']);
        $this->linkedAccount($source, [self::GROUP_DN]);
        $this->linkedAccount($source, ['cn=alle,dc=example,dc=test']);
        // Gleiche Gruppe, aber andere Quelle: zählt nicht
        $this->linkedAccount($otherSource, [self::GROUP_DN]);
        // Verzeichniseintrag ohne artwork-Konto: zählt nicht
        ExternalUser::query()->create([
            'source_id' => $source->id,
            'user_id' => null,
            'identification' => 'guid-ohne-konto',
            'meta_data' => ['security_groups' => [self::GROUP_DN]],
        ]);
        // Gelöschte Verknüpfung: zählt nicht
        $this->linkedAccount($source, [self::GROUP_DN])->delete();

        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $this->get(route('tool.external-user-management'))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use ($technik, $empty): void {
                $page->where('sources.0.name', 'Haus-LDAP')
                    ->where('sources.0.external_users_count', 3)
                    ->has('sources.0.group_mappings', 2)
                    ->where('sources.1.external_users_count', 1);

                $mappings = collect($page->toArray()['props']['sources'][0]['group_mappings'])->keyBy('id');
                $this->assertSame('Technik', $mappings[$technik->id]['ad_group_name']);
                $this->assertSame(2, $mappings[$technik->id]['affected_accounts_count']);
                $this->assertTrue($mappings[$technik->id]['can_delete']);
                $this->assertSame(0, $mappings[$empty->id]['affected_accounts_count']);
            });
    }

    #[Test]
    public function a_group_mapping_is_deleted_with_a_message_and_disappears_from_the_page(): void
    {
        $source = $this->ldapSource();
        $mapping = $this->mapping($source);
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $this->from(route('tool.external-user-management'))
            ->delete(route('tool.external-user-management.group-mappings.destroy', $mapping))
            ->assertRedirect(route('tool.external-user-management'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted($mapping);
        $this->get(route('tool.external-user-management'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('sources.0.group_mappings', 0));
    }

    #[Test]
    public function the_page_only_offers_deleting_a_mapping_to_people_who_may_delete_it(): void
    {
        $source = $this->ldapSource();
        $adminRole = Role::findOrCreate(RoleEnum::ARTWORK_ADMIN->value, 'web');
        $foreignPermission = Permission::findOrCreate(PermissionEnum::BUDGET_SETTINGS_UPDATE->value, 'web');
        $adminMapping = $this->mapping($source, ['ad_group_name' => 'A Admins', 'role_ids' => [$adminRole->id]]);
        $foreignMapping = $this->mapping($source, [
            'ad_group_dn' => 'cn=budget,ou=groups,dc=example,dc=test',
            'ad_group_name' => 'B Budget',
            'permission_ids' => [$foreignPermission->id],
        ]);
        $plainMapping = $this->mapping($source, [
            'ad_group_dn' => 'cn=alle,ou=groups,dc=example,dc=test',
            'ad_group_name' => 'C Alle',
        ]);

        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);

        $this->get(route('tool.external-user-management'))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (
                $adminMapping,
                $foreignMapping,
                $plainMapping
            ): void {
                $mappings = collect($page->toArray()['props']['sources'][0]['group_mappings'])->keyBy('id');
                $this->assertFalse($mappings[$adminMapping->id]['can_delete']);
                $this->assertFalse($mappings[$foreignMapping->id]['can_delete']);
                $this->assertTrue($mappings[$plainMapping->id]['can_delete']);
            });

        // Die Anzeige folgt derselben Regel wie das Löschen selbst
        $this->delete(route('tool.external-user-management.group-mappings.destroy', $adminMapping))->assertForbidden();
        $this->delete(route('tool.external-user-management.group-mappings.destroy', $foreignMapping))
            ->assertForbidden();
        $this->assertNotSoftDeleted($adminMapping);
        $this->assertNotSoftDeleted($foreignMapping);

        $this->actingAsAdmin();
        $this->get(route('tool.external-user-management'))
            ->assertInertia(function (AssertableInertia $page): void {
                $mappings = collect($page->toArray()['props']['sources'][0]['group_mappings']);
                $this->assertTrue($mappings->every(fn (array $mapping): bool => $mapping['can_delete'] === true));
            });
        $this->delete(route('tool.external-user-management.group-mappings.destroy', $adminMapping))->assertRedirect();
        $this->assertSoftDeleted($adminMapping);
    }

    #[Test]
    public function group_mappings_cannot_be_deleted_without_the_tool_settings_permission(): void
    {
        $mapping = $this->mapping($this->ldapSource());
        $this->actingAsUserWith([PermissionEnum::PROJECT_VIEW->value]);

        $this->delete(route('tool.external-user-management.group-mappings.destroy', $mapping))->assertForbidden();
        $this->get(route('tool.external-user-management'))->assertForbidden();
        $this->assertNotSoftDeleted($mapping);
    }

    #[Test]
    public function a_completed_synchronization_is_remembered_at_the_source_and_shown_on_the_page(): void
    {
        $source = $this->ldapSource();
        $this->assertNull($source->fresh()->last_synced_at);

        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);
        $this->get(route('tool.external-user-management'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('sources.0.last_synced_at', null));

        $this->mock(LdapService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('fetchUsers')->once()->andReturn(collect());
        });
        $updatedAtBefore = $source->fresh()->updated_at;

        Carbon::setTestNow('2026-12-11 09:30:00');
        try {
            $this->mock(\Artwork\Core\Mail\MailService::class);
            $result = app(ExternalUserSyncService::class)->syncSource($source);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame(['total' => 0, 'synced' => 0, 'skipped' => 0], $result);
        $fresh = $source->fresh();
        $this->assertSame('2026-12-11 09:30:00', $fresh->last_synced_at?->format('Y-m-d H:i:s'));
        $this->assertTrue($updatedAtBefore->equalTo($fresh->updated_at));

        $this->get(route('tool.external-user-management'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources.0.last_synced_at', fn (?string $value): bool => $value !== null
                    && Carbon::parse($value)->equalTo(Carbon::parse('2026-12-11 09:30:00'))));
    }

    #[Test]
    public function a_failed_synchronization_does_not_count_as_last_synchronization(): void
    {
        $source = $this->ldapSource();
        $this->mock(LdapService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('fetchUsers')->once()->andThrow(new \RuntimeException('LDAP nicht erreichbar'));
        });

        try {
            $this->mock(\Artwork\Core\Mail\MailService::class);
            app(ExternalUserSyncService::class)->syncSource($source);
            $this->fail('Der Abgleich hätte scheitern müssen.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('LDAP nicht erreichbar', $exception->getMessage());
        }

        $this->assertNull($source->fresh()->last_synced_at);
    }

    // --- Modul-Sichtbarkeiten ---

    #[Test]
    public function a_module_switch_is_saved_with_the_tool_settings_permission(): void
    {
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);
        $before = app(ModuleSettings::class)->refresh()->crm;

        $this->get(route('tool.module-settings.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('ModuleSettings/Index')
                ->where('moduleSettings.crm', $before)
                ->has('moduleSettings.projects'));

        $this->from(route('tool.module-settings.index'))
            ->patch(route('tool.module-settings.update'), ['menu' => 'crm', 'enabled' => !$before])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('tool.module-settings.index'))
            ->assertSessionHas('success');
        $this->assertSame(!$before, app(ModuleSettings::class)->refresh()->crm);

        $this->get(route('tool.module-settings.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('moduleSettings.crm', !$before));

        $this->patch(route('tool.module-settings.update'), ['menu' => 'crm', 'enabled' => $before])->assertRedirect();
        $this->assertSame($before, app(ModuleSettings::class)->refresh()->crm);
    }

    #[Test]
    public function a_module_switch_is_refused_without_the_tool_settings_permission(): void
    {
        $this->actingAsUserWith([PermissionEnum::WEBHOOKS_MANAGE->value]);
        $before = app(ModuleSettings::class)->refresh()->crm;

        $this->get(route('tool.module-settings.index'))->assertForbidden();
        $this->patch(route('tool.module-settings.update'), ['menu' => 'crm', 'enabled' => !$before])
            ->assertForbidden();

        $this->assertSame($before, app(ModuleSettings::class)->refresh()->crm);
    }

    #[Test]
    public function a_rejected_module_switch_leaves_the_stored_state_untouched(): void
    {
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);
        $before = app(ModuleSettings::class)->refresh()->inventory;

        $this->patch(route('tool.module-settings.update'), ['menu' => 'inventory'])
            ->assertSessionHasErrors('enabled');
        $this->patch(route('tool.module-settings.update'), ['enabled' => !$before])
            ->assertSessionHasErrors('menu');
        $this->patch(route('tool.module-settings.update'), ['menu' => 'gibt_es_nicht', 'enabled' => !$before])
            ->assertSessionHasErrors('menu');

        $this->assertSame($before, app(ModuleSettings::class)->refresh()->inventory);
    }

    // --- Regionale Formate ---

    #[Test]
    public function a_single_format_selection_is_saved_with_a_message(): void
    {
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);
        $settings = app(FormatSettings::class);
        $otherCurrency = collect(FormatSettings::CURRENCIES)->first(
            fn (string $currency): bool => $currency !== $settings->currency
        );

        $this->from(route('tool.formats'))
            ->patch(route('tool.formats.update'), [
                'number_locale' => $settings->number_locale,
                'currency' => $otherCurrency,
                'date_format' => $settings->date_format,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('tool.formats'))
            ->assertSessionHas('success');

        $this->get(route('tool.formats'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('ToolSettings/Formats/Index')
                ->where('formatSettings.currency', $otherCurrency)
                ->where('formatSettings.number_locale', $settings->number_locale)
                ->where('currencies', FormatSettings::CURRENCIES));
    }

    #[Test]
    public function incomplete_or_unknown_format_values_are_rejected_and_nothing_changes(): void
    {
        $this->actingAsUserWith([PermissionEnum::SETTINGS_UPDATE->value]);
        $currencyBefore = app(FormatSettings::class)->currency;
        $otherCurrency = collect(FormatSettings::CURRENCIES)->first(
            fn (string $currency): bool => $currency !== $currencyBefore
        );

        $this->patch(route('tool.formats.update'), ['currency' => $otherCurrency])
            ->assertSessionHasErrors(['number_locale', 'date_format']);
        $this->patch(route('tool.formats.update'), [
            'number_locale' => FormatSettings::NUMBER_LOCALES[0],
            'currency' => 'BTC',
            'date_format' => FormatSettings::DATE_FORMATS[0],
        ])->assertSessionHasErrors('currency');
        $this->patch(route('tool.formats.update'), [])
            ->assertSessionHasErrors(['number_locale', 'currency', 'date_format']);

        $this->assertSame($currencyBefore, app(FormatSettings::class)->refresh()->currency);
    }

    #[Test]
    public function formats_cannot_be_changed_without_the_tool_settings_permission(): void
    {
        $this->actingAsUserWith([PermissionEnum::WEBHOOKS_MANAGE->value]);
        $currencyBefore = app(FormatSettings::class)->currency;

        $this->get(route('tool.formats'))->assertForbidden();
        $this->patch(route('tool.formats.update'), [
            'number_locale' => FormatSettings::NUMBER_LOCALES[0],
            'currency' => FormatSettings::CURRENCIES[0],
            'date_format' => FormatSettings::DATE_FORMATS[0],
        ])->assertForbidden();

        $this->assertSame($currencyBefore, app(FormatSettings::class)->refresh()->currency);
    }
}
