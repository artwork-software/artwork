<?php

namespace Tests\Feature\Http\Controllers;

use Artwork\Modules\Accommodation\Models\Accommodation;
use Artwork\Modules\ArtistResidency\Models\Artist;
use Artwork\Modules\ArtistResidency\Models\ArtistResidency;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Models\CrmPropertyGroup;
use Artwork\Modules\Freelancer\Models\Freelancer;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Aufenthalte für Personen aus weiteren Adressbüchern: Welche Kontaktarten zuweisbar sind, legt die Einstellung
 * „Künstler*innenaufenthalte“ fest. Kontakte anderer Kontaktarten werden nur verknüpft und angezeigt.
 */
final class ArtistResidencyContactTypesTest extends FeatureTestCase
{
    private function type(string $slug, string $name, bool $system = true): CrmContactType
    {
        return CrmContactType::withTrashed()->firstOrCreate(
            ['slug' => $slug],
            ['name' => $name, 'is_system' => $system, 'is_active' => true]
        );
    }

    private function contact(CrmContactType $type, string $name, ?object $entity = null): CrmContact
    {
        return CrmContact::query()->create([
            'crm_contact_type_id' => $type->id,
            'display_name' => $name,
            'is_active' => true,
            'entity_type' => $entity?->getMorphClass(),
            'entity_id' => $entity?->id,
        ]);
    }

    /**
     * @param list<int> $typeIds
     */
    private function allowTypes(array $typeIds): void
    {
        $settings = app(GeneralSettings::class);
        $settings->artist_residency_contact_type_ids = $typeIds;
        $settings->save();
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function payload(Project $project, array $overrides = []): array
    {
        return array_merge([
            'project_id' => $project->id,
            'accommodation_id' => Accommodation::factory()->create()->id,
            'cost_per_night' => 80,
            'daily_allowance' => 28,
            'days' => 2,
            'do_not_save_artist' => false,
        ], $overrides);
    }

    #[Test]
    public function withoutTheSettingOnlyArtistContactsCanBeAssigned(): void
    {
        $freelancer = $this->contact($this->type('freelancer', 'Freelancer'), 'Tina Technik');
        $project = Project::factory()->create();
        $this->actingAsAdmin();

        $this->postJson(
            route('artist-residencies.store', $project),
            $this->payload($project, ['artist_crm_contact_id' => $freelancer->id])
        )->assertUnprocessable()->assertJsonValidationErrors('artist_crm_contact_id');

        $this->assertDatabaseCount('artist_residencies', 0);
    }

    #[Test]
    public function contactOfAnEnabledTypeIsLinkedWithoutCreatingAnArtistOrWritingBack(): void
    {
        $type = $this->type('freelancer', 'Freelancer');
        $freelancerEntity = Freelancer::factory()->create();
        $freelancer = $this->contact($type, 'Tina Technik', $freelancerEntity);
        $group = CrmPropertyGroup::query()->create(['name' => 'Kontakt ' . uniqid(), 'sort_order' => 0]);
        $phone = CrmProperty::query()->create([
            'crm_property_group_id' => $group->id,
            'name' => 'Telefon',
            'type' => 'text',
            'is_system' => false,
            'sort_order' => 0,
        ]);
        $this->allowTypes([$type->id]);
        $project = Project::factory()->create();
        $artistsBefore = Artist::query()->count();
        $contactsBefore = CrmContact::query()->count();
        $this->actingAsAdmin();

        $this->postJson(route('artist-residencies.store', $project), $this->payload($project, [
            'artist_crm_contact_id' => $freelancer->id,
            // Fremder Name und fremde Werte aus dem Fenster zählen nicht
            'name' => 'Anderer Name',
            'first_name' => 'Tina',
            'last_name' => 'Technik',
            'phone_number' => '040 123',
            'sync_crm_changes' => true,
            'crm_property_values' => [$phone->id => '0000'],
            // Die Vorbelegung „nicht speichern“ darf die Verknüpfung nicht verhindern
            'do_not_save_artist' => true,
        ]))->assertOk();

        $residency = ArtistResidency::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertSame($freelancer->id, $residency->artist_crm_contact_id);
        $this->assertNull($residency->artist_id);
        $this->assertSame('Tina Technik', $residency->name);
        $this->assertSame('Tina', $residency->first_name);
        $this->assertSame('040 123', $residency->phone_number);
        $this->assertFalse((bool) $residency->do_not_save_artist);
        $this->assertSame($artistsBefore, Artist::query()->count());
        $this->assertSame($contactsBefore, CrmContact::query()->count());
        $this->assertDatabaseMissing('crm_property_values', ['crm_contact_id' => $freelancer->id]);
    }

    #[Test]
    public function updatingAResidencyOfAnotherContactTypeKeepsTheContactUntouched(): void
    {
        $type = $this->type('freelancer', 'Freelancer');
        $freelancer = $this->contact($type, 'Tina Technik');
        $this->allowTypes([$type->id]);
        $project = Project::factory()->create();
        $residency = ArtistResidency::factory()->create([
            'project_id' => $project->id,
            'artist_crm_contact_id' => $freelancer->id,
            'artist_id' => null,
            'name' => 'Tina Technik',
            'do_not_save_artist' => false,
        ]);
        $artistsBefore = Artist::query()->count();
        $this->actingAsAdmin();

        $this->patchJson(route('artist-residencies.update', $residency), $this->payload($project, [
            'id' => $residency->id,
            'artist_crm_contact_id' => $freelancer->id,
            'name' => 'Umbenannt im Fenster',
            'daily_allowance' => 35,
            'description' => 'Anreise mit dem Bus',
        ]))->assertOk();

        $residency->refresh();
        $this->assertSame('Tina Technik', $residency->name);
        $this->assertSame(35.0, (float) $residency->daily_allowance);
        $this->assertSame('Anreise mit dem Bus', $residency->description);
        $this->assertSame($freelancer->id, $residency->artist_crm_contact_id);
        $this->assertSame('Tina Technik', $freelancer->fresh()->display_name);
        $this->assertSame($artistsBefore, Artist::query()->count());
    }

    #[Test]
    public function tabPayloadListsContactsOfEnabledTypesOnly(): void
    {
        $freelancerType = $this->type('freelancer', 'Freelancer');
        $providerType = $this->type('service_provider', 'Dienstleister');
        $freelancer = $this->contact($freelancerType, 'Tina Technik');
        $this->contact($providerType, 'Licht GmbH');
        $this->allowTypes([$freelancerType->id]);
        $project = Project::factory()->create();
        $this->actingAsAdmin();

        $types = $this->getJson(route('projects.tabs.artist-residencies', $project))
            ->assertOk()
            ->json('additional_contact_types');

        $this->assertSame([$freelancerType->id], array_column($types, 'id'));
        $this->assertContains($freelancer->id, array_column($types[0]['contacts'], 'id'));
    }

    #[Test]
    public function settingsOfferAddressBooksExceptArtistsAccommodationsAndTicketBuyers(): void
    {
        $this->type('artist', 'Künstler*in');
        $this->type('accommodation', 'Unterkunft');
        $this->type('ticketing', 'Ticketkäufer*in');
        $freelancerType = $this->type('freelancer', 'Freelancer');
        $custom = $this->type('technik-' . uniqid(), 'Technik extern', false);
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);

        $offered = collect(
            $this->get(route('project.settings.artist_residencies'))
                ->assertOk()
                ->viewData('page')['props']['artistResidencyContactTypes']
        );

        $this->assertTrue($offered->contains('id', $freelancerType->id));
        $this->assertTrue($offered->contains('id', $custom->id));
        $this->assertTrue($offered->firstWhere('id', $freelancerType->id)['mirrored']);
        $this->assertFalse($offered->firstWhere('id', $custom->id)['mirrored']);
        $this->assertFalse($offered->contains('name', 'Unterkunft'));
        $this->assertFalse($offered->contains('name', 'Ticketkäufer*in'));
        $this->assertFalse($offered->contains('name', 'Künstler*in'));
    }

