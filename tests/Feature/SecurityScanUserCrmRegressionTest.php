<?php

namespace Tests\Feature;

use Artwork\Modules\Crm\Enums\CrmPropertyTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Models\CrmPropertyGroup;
use Artwork\Modules\Crm\Models\CrmPropertyValue;
use Artwork\Modules\ExternalAccess\DTOs\InviteExternalCommand;
use Artwork\Modules\ExternalAccess\Enums\InviteSource;
use Artwork\Modules\ExternalAccess\Exceptions\ExistingContactRequiresCrmViewException;
use Artwork\Modules\ExternalAccess\Models\ExternalAccess;
use Artwork\Modules\ExternalAccess\Services\ExternalAccessService;
use Artwork\Modules\ExternalAccess\Settings\ExternalAccessSettings;
use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\Freelancer\Models\Freelancer;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Invitation\Models\Invitation;
use Artwork\Modules\Manufacturer\Models\Manufacturer;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\ServiceProvider\Models\ServiceProvider;
use Artwork\Modules\Ticketing\Models\TicketingConnection;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;

/**
 * Sicherheits-Scan 02.12.2026, Runde B4: Nutzerdaten, CRM, externe Zugänge, Materialausgaben,
 * Hersteller (F1, F14, F26, F38, F39, F44, F66, F93, F94).
 */
