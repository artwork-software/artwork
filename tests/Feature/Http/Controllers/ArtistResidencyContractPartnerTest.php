<?php

namespace Tests\Feature\Http\Controllers;

use Artwork\Modules\ArtistResidency\Models\ArtistResidency;
use Artwork\Modules\ArtistResidency\Services\ArtistResidencyService;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Models\CrmPropertyGroup;
use Artwork\Modules\Crm\Models\CrmPropertyValue;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Vertragspartner*innen der Künstler*innenaufenthalte, halbe zusätzliche Tage und der Per-Diem-Export
 * mit einer Seite je Vertragspartner*in.
 */
final class ArtistResidencyContractPartnerTest extends FeatureTestCase
{
    /**
     * @param array<string, string> $properties
     */
    private function contact(string $name, array $properties = []): CrmContact
    {
        $type = CrmContactType::query()->create(['name' => 'Agentur', 'slug' => 'partner-' . uniqid()]);
        $contact = CrmContact::query()->create([
            'crm_contact_type_id' => $type->id,
            'display_name' => $name,
            'is_active' => true,
        ]);

        if ($properties !== []) {
            $group = CrmPropertyGroup::query()->create(['name' => 'Basis ' . uniqid(), 'is_confidential' => false]);
            foreach ($properties as $propertyName => $value) {
                $property = CrmProperty::query()->firstOrCreate(
                    ['name' => $propertyName],
                    ['crm_property_group_id' => $group->id, 'type' => 'text']
                );
                CrmPropertyValue::query()->create([
                    'crm_contact_id' => $contact->id,
                    'crm_property_id' => $property->id,
                    'value' => $value,
                ]);
            }
        }

        return $contact;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function residency(Project $project, array $attributes = []): ArtistResidency
    {
        return ArtistResidency::factory()->create(array_merge([
            'project_id' => $project->id,
            'do_not_save_artist' => true,
            'arrival_date' => '2027-03-01',
            'departure_date' => '2027-03-03',
            'days' => 2,
            'cost_per_night' => 0,
            'daily_allowance' => 28,
            'additional_daily_allowance' => 0,
            'breakfast_count' => 0,
            'breakfast_deduction_per_day' => 0,
        ], $attributes));
    }

    #[Test]
    public function a_contract_partner_gets_its_own_table_and_can_be_removed_again(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create();
        $partner = $this->contact('Compagnie Süd');

        $this->postJson(
            route('artist-residencies.contract-partners.store', $project),
            ['crm_contact_id' => $partner->id]
        )->assertOk();
        // Doppeltes Hinzufügen legt keine zweite Tabelle an
        $this->postJson(
            route('artist-residencies.contract-partners.store', $project),
            ['crm_contact_id' => $partner->id]
        )->assertOk();

        $residency = $this->residency($project, ['contract_partner_crm_contact_id' => $partner->id]);

        $payload = $this->getJson(route('projects.tabs.artist-residencies', $project))->assertOk()->json();
        $this->assertSame([['id' => $partner->id, 'display_name' => 'Compagnie Süd']], $payload['contract_partners']);
        $this->assertSame($partner->id, $payload['artist_residencies'][0]['contract_partner_crm_contact_id']);

        $this->deleteJson(route('artist-residencies.contract-partners.destroy', [$project, $partner]))->assertOk();

        $this->assertSame(0, $project->artistResidencyContractPartners()->count());
        // Der Aufenthalt bleibt erhalten und steht ohne Vertragspartner*in
        $this->assertNull($residency->refresh()->contract_partner_crm_contact_id);
    }

    #[Test]
    public function contract_partners_need_write_access_to_the_project(): void
    {
        $project = Project::factory()->create();
        $partner = $this->contact('Compagnie Süd');
        $this->actingAs(User::factory()->create());

        $this->postJson(
            route('artist-residencies.contract-partners.store', $project),
            ['crm_contact_id' => $partner->id]
        )->assertForbidden();
        $this->deleteJson(route('artist-residencies.contract-partners.destroy', [$project, $partner]))
            ->assertForbidden();
    }

    #[Test]
    public function a_residency_stores_its_contract_partner_and_half_additional_days(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create();
        $partner = $this->contact('Ensemble Nord');

        $this->post(route('artist-residencies.store', $project), [
            'project_id' => $project->id,
            'do_not_save_artist' => true,
            'name' => 'Mira Tanz',
            'arrival_date' => '2027-03-01',
            'departure_date' => '2027-03-03',
            'days' => 2,
            'cost_per_night' => 0,
            'daily_allowance' => 28,
            'additional_daily_allowance' => 0.5,
            'contract_partner_crm_contact_id' => $partner->id,
        ])->assertSessionHasNoErrors();

        $residency = ArtistResidency::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertSame($partner->id, $residency->contract_partner_crm_contact_id);
        $this->assertEqualsWithDelta(0.5, (float) $residency->additional_daily_allowance, 0.001);

        $this->post(route('artist-residencies.store', $project), [
            'project_id' => $project->id,
            'do_not_save_artist' => true,
            'name' => 'Ohne Partner',
            'cost_per_night' => 0,
            'daily_allowance' => 28,
            'contract_partner_crm_contact_id' => 999999,
        ])->assertSessionHasErrors('contract_partner_crm_contact_id');
    }

    #[Test]
    public function per_diem_export_has_one_page_per_contract_partner(): void
    {
        $project = Project::factory()->create();
        $south = $this->contact('Compagnie Süd', [
            'Straße, Hausnummer' => 'Hafenweg 3',
            'PLZ' => '20457',
            'Stadt' => 'Hamburg',
            'Land' => 'Deutschland',
            'Email' => 'buero@compagnie-sued.test',
            'Telefon' => '040 123456',
        ]);
        $north = $this->contact('Ensemble Nord');
        $empty = $this->contact('Leere Tabelle');
        $project->artistResidencyContractPartners()->attach([$south->id, $north->id, $empty->id]);

        $this->residency($project, ['name' => 'Anna Süd', 'contract_partner_crm_contact_id' => $south->id]);
        $this->residency($project, ['name' => 'Ben Süd', 'contract_partner_crm_contact_id' => $south->id]);
        $this->residency($project, ['name' => 'Cleo Nord', 'contract_partner_crm_contact_id' => $north->id]);
        $this->residency($project, ['name' => 'Dana Frei']);

        $service = app(ArtistResidencyService::class);
        $pages = $service->perDiemPages($project, $service->getArtistResidenciesByProjectId($project->id));

        // Vertragspartner*innen ohne Aufenthalte bekommen keine Seite
        $this->assertSame(
            ['Compagnie Süd', 'Ensemble Nord', null],
            array_map(static fn (array $page): ?string => $page['partner']['name'] ?? null, $pages)
        );
        $this->assertSame([2, 1, 1], array_map(static fn (array $page): int => $page['residencies']->count(), $pages));
        $this->assertSame('Hafenweg 3', $pages[0]['partner']['street']);
        $this->assertSame('20457', $pages[0]['partner']['zip_code']);
        $this->assertSame('buero@compagnie-sued.test', $pages[0]['partner']['email']);
    }

    #[Test]
    public function per_diem_export_prints_only_contact_fields_the_exporting_user_may_see(): void
    {
        $project = Project::factory()->create();
        $partner = $this->contact('Compagnie Süd', [
            'Straße, Hausnummer' => 'Hafenweg 3',
            'Email' => 'buero@compagnie-sued.test',
        ]);
        CrmPropertyGroup::query()
            ->whereIn('id', CrmProperty::query()->whereIn('name', ['Straße, Hausnummer', 'Email'])->pluck('crm_property_group_id'))
            ->update(['is_confidential' => true]);
        $project->artistResidencyContractPartners()->attach($partner->id);
        $this->residency($project, ['name' => 'Anna Süd', 'contract_partner_crm_contact_id' => $partner->id]);
        $this->actingAs(User::factory()->create());

        $service = app(ArtistResidencyService::class);
        $pages = $service->perDiemPages($project, $service->getArtistResidenciesByProjectId($project->id));

        $this->assertSame('Compagnie Süd', $pages[0]['partner']['name']);
        $this->assertNull($pages[0]['partner']['street']);
        $this->assertNull($pages[0]['partner']['email']);

        // CRM-Manager*innen sehen vertrauliche Gruppen
        $this->actingAsAdmin();
        $pages = $service->perDiemPages($project, $service->getArtistResidenciesByProjectId($project->id));
        $this->assertSame('Hafenweg 3', $pages[0]['partner']['street']);
    }

    #[Test]
    public function per_diem_export_without_residencies_still_has_one_page(): void
    {
        $project = Project::factory()->create();
        $service = app(ArtistResidencyService::class);

        $pages = $service->perDiemPages($project, $service->getArtistResidenciesByProjectId($project->id));

        $this->assertCount(1, $pages);
        $this->assertNull($pages[0]['partner']);
    }

    #[Test]
    public function additional_days_are_only_accepted_in_half_day_steps(): void
    {
        $this->actingAsAdmin();
        $project = Project::factory()->create();

        $this->post(route('artist-residencies.store', $project), [
            'project_id' => $project->id,
            'do_not_save_artist' => true,
            'name' => 'Mira Tanz',
            'cost_per_night' => 0,
            'daily_allowance' => 28,
            'additional_daily_allowance' => 0.3,
        ])->assertSessionHasErrors('additional_daily_allowance');

        $this->assertSame(0, ArtistResidency::query()->where('project_id', $project->id)->count());
    }

    /**
     * Auch der allgemeine PDF- und der Excel-Export zeigen die beiden Frühstücks-Spalten nicht mehr; der
     * Abzug mindert die Auszahlung weiterhin.
     */
    #[Test]
    public function general_pdf_and_excel_export_hide_the_breakfast_columns(): void
    {
        $user = $this->actingAsAdmin();
        $project = Project::factory()->create(['name' => 'Sommerfestival']);
        // 2 Nächte à 28 = 56, abzüglich 1 Frühstück à 5 = 51
        $this->residency($project, ['breakfast_count' => 1, 'breakfast_deduction_per_day' => 5]);
        $residencies = app(ArtistResidencyService::class)->getArtistResidenciesByProjectId($project->id);

        foreach (['pdf.artist-residency-per-diem', 'exports.artist-residency-per-diem'] as $view) {
            $html = view($view, [
                'artistResidencies' => $residencies,
                'project' => $project->load(['costCenter']),
                'user' => $user,
                'language' => 'de',
            ])->render();

            $this->assertStringNotContainsString('Anzahl Frühstück', $html, $view);
            $this->assertStringContainsString('51', $html, $view);
            // Kopf-, Daten- und Summenzeile haben gleich viele Spalten
            preg_match_all('/<tr\b.*?<\/tr>/s', $html, $rows);
            $widths = array_map(
                static function (string $row): int {
                    preg_match_all('/<t[dh]\b[^>]*>/', $row, $cells);

                    return array_sum(array_map(
                        static fn (string $cell): int => preg_match('/colspan="(\d+)"/', $cell, $span)
                            ? (int) $span[1]
                            : 1,
                        $cells[0]
                    ));
                },
                array_filter($rows[0], static fn (string $row): bool => substr_count($row, '<t') > 8)
            );
            $this->assertCount(1, array_unique($widths), $view . ': ' . implode(',', $widths));
        }
    }

    #[Test]
    public function per_diem_page_shows_the_partner_counts_half_days_and_hides_the_breakfast_columns(): void
    {
        $project = Project::factory()->create(['name' => 'Sommerfestival']);
        $partner = $this->contact('Compagnie Süd', ['Stadt' => 'Hamburg', 'PLZ' => '20457']);
        $project->artistResidencyContractPartners()->attach($partner->id);
        $this->residency($project, [
            'name' => 'Anna Süd',
            'contract_partner_crm_contact_id' => $partner->id,
            // 2 Nächte + 0,5 Tage à 28 = 70, abzüglich 1 Frühstück à 5 = 65
            'additional_daily_allowance' => 0.5,
            'breakfast_count' => 1,
            'breakfast_deduction_per_day' => 5,
        ]);
        $this->residency($project, ['name' => 'Dana Frei']);

        $service = app(ArtistResidencyService::class);
        $pages = $service->perDiemPages($project, $service->getArtistResidenciesByProjectId($project->id));
        $pages[0]['number'] = 41;
        $pages[1]['number'] = 42;

        $html = view('pdf.artist-residency-per-diem-standalone', [
            'pages' => $pages,
            'project' => $project,
            'language' => 'de',
            'bigLogoBase64' => null,
            'letterhead' => ['name' => '', 'street' => '', 'zip_code' => '', 'city' => '', 'email' => ''],
        ])->render();

        $this->assertStringContainsString('Compagnie Süd', $html);
        $this->assertStringContainsString('20457 Hamburg', $html);
        $this->assertStringContainsString(': 41', $html);
        $this->assertStringContainsString(': 42', $html);
        // Eine Seite je Tabelle: genau ein Seitenumbruch zwischen zwei Seiten
        $this->assertSame(1, substr_count($html, 'class="page-break"'));
        $this->assertStringContainsString('70,00', $html);
        $this->assertStringContainsString('65,00', $html);
        $this->assertStringNotContainsString(__('export.breakfast_count', [], 'de'), $html);
        $this->assertStringNotContainsString(__('export.breakfast_deduction_total', [], 'de'), $html);
    }
}