    #[Test]
    public function settingsStoreTheEnabledContactTypesAndRejectUnknownOnes(): void
    {
        $freelancerType = $this->type('freelancer', 'Freelancer');
        $accommodationType = $this->type('accommodation', 'Unterkunft');
        $this->actingAsUserWith([PermissionEnum::PROJECT_SETTINGS_UPDATE->value]);
        $base = [
            'breakfast_deduction_per_day' => 5.6,
            'artist_residency_do_not_save_default' => false,
            'artist_residency_daily_allowance_default' => 0,
            'artist_residency_name_columns' => [['key' => 'name', 'enabled' => true]],
        ];

        $this->patch(route('project_settings.artist_residency.update'), $base + [
            'artist_residency_contact_type_ids' => [$freelancerType->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame(
            [$freelancerType->id],
            app(GeneralSettings::class)->refresh()->artist_residency_contact_type_ids
        );

        // Ohne das Feld bleibt die Auswahl stehen
        $this->patch(route('project_settings.artist_residency.update'), $base)->assertSessionHasNoErrors();
        $this->assertSame(
            [$freelancerType->id],
            app(GeneralSettings::class)->refresh()->artist_residency_contact_type_ids
        );

        $this->patch(route('project_settings.artist_residency.update'), $base + [
            'artist_residency_contact_type_ids' => [$accommodationType->id],
        ])->assertSessionHasErrors('artist_residency_contact_type_ids.0');
    }
}