final class SecurityScanUserCrmRegressionTest extends FeatureTestCase
{
    // ---------------------------------------------------------------------------------------
    // F1: Nutzer*innenliste ohne Freelancer-/Dienstleisterdaten, Einladungen nur für Personalverwaltung
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function user_list_sends_no_external_worker_data_and_no_invitations_to_plain_staff(): void
    {
        Freelancer::factory()->create(['email' => 'freelancer@example.test', 'street' => 'Geheimweg 1']);
        ServiceProvider::factory()->create();
        Invitation::factory()->create(['email' => 'invitee@example.test']);
        $this->actingAsUserWith([PermissionEnum::USERS_VIEW->value]);

        $this->get(route('users'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Users/Index')
                ->missing('freelancers')
                ->missing('serviceProviders')
                ->where('invitedUsers', []));
    }

    #[Test]
    public function personnel_managers_see_pending_invitations_without_token_and_rights(): void
    {
        $invitation = Invitation::factory()->create(['email' => 'invitee@example.test']);
        $this->actingAsUserWith([PermissionEnum::MA_MANAGER->value]);

        $this->get(route('users'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Users/Index')
                ->has('invitedUsers', 1)
                ->where('invitedUsers.0.id', $invitation->id)
                ->where('invitedUsers.0.email', 'invitee@example.test')
                ->missing('invitedUsers.0.token')
                ->missing('invitedUsers.0.permissions')
                ->missing('invitedUsers.0.roles'));

        $this->assertArrayNotHasKey('token', $invitation->fresh()->toArray());
    }

    // ---------------------------------------------------------------------------------------
    // F14: Materialausgaben über Nutzungs- und Planungszellen-Endpunkte
    // ---------------------------------------------------------------------------------------

    private function articleWithExternalIssue(): array
    {
        $article = InventoryArticle::factory()->create(['quantity' => 5, 'is_detailed_quantity' => false]);
        $issue = ExternalIssue::factory()->create([
            'name' => 'Verleih an Privatperson',
            'external_name' => 'Erika Ausleiherin',
            'external_email' => 'erika@privat.test',
            'external_phone' => '0171 1234567',
            'external_address' => 'Privatstraße 7',
            'issue_date' => '2026-11-09',
            'return_date' => '2026-11-11',
        ]);
        $issue->articles()->attach($article->id, ['quantity' => 2]);

        return [$article, $issue];
    }

    #[Test]
    public function usage_data_hides_borrower_details_from_people_without_material_issue_rights(): void
    {
        [$article, $issue] = $this->articleWithExternalIssue();
        $this->actingAsUserWith([]);

        $response = $this->getJson(route('inventory.articles.usage', [
            'article_id' => $article->id,
            'start_date' => '2026-11-09',
            'end_date' => '2026-11-11',
        ]))
            ->assertOk()
            ->assertJsonPath('data.peak_usage', 2)
            ->assertJsonCount(1, 'data.external')
            ->assertJsonPath('data.external.0.id', $issue->id)
            ->assertJsonPath('data.external.0.restricted', true)
            ->assertJsonPath('data.external.0.name', null)
            ->assertJsonPath('data.external.0.issue_date', '2026-11-09')
            ->assertJsonPath('data.external.0.articles.0.pivot.quantity', 2)
            ->assertJsonMissingPath('data.external.0.external_email')
            ->assertJsonMissingPath('data.external.0.external_name');

        $this->assertStringNotContainsString('erika@privat.test', (string) $response->getContent());
        $this->assertStringNotContainsString('Privatstraße', (string) $response->getContent());
    }

    #[Test]
    public function usage_data_keeps_full_issue_details_for_inventory_disposition(): void
    {
        [$article] = $this->articleWithExternalIssue();
        $this->actingAsUserWith([PermissionEnum::INVENTORY_DISPOSITION->value]);

        $this->getJson(route('inventory.articles.usage', [
            'article_id' => $article->id,
            'start_date' => '2026-11-09',
            'end_date' => '2026-11-11',
        ]))
            ->assertOk()
            ->assertJsonPath('data.external.0.external_email', 'erika@privat.test')
            ->assertJsonPath('data.external.0.name', 'Verleih an Privatperson')
            ->assertJsonMissingPath('data.external.0.restricted');
    }

    #[Test]
    public function usage_data_keeps_details_for_the_issuing_person(): void
    {
        [$article, $issue] = $this->articleWithExternalIssue();
        $issuer = $this->actingAsUserWith([]);
        $issue->forceFill(['issued_by_id' => $issuer->id])->save();

        $this->getJson(route('inventory.articles.usage', [
            'article_id' => $article->id,
            'start_date' => '2026-11-09',
            'end_date' => '2026-11-11',
        ]))
            ->assertOk()
            ->assertJsonPath('data.external.0.external_email', 'erika@privat.test');
    }

    #[Test]
    public function planning_cell_details_need_inventory_disposition(): void
    {
        [$article] = $this->articleWithExternalIssue();
        $this->actingAsUserWith([]);

        $this->getJson(route('inventory.articles.planning-cell', [
            'article_id' => $article->id,
            'date' => '2026-11-10',
        ]))->assertForbidden();
    }

    // ---------------------------------------------------------------------------------------
    // F26: Kontaktsuche sucht nicht in vertraulichen Gruppen
    // ---------------------------------------------------------------------------------------

    /**
     * @return array{contact: CrmContact}
     */
    private function contactWithConfidentialAndPublicText(): array
    {
        $type = CrmContactType::query()->create(['name' => 'Partner', 'slug' => 'partner-' . uniqid()]);
        $confidential = CrmPropertyGroup::query()->create(['name' => 'Bank', 'is_confidential' => true]);
        $public = CrmPropertyGroup::query()->create(['name' => 'Allgemein', 'is_confidential' => false]);
        $iban = CrmProperty::query()->create([
            'crm_property_group_id' => $confidential->id,
            'name' => 'IBAN',
            'type' => CrmPropertyTypeEnum::TEXT->value,
        ]);
        $city = CrmProperty::query()->create([
            'crm_property_group_id' => $public->id,
            'name' => 'Ort',
            'type' => CrmPropertyTypeEnum::TEXT->value,
        ]);
        $contact = CrmContact::query()->create([
            'crm_contact_type_id' => $type->id,
            'display_name' => 'Mueller',
            'is_active' => true,
        ]);
        CrmPropertyValue::query()->create([
            'crm_contact_id' => $contact->id,
            'crm_property_id' => $iban->id,
            'value' => 'DE89SECRET4711',
        ]);
        CrmPropertyValue::query()->create([
            'crm_contact_id' => $contact->id,
            'crm_property_id' => $city->id,
            'value' => 'Quedlinburg',
        ]);

        return ['contact' => $contact];
    }

    #[Test]
    public function contact_search_does_not_match_values_of_confidential_groups(): void
    {
        $this->contactWithConfidentialAndPublicText();
        $this->actingAsUserWith([PermissionEnum::CRM_VIEW->value]);

        $this->getJson(route('crm.contacts.search', ['search' => 'DE89SECRET']))
            ->assertOk()
            ->assertExactJson([]);

        $this->getJson(route('crm.contacts.search', ['search' => 'Mueller DE89']))
            ->assertOk()
            ->assertJsonMissing(['display_name' => 'Mueller']);
    }

    #[Test]
    public function contact_search_still_matches_visible_values_and_crm_managers_search_everything(): void
    {
        ['contact' => $contact] = $this->contactWithConfidentialAndPublicText();
        $this->actingAsUserWith([PermissionEnum::CRM_VIEW->value]);

        $this->getJson(route('crm.contacts.search', ['search' => 'Quedlinburg']))
            ->assertOk()
            ->assertJsonPath('0.id', $contact->id);

        $this->actingAsUserWith([PermissionEnum::CRM_VIEW->value, PermissionEnum::CRM_MANAGER->value]);

        $this->getJson(route('crm.contacts.search', ['search' => 'DE89SECRET']))
            ->assertOk()
            ->assertJsonPath('0.id', $contact->id);
    }

    // ---------------------------------------------------------------------------------------
    // F38: Interne Notiz nur in eine vertrauliche CRM-Gruppe spiegeln
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function freelancer_note_is_not_mirrored_into_a_non_confidential_crm_group(): void
    {
        CrmContactType::query()->firstOrCreate(['slug' => 'freelancer'], ['name' => 'Freelancer']);
        $notesGroup = CrmPropertyGroup::query()->create(['name' => 'Notizen Test', 'is_confidential' => false]);
        $noteProperty = CrmProperty::query()->create([
            'crm_property_group_id' => $notesGroup->id,
            'name' => 'Notiz',
            'type' => CrmPropertyTypeEnum::TEXTAREA->value,
            'is_system' => true,
        ]);
        $freelancer = Freelancer::factory()->create();
        $freelancer->forceFill(['note' => 'Intern: nur nach Rücksprache buchen'])->save();
        $freelancer->createCrmContact();

        $freelancer->fresh()->syncToCrm();

        $value = CrmPropertyValue::query()
            ->where('crm_contact_id', $freelancer->fresh()->crm_contact_id)
            ->where('crm_property_id', $noteProperty->id)
            ->value('value');
        $this->assertNull($value);

        $notesGroup->update(['is_confidential' => true]);
        $freelancer->fresh()->syncToCrm();

        $this->assertSame(
            'Intern: nur nach Rücksprache buchen',
            CrmPropertyValue::query()
                ->where('crm_contact_id', $freelancer->fresh()->crm_contact_id)
                ->where('crm_property_id', $noteProperty->id)
                ->value('value')
        );
    }

    #[Test]
    public function service_provider_note_is_only_mirrored_into_confidential_groups(): void
    {
        $publicGroup = CrmPropertyGroup::query()->create(['name' => 'Offen', 'is_confidential' => false]);
        $confidentialGroup = CrmPropertyGroup::query()->create(['name' => 'Intern', 'is_confidential' => true]);
        $publicNote = CrmProperty::query()->create([
            'crm_property_group_id' => $publicGroup->id,
            'name' => 'Notiz',
            'type' => CrmPropertyTypeEnum::TEXTAREA->value,
        ]);
        $confidentialNote = CrmProperty::query()->create([
            'crm_property_group_id' => $confidentialGroup->id,
            'name' => 'Notiz',
            'type' => CrmPropertyTypeEnum::TEXTAREA->value,
        ]);
        $provider = ServiceProvider::factory()->create();
        $provider->forceFill(['note' => 'Zahlt spät'])->save();

        $this->assertNull($provider->mirroredCrmFieldValue('Notiz', $publicNote->load('group')));
        $this->assertSame('Zahlt spät', $provider->mirroredCrmFieldValue('Notiz', $confidentialNote->load('group')));
    }

    // ---------------------------------------------------------------------------------------
    // F39: Private E-Mail/Telefon von Nutzer*innen nicht ins CRM kopieren
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function private_user_email_and_phone_are_not_mirrored_into_the_crm(): void
    {
        $group = CrmPropertyGroup::query()->create(['name' => 'Basis Test', 'is_confidential' => false]);
        $emailProperty = CrmProperty::query()->create([
            'crm_property_group_id' => $group->id,
            'name' => 'Email',
            'type' => CrmPropertyTypeEnum::TEXT->value,
        ])->load('group');
        $phoneProperty = CrmProperty::query()->create([
            'crm_property_group_id' => $group->id,
            'name' => 'Telefon',
            'type' => CrmPropertyTypeEnum::TEXT->value,
        ])->load('group');

        $private = User::factory()->create([
            'email' => 'privat@example.test',
            'phone_number' => '0170 000',
            'email_private' => true,
            'phone_private' => true,
        ]);
        $public = User::factory()->create([
            'email' => 'offen@example.test',
            'phone_number' => '0170 111',
            'email_private' => false,
            'phone_private' => false,
        ]);

        $this->assertNull($private->mirroredCrmFieldValue('Email', $emailProperty));
        $this->assertNull($private->mirroredCrmFieldValue('Telefon', $phoneProperty));
        $this->assertSame('offen@example.test', $public->mirroredCrmFieldValue('Email', $emailProperty));
        $this->assertSame('0170 111', $public->mirroredCrmFieldValue('Telefon', $phoneProperty));
    }

    // ---------------------------------------------------------------------------------------
    // F44: Herstellerliste nur mit Inventar-Einstellungsrecht
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function manufacturer_list_needs_inventory_settings(): void
    {
        Manufacturer::factory()->create();
        $this->actingAsUserWith([]);

        $this->get(route('manufacturers.index'))->assertForbidden();
    }

    #[Test]
    public function inventory_settings_holders_see_manufacturers_with_capped_page_size(): void
    {
        Manufacturer::factory()->create();
        $this->actingAsUserWith([PermissionEnum::INVENTORY_SETTINGS->value]);

        $this->get(route('manufacturers.index', ['entitiesPerPage' => 100000]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Manufacturer/Index')
                ->where('manufacturers.per_page', 500));
    }

    // ---------------------------------------------------------------------------------------
    // F66: Einladung bindet über den E-Mail-Abgleich nur mit CRM-Recht an bestehende Kontakte
    // ---------------------------------------------------------------------------------------

    private function inviteCommand(string $email, User $invitedBy, int $contactTypeId): InviteExternalCommand
    {
        return new InviteExternalCommand(
            email: $email,
            crmContactTypeId: $contactTypeId,
            source: InviteSource::CRM_INDEX,
            sourceReferenceProjectId: null,
            invitedBy: $invitedBy,
            crmAccessExpiresAt: null,
            tabScopes: [],
            confidentialFieldValues: [],
            publicFieldValues: ['first_name' => 'Ada', 'last_name' => 'Lovelace'],
        );
    }

    private function enableExternalAccess(): CrmContactType
    {
        $settings = app(ExternalAccessSettings::class);
        $settings->enabled = true;
        $settings->save();

        return CrmContactType::query()->firstOrCreate(['slug' => 'freelancer'], ['name' => 'Freelancer']);
    }

    #[Test]
    public function inviting_an_address_of_an_existing_contact_without_crm_view_is_refused(): void
    {
        $type = $this->enableExternalAccess();
        $freelancer = Freelancer::factory()->create(['email' => 'known@example.test']);
        $freelancer->createCrmContact();
        $inviter = $this->actingAsUserWith([PermissionEnum::INVITE_EXTERNAL->value]);

        try {
            app(ExternalAccessService::class)->invite($this->inviteCommand('known@example.test', $inviter, $type->id));
            $this->fail('Expected ExistingContactRequiresCrmViewException');
        } catch (ExistingContactRequiresCrmViewException) {
            $this->assertFalse(ExternalAccess::query()->where('email', 'known@example.test')->exists());
        }
    }

    #[Test]
    public function inviting_an_address_of_an_existing_contact_returns_422_over_http_without_crm_view(): void
    {
        $type = $this->enableExternalAccess();
        $freelancer = Freelancer::factory()->create(['email' => 'known@example.test']);
        $freelancer->createCrmContact();
        $this->actingAsUserWith([PermissionEnum::INVITE_EXTERNAL->value]);

        $this->postJson(route('crm.externals.invitations.store'), [
            'email' => 'known@example.test',
            'crm_contact_type_id' => $type->id,
            'source' => InviteSource::CRM_INDEX->value,
            'public_field_values' => ['first_name' => 'Ada', 'last_name' => 'Lovelace'],
        ])->assertStatus(422);

        $this->assertFalse(ExternalAccess::query()->where('email', 'known@example.test')->exists());
    }

    #[Test]
    public function crm_viewers_can_still_invite_an_existing_contact_by_email(): void
    {
        $type = $this->enableExternalAccess();
        $freelancer = Freelancer::factory()->create(['email' => 'known@example.test']);
        $freelancer->createCrmContact();
        $contactId = $freelancer->crmContact()->first()->id;
        $inviter = $this->actingAsUserWith([PermissionEnum::INVITE_EXTERNAL->value, PermissionEnum::CRM_VIEW->value]);

        $external = app(ExternalAccessService::class)
            ->invite($this->inviteCommand('known@example.test', $inviter, $type->id));

        $this->assertSame($contactId, $external->crm_contact_id);
    }

    #[Test]
    public function inviting_an_unknown_address_without_crm_view_still_works(): void
    {
        $type = $this->enableExternalAccess();
        $inviter = $this->actingAsUserWith([PermissionEnum::INVITE_EXTERNAL->value]);

        $external = app(ExternalAccessService::class)
            ->invite($this->inviteCommand('fresh@example.test', $inviter, $type->id));

        $this->assertNotNull($external->crm_contact_id);
        $this->assertDatabaseHas('freelancers', ['email' => 'fresh@example.test']);
    }

    // ---------------------------------------------------------------------------------------
    // F93: Rollen und Rechte anderer Accounts nur für Admins
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function profile_page_does_not_expose_roles_and_permissions_to_plain_staff(): void
    {
        $admin = $this->adminUser();
        $target = $this->actingAsUserWith([PermissionEnum::CAN_VIEW_PRIVATE_USER_INFO->value]);
        $this->actingAsUserWith([PermissionEnum::USERS_VIEW->value]);

        $this->get(route('user.edit.info', $admin))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('user_to_edit.roles', ['artwork admin'])
                ->where('user_to_edit.permissions', []));

        $this->get(route('user.edit.info', $target))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('user_to_edit.roles', [])
                ->where('user_to_edit.permissions', []));
    }

    #[Test]
    public function admins_and_the_person_themselves_still_see_roles_and_permissions(): void
    {
        $target = $this->actingAsUserWith([PermissionEnum::CAN_VIEW_PRIVATE_USER_INFO->value]);

        $this->get(route('user.edit.info', $target))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('user_to_edit.permissions', [PermissionEnum::CAN_VIEW_PRIVATE_USER_INFO->value]));

        $this->actingAsAdmin();

        $this->get(route('user.edit.info', $target))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('user_to_edit.permissions', [PermissionEnum::CAN_VIEW_PRIVATE_USER_INFO->value]));
    }

    // ---------------------------------------------------------------------------------------
    // F94: Team-Seite Artwork-Tickets zeigt private E-Mail nur Berechtigten
    // ---------------------------------------------------------------------------------------

    private function connectTickets(): void
    {
        config()->set('services.tickets.url', 'https://tickets.test');
        config()->set('services.tickets.provisioning_secret', str_repeat('s', 40));

        TicketingConnection::query()->create([
            'tickets_url' => 'https://tickets.test',
            'organization_id' => 'org_1',
            'organization_slug' => 'theater-sued',
            'dashboard_url' => 'https://tickets.test/dashboard',
            'api_key' => 'tk_plain',
            'oauth_client_id' => '1',
            'connected_by_user_id' => User::factory()->create()->id,
        ]);

        Http::fake([
            'https://tickets.test/api/integration/v1/team' => Http::response(['team' => [
                ['email' => 'privat@theater.test', 'name' => null, 'preset' => 'admin', 'roles' => [],
                    'status' => 'member', 'expiresAt' => null],
            ]]),
        ]);
    }

    #[Test]
    public function ticketing_team_page_hides_private_emails_but_keeps_the_team_status(): void
    {
        $this->connectTickets();
        $private = User::factory()->create(['email' => 'privat@theater.test', 'email_private' => true]);
        $public = User::factory()->create(['email' => 'offen@theater.test', 'email_private' => false]);
        $this->actingAsUserWith([PermissionEnum::TICKETING_MANAGE->value]);

        $response = $this->get(route('settings.tickets.team'))->assertOk();
        $people = collect($response->viewData('page')['props']['people'])->keyBy('id');

        $this->assertNull($people[$private->id]['email']);
        $this->assertSame('member', $people[$private->id]['status']);
        $this->assertSame('offen@theater.test', $people[$public->id]['email']);
    }

    #[Test]
    public function ticketing_team_page_shows_private_emails_to_people_with_private_info_rights(): void
    {
        $this->connectTickets();
        $private = User::factory()->create(['email' => 'privat@theater.test', 'email_private' => true]);
        $this->actingAsUserWith([
            PermissionEnum::TICKETING_MANAGE->value,
            PermissionEnum::CAN_VIEW_PRIVATE_USER_INFO->value,
        ]);

        $response = $this->get(route('settings.tickets.team'))->assertOk();
        $people = collect($response->viewData('page')['props']['people'])->keyBy('id');

        $this->assertSame('privat@theater.test', $people[$private->id]['email']);
    }
}
