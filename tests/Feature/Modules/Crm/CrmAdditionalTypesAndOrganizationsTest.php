<?php

namespace Tests\Feature\Modules\Crm;

use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactLink;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Models\CrmPropertyValue;
use Artwork\Modules\Crm\Services\CrmDuplicateService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * CRM: ein Kontakt mit mehreren Kontakttypen (auch durch Zusammenführen über Typgrenzen),
 * Organisationen als markierte Kontakttypen und benannte Verknüpfungen zwischen Kontakten und
 * Organisationen ("Schulrektorin" an einer Schule).
 */
final class CrmAdditionalTypesAndOrganizationsTest extends FeatureTestCase
{
    private CrmContactType $artistType;

    private CrmContactType $teacherType;

    private CrmContactType $schoolType;

    private CrmProperty $instrument;

    private CrmProperty $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artistType = CrmContactType::factory()->create(['name' => 'Tanzschaffende']);
        $this->teacherType = CrmContactType::factory()->create(['name' => 'Dozent*in']);
        $this->schoolType = CrmContactType::factory()->create(['name' => 'Schule', 'is_organization' => true]);

        $this->instrument = CrmProperty::factory()->create(['name' => 'Stil']);
        $this->subject = CrmProperty::factory()->create(['name' => 'Fach']);
        $this->artistType->properties()->attach($this->instrument->id, ['sort_order' => 0]);
        $this->teacherType->properties()->attach($this->subject->id, ['sort_order' => 0]);
    }

    // ---- Mehrere Kontakttypen -------------------------------------------------------------

    #[Test]
    public function a_manager_can_give_a_contact_a_further_type(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $contact = $this->contact($this->artistType, 'Ada Lund');

        $this->post(route('crm.contacts.types.add', $contact), ['crm_contact_type_id' => $this->teacherType->id])
            ->assertRedirect();

        $this->assertSame([$this->teacherType->id], $contact->additionalTypes()->pluck('crm_contact_types.id')->all());
        $this->assertSame($this->artistType->id, $contact->fresh()->crm_contact_type_id);
    }

    #[Test]
    public function adding_the_main_type_or_the_same_type_twice_changes_nothing(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $contact = $this->contact($this->artistType, 'Ada Lund');

        $this->post(route('crm.contacts.types.add', $contact), ['crm_contact_type_id' => $this->artistType->id]);
        $this->post(route('crm.contacts.types.add', $contact), ['crm_contact_type_id' => $this->teacherType->id]);
        $this->post(route('crm.contacts.types.add', $contact), ['crm_contact_type_id' => $this->teacherType->id]);

        $this->assertSame(1, $contact->additionalTypes()->count());
    }

    #[Test]
    public function further_types_need_the_manager_right(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_VIEW->value);
        $contact = $this->contact($this->artistType, 'Ada Lund');

        $this->post(route('crm.contacts.types.add', $contact), ['crm_contact_type_id' => $this->teacherType->id])
            ->assertForbidden();
        $this->delete(route('crm.contacts.types.remove', [$contact, $this->teacherType]))->assertForbidden();
    }

    #[Test]
    public function system_types_cannot_be_a_further_type(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $contact = $this->contact($this->artistType, 'Ada Lund');
        $system = CrmContactType::factory()->create(['is_system' => true]);
        $mirrored = CrmContactType::factory()->create([
            'slug' => CrmSystemContactTypeEnum::FREELANCER->value,
            'is_system' => true,
        ]);

        $this->postJson(route('crm.contacts.types.add', $contact), ['crm_contact_type_id' => $system->id])
            ->assertStatus(422);
        $this->postJson(route('crm.contacts.types.add', $contact), ['crm_contact_type_id' => $mirrored->id])
            ->assertStatus(422);

        $this->assertSame(0, $contact->additionalTypes()->count());
    }

    #[Test]
    public function a_contact_is_listed_under_its_further_type_too(): void
    {
        $this->actingAsAdmin();
        $both = $this->contact($this->artistType, 'Ada Lund');
        $both->additionalTypes()->attach($this->teacherType->id);
        $onlyArtist = $this->contact($this->artistType, 'Bo Berg');
        $onlyTeacher = $this->contact($this->teacherType, 'Cy Dahl');

        $this->get(route('crm.index', ['type' => $this->teacherType->slug]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where(
                'contacts.data',
                fn ($contacts) => collect($contacts)->pluck('id')->sort()->values()->all()
                    === collect([$both->id, $onlyTeacher->id])->sort()->values()->all()
            ));

        $this->get(route('crm.index', ['type' => $this->artistType->slug]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where(
                'contacts.data',
                fn ($contacts) => collect($contacts)->pluck('id')->sort()->values()->all()
                    === collect([$both->id, $onlyArtist->id])->sort()->values()->all()
            ));
    }

    #[Test]
    public function the_contact_page_gets_the_properties_of_all_its_types(): void
    {
        $this->actingAsAdmin();
        $contact = $this->contact($this->artistType, 'Ada Lund');
        $contact->additionalTypes()->attach($this->teacherType->id);

        $this->get(route('crm.contacts.show', $contact))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('contact.additional_types.0.id', $this->teacherType->id)
                ->where('contact.additional_types.0.properties.0.id', $this->subject->id)
                ->where('canManageTypes', true)
                ->where(
                    'additionalTypeOptions',
                    fn ($options) => collect($options)->pluck('id')->contains($this->teacherType->id)
                ));
    }

    #[Test]
    public function values_of_a_further_type_can_be_saved_on_the_contact(): void
    {
        $this->actingAsAdmin();
        $contact = $this->contact($this->artistType, 'Ada Lund');
        $contact->additionalTypes()->attach($this->teacherType->id);

        $this->patch(route('crm.contacts.update', $contact), [
            'display_name' => 'Ada Lund',
            'property_values' => [$this->subject->id => 'Zeitgenössischer Tanz'],
        ])->assertRedirect();

        $this->assertDatabaseHas('crm_property_values', [
            'crm_contact_id' => $contact->id,
            'crm_property_id' => $this->subject->id,
            'value' => 'Zeitgenössischer Tanz',
        ]);
    }

    #[Test]
    public function mandatory_fields_of_a_further_type_cannot_be_saved_empty(): void
    {
        $this->actingAsAdmin();
        $this->teacherType->properties()->updateExistingPivot($this->subject->id, ['is_required' => true]);
        $contact = $this->contact($this->artistType, 'Ada Lund');
        $contact->additionalTypes()->attach($this->teacherType->id);

        $this->patch(route('crm.contacts.update', $contact), [
            'display_name' => 'Ada Lund',
            'property_values' => [$this->subject->id => ''],
        ])->assertSessionHasErrors('property_values.' . $this->subject->id);

        $this->patch(route('crm.contacts.update', $contact), [
            'display_name' => 'Ada Lund',
            'property_values' => [$this->subject->id => 'Tanz'],
        ])->assertSessionHasNoErrors();
    }

    #[Test]
    public function removing_a_further_type_drops_only_the_values_of_that_type(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $contact = $this->contact($this->artistType, 'Ada Lund');
        $contact->additionalTypes()->attach($this->teacherType->id);
        $this->value($contact, $this->instrument, 'Hip-Hop');
        $this->value($contact, $this->subject, 'Tanz');

        $this->delete(route('crm.contacts.types.remove', [$contact, $this->teacherType]))->assertRedirect();

        $this->assertSame(0, $contact->additionalTypes()->count());
        $this->assertDatabaseHas('crm_property_values', ['crm_contact_id' => $contact->id, 'crm_property_id' => $this->instrument->id]);
        $this->assertDatabaseMissing('crm_property_values', ['crm_contact_id' => $contact->id, 'crm_property_id' => $this->subject->id]);
    }

    #[Test]
    public function changing_the_main_type_keeps_the_values_of_further_types(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $contact = $this->contact($this->artistType, 'Ada Lund');
        $contact->additionalTypes()->attach($this->teacherType->id);
        $this->value($contact, $this->instrument, 'Hip-Hop');
        $this->value($contact, $this->subject, 'Tanz');
        $plain = CrmContactType::factory()->create();

        $this->patch(route('crm.contacts.change-type', $contact), ['crm_contact_type_id' => $plain->id])
            ->assertRedirect();

        $this->assertDatabaseMissing('crm_property_values', ['crm_contact_id' => $contact->id, 'crm_property_id' => $this->instrument->id]);
        $this->assertDatabaseHas('crm_property_values', ['crm_contact_id' => $contact->id, 'crm_property_id' => $this->subject->id]);

        // Wird ein weiterer Typ zum Haupttyp, steht er nicht doppelt am Kontakt
        $this->patch(route('crm.contacts.change-type', $contact), ['crm_contact_type_id' => $this->teacherType->id])
            ->assertRedirect();
        $this->assertSame($this->teacherType->id, $contact->fresh()->crm_contact_type_id);
        $this->assertSame(0, $contact->additionalTypes()->count());
    }

    #[Test]
    public function a_type_carried_as_further_type_cannot_be_deleted(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $contact = $this->contact($this->artistType, 'Ada Lund');
        $contact->additionalTypes()->attach($this->teacherType->id);

        $this->delete(route('crm.types.destroy', $this->teacherType));

        $this->assertNotSoftDeleted('crm_contact_types', ['id' => $this->teacherType->id]);
    }

    // ---- Zusammenführen über Typgrenzen ----------------------------------------------------

    #[Test]
    public function merging_contacts_of_different_types_gives_the_main_contact_both_types(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $artist = $this->contact($this->artistType, 'Ada Lund');
        $teacher = $this->contact($this->teacherType, 'Ada Lund');
        $this->value($artist, $this->instrument, 'Hip-Hop');
        $this->value($teacher, $this->subject, 'Tanz');

        $this->post(route('crm.duplicates.merge'), [
            'primary_id' => $artist->id,
            'duplicate_ids' => [$teacher->id],
        ])->assertRedirect();

        $this->assertSoftDeleted('crm_contacts', ['id' => $teacher->id]);
        $this->assertSame($this->artistType->id, $artist->fresh()->crm_contact_type_id);
        $this->assertSame([$this->teacherType->id], $artist->additionalTypes()->pluck('crm_contact_types.id')->all());
        $this->assertDatabaseHas('crm_property_values', ['crm_contact_id' => $artist->id, 'crm_property_id' => $this->instrument->id, 'value' => 'Hip-Hop']);
        $this->assertDatabaseHas('crm_property_values', ['crm_contact_id' => $artist->id, 'crm_property_id' => $this->subject->id, 'value' => 'Tanz']);
    }

    #[Test]
    public function merging_takes_over_the_further_types_of_the_duplicate(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $primary = $this->contact($this->artistType, 'Ada Lund');
        $duplicate = $this->contact($this->artistType, 'Ada Lund');
        $duplicate->additionalTypes()->attach($this->teacherType->id);

        $this->post(route('crm.duplicates.merge'), ['primary_id' => $primary->id, 'duplicate_ids' => [$duplicate->id]])
            ->assertRedirect();

        $this->assertSame([$this->teacherType->id], $primary->additionalTypes()->pluck('crm_contact_types.id')->all());
    }

    #[Test]
    public function a_contact_of_a_system_type_cannot_be_merged_into_another_type(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $system = CrmContactType::factory()->create(['is_system' => true, 'name' => 'Systemtyp']);
        $primary = $this->contact($this->artistType, 'Ada Lund');
        $systemContact = $this->contact($system, 'Ada Lund');

        $this->postJson(route('crm.duplicates.merge'), [
            'primary_id' => $primary->id,
            'duplicate_ids' => [$systemContact->id],
        ])->assertStatus(422);

        $this->assertNotSoftDeleted('crm_contacts', ['id' => $systemContact->id]);

        // Umgekehrt geht es: der Systemtyp bleibt Haupttyp
        $this->post(route('crm.duplicates.merge'), [
            'primary_id' => $systemContact->id,
            'duplicate_ids' => [$primary->id],
        ])->assertRedirect();
        $this->assertSame([$this->artistType->id], $systemContact->additionalTypes()->pluck('crm_contact_types.id')->all());
    }

    #[Test]
    public function duplicates_are_found_across_types_but_merge_all_stays_within_a_type(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $artist = $this->contact($this->artistType, 'Ada Lund');
        $teacher = $this->contact($this->teacherType, 'ada lund');

        $groups = app(CrmDuplicateService::class)->findDuplicateGroups();
        $this->assertCount(1, $groups);
        $this->assertNull($groups[0]['contact_type']);
        $this->assertEqualsCanonicalizing([$artist->id, $teacher->id], array_column($groups[0]['contacts'], 'id'));
        $this->assertSame('Dozent*in', collect($groups[0]['contacts'])->firstWhere('id', $teacher->id)['contact_type']['name']);

        $this->assertSame(0, app(CrmDuplicateService::class)->mergeAllCount());
        $this->post(route('crm.duplicates.merge-all'))->assertRedirect();
        $this->assertNotSoftDeleted('crm_contacts', ['id' => $teacher->id]);
    }

    // ---- Organisationen und benannte Verknüpfungen ------------------------------------------

    #[Test]
    public function a_contact_type_can_be_marked_as_organization(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);

        $this->patch(route('crm.types.update', $this->teacherType), [
            'name' => 'Verein',
            'is_organization' => true,
        ])->assertRedirect();

        $this->assertTrue($this->teacherType->fresh()->is_organization);
    }

    #[Test]
    public function a_contact_can_be_linked_to_several_organizations_with_a_designation(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_VIEW->value);
        $person = $this->contact($this->artistType, 'Ada Lund');
        $school = $this->contact($this->schoolType, 'Grundschule Nord');
        $otherSchool = $this->contact($this->schoolType, 'Gymnasium Süd');

        $this->postJson(route('crm.contacts.links.store', $person), [
            'organization_id' => $school->id,
            'label' => ' Schulrektorin ',
        ])->assertCreated()->assertJsonPath('organizations.0.label', 'Schulrektorin');

        $response = $this->postJson(route('crm.contacts.links.store', $person), [
            'organization_id' => $otherSchool->id,
            'label' => 'Tanzlehrerin',
        ])->assertCreated();

        $this->assertSame(
            ['Grundschule Nord', 'Gymnasium Süd'],
            collect($response->json('organizations'))->pluck('contact.display_name')->all()
        );
        $this->assertFalse($response->json('is_organization'));
        $this->assertEqualsCanonicalizing(['Schulrektorin', 'Tanzlehrerin'], $response->json('label_suggestions'));
    }

    #[Test]
    public function a_contact_can_be_linked_from_the_page_of_the_organization(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_VIEW->value);
        $person = $this->contact($this->artistType, 'Ada Lund');
        $school = $this->contact($this->schoolType, 'Grundschule Nord');

        $this->postJson(route('crm.contacts.links.store', $school), [
            'contact_id' => $person->id,
            'label' => 'Schulrektorin',
        ])->assertCreated()
            ->assertJsonPath('is_organization', true)
            ->assertJsonPath('members.0.contact.id', $person->id)
            ->assertJsonPath('members.0.label', 'Schulrektorin');

        $this->getJson(route('crm.contacts.links.index', $person))
            ->assertOk()
            ->assertJsonPath('organizations.0.contact.id', $school->id);
    }

    #[Test]
    public function organizations_can_be_linked_to_other_organizations(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_VIEW->value);
        $school = $this->contact($this->schoolType, 'Grundschule Nord');
        $carrier = $this->contact($this->schoolType, 'Schulträger');

        $this->postJson(route('crm.contacts.links.store', $school), [
            'organization_id' => $carrier->id,
            'label' => 'Träger',
        ])->assertCreated()->assertJsonPath('organizations.0.contact.id', $carrier->id);
    }

    #[Test]
    public function a_contact_with_an_organization_type_as_further_type_counts_as_organization(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_VIEW->value);
        $person = $this->contact($this->artistType, 'Ada Lund');
        $collective = $this->contact($this->artistType, 'Kollektiv Ost');
        $collective->additionalTypes()->attach($this->schoolType->id);

        $this->postJson(route('crm.contacts.links.store', $person), [
            'organization_id' => $collective->id,
            'label' => 'Mitglied',
        ])->assertCreated();
    }

    #[Test]
    public function linking_is_rejected_for_non_organizations_self_links_and_exact_repeats(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_VIEW->value);
        $person = $this->contact($this->artistType, 'Ada Lund');
        $other = $this->contact($this->artistType, 'Bo Berg');
        $school = $this->contact($this->schoolType, 'Grundschule Nord');

        $this->postJson(route('crm.contacts.links.store', $person), ['organization_id' => $other->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['organization_id']);
        $this->postJson(route('crm.contacts.links.store', $school), ['organization_id' => $school->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['organization_id']);
        $this->postJson(route('crm.contacts.links.store', $person), [])
            ->assertUnprocessable();

        $this->postJson(route('crm.contacts.links.store', $person), ['organization_id' => $school->id, 'label' => 'Rektorin'])
            ->assertCreated();
        $this->postJson(route('crm.contacts.links.store', $person), ['organization_id' => $school->id, 'label' => 'Rektorin'])
            ->assertUnprocessable()->assertJsonValidationErrors(['label']);
        // Dieselbe Organisation mit anderer Bezeichnung ist erlaubt
        $this->postJson(route('crm.contacts.links.store', $person), ['organization_id' => $school->id, 'label' => 'Lehrerin'])
            ->assertCreated();

        $this->assertSame(2, CrmContactLink::query()->count());
    }

    #[Test]
    public function a_link_can_be_renamed_and_removed_from_both_sides(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_VIEW->value);
        $person = $this->contact($this->artistType, 'Ada Lund');
        $school = $this->contact($this->schoolType, 'Grundschule Nord');
        $stranger = $this->contact($this->artistType, 'Bo Berg');
        $link = CrmContactLink::create([
            'crm_contact_id' => $person->id,
            'organization_crm_contact_id' => $school->id,
            'label' => 'Lehrerin',
        ]);

        $this->patchJson(route('crm.contacts.links.update', [$school, $link]), ['label' => 'Schulrektorin'])
            ->assertOk()->assertJsonPath('members.0.label', 'Schulrektorin');
        $this->patchJson(route('crm.contacts.links.update', [$person, $link]), ['label' => ''])
            ->assertOk()->assertJsonPath('organizations.0.label', null);

        // Über einen unbeteiligten Kontakt ist die Verknüpfung nicht erreichbar
        $this->patchJson(route('crm.contacts.links.update', [$stranger, $link]), ['label' => 'x'])->assertNotFound();
        $this->deleteJson(route('crm.contacts.links.destroy', [$stranger, $link]))->assertNotFound();

        $this->deleteJson(route('crm.contacts.links.destroy', [$person, $link]))
            ->assertOk()->assertJsonPath('organizations', []);
        $this->assertDatabaseMissing('crm_contact_links', ['id' => $link->id]);
    }

    #[Test]
    public function links_need_access_to_the_crm(): void
    {
        $this->actingAs(User::factory()->create());
        $person = $this->contact($this->artistType, 'Ada Lund');
        $school = $this->contact($this->schoolType, 'Grundschule Nord');

        $this->getJson(route('crm.contacts.links.index', $person))->assertForbidden();
        $this->postJson(route('crm.contacts.links.store', $person), ['organization_id' => $school->id])
            ->assertForbidden();
    }

    #[Test]
    public function the_contact_search_can_be_limited_to_organizations(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_VIEW->value);
        $this->contact($this->artistType, 'Nord Tanz');
        $school = $this->contact($this->schoolType, 'Grundschule Nord');
        $collective = $this->contact($this->artistType, 'Kollektiv Nord');
        $collective->additionalTypes()->attach($this->schoolType->id);

        $ids = collect($this->getJson(route('crm.contacts.search', ['search' => 'Nord', 'organizations' => 1]))
            ->assertOk()->json())->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$school->id, $collective->id], $ids);
    }

    #[Test]
    public function the_contact_page_shows_the_links_and_hides_contacts_in_the_trash(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_VIEW->value);
        $person = $this->contact($this->artistType, 'Ada Lund');
        $school = $this->contact($this->schoolType, 'Grundschule Nord');
        $closed = $this->contact($this->schoolType, 'Alte Schule');
        foreach ([$school, $closed] as $organization) {
            CrmContactLink::create([
                'crm_contact_id' => $person->id,
                'organization_crm_contact_id' => $organization->id,
                'label' => 'Lehrerin',
            ]);
        }
        $closed->delete();

        $this->get(route('crm.contacts.show', $person))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('contactLinks.is_organization', false)
                ->where('contactLinks.organizations.0.contact.display_name', 'Grundschule Nord')
                ->where('contactLinks.organizations', fn ($links) => count($links) === 1)
                ->where('canManageTypes', false));
    }

    #[Test]
    public function merging_moves_the_links_to_the_main_contact_without_repeats(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $primary = $this->contact($this->artistType, 'Ada Lund');
        $duplicate = $this->contact($this->artistType, 'Ada Lund');
        $school = $this->contact($this->schoolType, 'Grundschule Nord');
        $otherSchool = $this->contact($this->schoolType, 'Gymnasium Süd');
        CrmContactLink::create(['crm_contact_id' => $primary->id, 'organization_crm_contact_id' => $school->id, 'label' => 'Lehrerin']);
        CrmContactLink::create(['crm_contact_id' => $duplicate->id, 'organization_crm_contact_id' => $school->id, 'label' => 'Lehrerin']);
        CrmContactLink::create(['crm_contact_id' => $duplicate->id, 'organization_crm_contact_id' => $otherSchool->id, 'label' => 'Rektorin']);

        $this->post(route('crm.duplicates.merge'), ['primary_id' => $primary->id, 'duplicate_ids' => [$duplicate->id]])
            ->assertRedirect();

        $this->assertSame(0, CrmContactLink::query()->where('crm_contact_id', $duplicate->id)->count());
        $this->assertSame(
            ['Lehrerin', 'Rektorin'],
            CrmContactLink::query()->where('crm_contact_id', $primary->id)->orderBy('label')->pluck('label')->all()
        );
    }

    #[Test]
    public function merging_two_organizations_moves_their_contacts(): void
    {
        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $school = $this->contact($this->schoolType, 'Grundschule Nord');
        $duplicate = $this->contact($this->schoolType, 'Grundschule Nord');
        $person = $this->contact($this->artistType, 'Ada Lund');
        CrmContactLink::create(['crm_contact_id' => $person->id, 'organization_crm_contact_id' => $duplicate->id, 'label' => 'Rektorin']);
        // Verknüpfung zwischen Hauptkontakt und Duplikat würde auf sich selbst zeigen und entfällt
        CrmContactLink::create(['crm_contact_id' => $duplicate->id, 'organization_crm_contact_id' => $school->id, 'label' => 'Zweigstelle']);

        $this->post(route('crm.duplicates.merge'), ['primary_id' => $school->id, 'duplicate_ids' => [$duplicate->id]])
            ->assertRedirect();

        $links = CrmContactLink::query()->get();
        $this->assertCount(1, $links);
        $this->assertSame($person->id, $links[0]->crm_contact_id);
        $this->assertSame($school->id, $links[0]->organization_crm_contact_id);
    }

    // ---- Liste, Export, Import --------------------------------------------------------------

    #[Test]
    public function the_list_carries_the_further_types_of_each_contact(): void
    {
        $this->actingAsAdmin();
        $contact = $this->contact($this->artistType, 'Ada Lund');
        $contact->additionalTypes()->attach($this->teacherType->id);

        $this->get(route('crm.index', ['type' => $this->artistType->slug]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('contacts.data.0.contact_type.id', $this->artistType->id)
                ->where('contacts.data.0.additional_types.0.name', 'Dozent*in'));
    }

    #[Test]
    public function the_export_lists_further_types_and_organizations_with_designation(): void
    {
        $contact = $this->contact($this->artistType, 'Ada Lund');
        $contact->additionalTypes()->attach($this->teacherType->id);
        $school = $this->contact($this->schoolType, 'Grundschule Nord');
        $orchestra = $this->contact($this->schoolType, 'Orchester Ost');
        CrmContactLink::create(['crm_contact_id' => $contact->id, 'organization_crm_contact_id' => $school->id, 'label' => 'Lehrerin']);
        CrmContactLink::create(['crm_contact_id' => $contact->id, 'organization_crm_contact_id' => $orchestra->id, 'label' => 'Dirigentin']);

        $html = view('exports.crm-contacts', [
            'contacts' => CrmContact::query()->whereKey($contact->id)
                ->with(['contactType', 'propertyValues', 'additionalTypes', 'organizationLinks.organization'])->get(),
            'columns' => ['display_name', 'additional_types', 'organizations'],
            'properties' => collect(),
        ])->render();

        $this->assertStringContainsString('<td>Dozent*in</td>', $html);
        $this->assertStringContainsString('<td>Grundschule Nord; Orchester Ost</td>', $html);
        $this->assertStringContainsString('<td>Lehrerin; Dirigentin</td>', $html);

        $this->actingAsUserWith(PermissionEnum::CRM_MANAGER->value);
        $this->post(route('crm.export'), [
            'columns' => ['display_name', 'additional_types', 'organizations'],
            'contact_type_ids' => [$this->teacherType->id],
        ])->assertOk();
    }

    #[Test]
    public function the_import_links_organizations_and_adds_further_types_from_columns(): void
    {
        $this->actingAsAdmin();
        $school = $this->contact($this->schoolType, 'Grundschule Nord');
        $orchestra = $this->contact($this->schoolType, 'Orchester Ost');
        $this->contact($this->schoolType, 'Doppelt');
        $this->contact($this->schoolType, 'doppelt');
        $system = CrmContactType::factory()->create(['name' => 'Systemtyp', 'is_system' => true]);

        $csv = "Name,Organisation,Funktion,Weitere Typen\n"
            . "Ada Lund,Grundschule Nord; orchester ost,Lehrerin; Dirigentin,Dozent*in\n"
            . "Bo Berg,Unbekannt e.V.; Doppelt,,Systemtyp; Gibt es nicht\n"
            . "Cy Dahl,,,\n";
        $this->post(route('crm.import.upload'), [
            'file' => UploadedFile::fake()->createWithContent('kontakte.csv', $csv),
            'use_type_column' => '0',
            'crm_contact_type_id' => $this->artistType->id,
        ])->assertOk();

        $this->post(route('crm.import.execute'), [
            'mapping' => ['display_name' => 0, 'properties' => []],
            'relations' => ['organization' => 1, 'organization_label' => 2, 'additional_types' => 3],
            'duplicates' => null,
        ])->assertRedirect();

        $result = session('importResult');
        $this->assertSame(3, $result['created']);
        $this->assertSame([], $result['skipped']);

        $ada = CrmContact::query()->where('display_name', 'Ada Lund')->firstOrFail();
        $this->assertSame(
            [$school->id => 'Lehrerin', $orchestra->id => 'Dirigentin'],
            $ada->organizationLinks()->pluck('label', 'organization_crm_contact_id')->all()
        );
        $this->assertSame([$this->teacherType->id], $ada->additionalTypes()->pluck('crm_contact_types.id')->all());

        // Nicht Zuordenbares wird gemeldet, der Kontakt ist trotzdem da
        $bo = CrmContact::query()->where('display_name', 'Bo Berg')->firstOrFail();
        $this->assertSame(0, $bo->organizationLinks()->count());
        $this->assertSame(0, $bo->additionalTypes()->count());
        $this->assertCount(4, $result['notes']);
        $this->assertSame([3, 3, 3, 3], array_column($result['notes'], 'row'));
        $this->assertNotNull($system);
    }

    #[Test]
    public function importing_the_same_file_again_does_not_double_the_links(): void
    {
        $this->actingAsAdmin();
        $school = $this->contact($this->schoolType, 'Grundschule Nord');
        $csv = "Name,Organisation,Funktion\nAda Lund,Grundschule Nord,Lehrerin\n";

        foreach ([1, 2] as $run) {
            $this->post(route('crm.import.upload'), [
                'file' => UploadedFile::fake()->createWithContent('kontakte.csv', $csv),
                'use_type_column' => '0',
                'crm_contact_type_id' => $this->artistType->id,
            ])->assertOk();
            $this->post(route('crm.import.execute'), [
                'mapping' => ['display_name' => 0, 'properties' => []],
                'relations' => ['organization' => 1, 'organization_label' => 2],
                'duplicates' => ['enabled' => true, 'match_by' => 'display_name', 'action' => 'update'],
            ])->assertRedirect();
        }

        $this->assertSame(1, CrmContact::query()->where('display_name', 'Ada Lund')->count());
        $this->assertSame(1, CrmContactLink::query()->where('organization_crm_contact_id', $school->id)->count());
    }

    private function contact(CrmContactType $type, string $name): CrmContact
    {
        return CrmContact::factory()->create([
            'crm_contact_type_id' => $type->id,
            'display_name' => $name,
            'is_active' => true,
        ]);
    }

    private function value(CrmContact $contact, CrmProperty $property, string $value): void
    {
        CrmPropertyValue::query()->create([
            'crm_contact_id' => $contact->id,
            'crm_property_id' => $property->id,
            'value' => $value,
        ]);
    }
}
