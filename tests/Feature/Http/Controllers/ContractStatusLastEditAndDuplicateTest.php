<?php

namespace Tests\Feature\Http\Controllers;

use Artwork\Modules\Contract\Models\Contract;
use Artwork\Modules\Contract\Models\ContractStatus;
use Artwork\Modules\DocumentRequest\Models\DocumentRequest;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Vertragsstatus als Auswahlliste, „Letzte Bearbeitung“ statt Stichtag und das Duplizieren von Verträgen.
 */
final class ContractStatusLastEditAndDuplicateTest extends FeatureTestCase
{
    #[Test]
    public function default_statuses_are_available_as_selection(): void
    {
        $this->actingAs(User::factory()->create());

        $names = collect($this->getJson(route('contract_statuses.index'))->assertOk()->json())->pluck('name');

        foreach (['Final', 'Gedruckt', 'Unterschrieben'] as $name) {
            $this->assertContains($name, $names);
        }
    }

    #[Test]
    public function statuses_are_maintained_with_the_project_settings_permission(): void
    {
        $this->actingAsUserWith(PermissionEnum::PROJECT_SETTINGS_UPDATE->value);

        $this->post(route('contract_statuses.store'), ['name' => 'Versendet', 'color' => '#112233'])
            ->assertSessionHasNoErrors();
        $status = ContractStatus::query()->where('name', 'Versendet')->firstOrFail();

        $this->post(route('contract_statuses.store'), ['name' => 'Versendet'])->assertSessionHasErrors('name');
        $this->post(route('contract_statuses.store'), ['name' => ''])->assertSessionHasErrors('name');

        $this->delete(route('contract_statuses.delete', $status))->assertSessionHasNoErrors();
        $this->assertModelMissing($status);
    }

    #[Test]
    public function statuses_cannot_be_changed_without_the_settings_permission(): void
    {
        $this->actingAs(User::factory()->create());
        $status = ContractStatus::factory()->create();

        $this->post(route('contract_statuses.store'), ['name' => 'Neu'])->assertForbidden();
        $this->patch(route('contract_statuses.update', $status), ['name' => 'Anders'])->assertForbidden();
        $this->delete(route('contract_statuses.delete', $status))->assertForbidden();
    }

    #[Test]
    public function renaming_a_status_follows_in_contracts_and_document_requests(): void
    {
        $admin = $this->actingAsAdmin();
        $status = ContractStatus::factory()->create(['name' => 'In Prüfung']);
        $contract = Contract::factory()->create(['contract_state' => 'In Prüfung']);
        $freeText = Contract::factory()->create(['contract_state' => 'liegt beim Anwalt']);
        $documentRequest = DocumentRequest::create([
            'requester_id' => $admin->id,
            'status' => DocumentRequest::STATUS_OPEN,
            'contract_state' => 'In Prüfung',
        ]);

        $this->patch(route('contract_statuses.update', $status), ['name' => 'Geprüft'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Geprüft', $contract->refresh()->contract_state);
        $this->assertSame('Geprüft', $documentRequest->refresh()->contract_state);
        // Ältere Freitexte bleiben stehen
        $this->assertSame('liegt beim Anwalt', $freeText->refresh()->contract_state);
    }

    #[Test]
    public function master_data_page_lists_statuses_with_their_usage(): void
    {
        $this->actingAsAdmin();
        ContractStatus::factory()->create(['name' => 'Zur Unterschrift']);
        Contract::factory()->count(2)->create(['contract_state' => 'Zur Unterschrift']);

        $this->get(route('project.settings'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where(
                'contractStatuses',
                fn ($statuses) => collect($statuses)->firstWhere('name', 'Zur Unterschrift')['usage_count'] === 2
            ));
    }

    #[Test]
    public function last_edit_is_set_by_the_upload_and_cannot_be_set_by_hand(): void
    {
        Carbon::setTestNow('2026-12-14 10:00:00');
        $this->actingAsAdmin();
        $project = Project::factory()->create();

        $this->post(route('contracts.store', $project), [
            'file' => UploadedFile::fake()->create('Vertrag.pdf', 20, 'application/pdf'),
            'contract_partner' => 'Ensemble Nord',
            'deadline_date' => '2020-01-01',
        ])->assertSessionHasNoErrors();

        $contract = Contract::query()->where('contract_partner', 'Ensemble Nord')->firstOrFail();
        $this->assertSame('2026-12-14', $contract->deadline_date->toDateString());

        // Bearbeiten ohne neue Datei lässt das Datum stehen, auch wenn eines mitgeschickt wird
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->patch(route('contracts.update', $contract), [
            'contract_partner' => 'Ensemble Nord e. V.',
            'deadline_date' => '2030-05-05',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-14', $contract->refresh()->deadline_date->toDateString());

        // Eine neue Datei setzt es auf den Tag des Uploads
        $this->patch(route('contracts.update', $contract), [
            'contract_partner' => 'Ensemble Nord e. V.',
            'file' => UploadedFile::fake()->create('Vertrag-v2.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-20', $contract->refresh()->deadline_date->toDateString());

        Carbon::setTestNow('2026-12-24 10:00:00');
        $this->post(route('contracts.store.file'), [
            'contract' => $contract->id,
            'file' => UploadedFile::fake()->create('Vertrag-v3.pdf', 20, 'application/pdf'),
        ])->assertOk();
        $this->assertSame('2026-12-24', $contract->refresh()->deadline_date->toDateString());
    }

    #[Test]
    public function duplicating_copies_fields_and_access_but_no_file(): void
    {
        $admin = $this->actingAsAdmin();
        $colleague = User::factory()->create();
        $project = Project::factory()->create();
        Storage::disk('local')->put('contracts/original.pdf', 'pdf');
        $contract = Contract::factory()->create([
            'name' => 'Original.pdf',
            'basename' => 'original.pdf',
            'project_id' => $project->id,
            'contract_partner' => 'Compagnie Süd',
            'amount' => 4200,
            'contract_state' => 'Final',
            'contract_state_comment' => 'Fassung 3',
            'ksk_liable' => true,
            'deadline_date' => '2026-11-01',
            'creator_id' => $colleague->id,
        ]);
        $contract->accessingUsers()->sync([$colleague->id]);

        $this->post(route('contracts.duplicate', $contract))->assertSessionHas('success');

        $copy = Contract::query()->where('id', '!=', $contract->id)
            ->where('contract_partner', 'Compagnie Süd')->firstOrFail();
        $this->assertSame('', (string) $copy->basename);
        $this->assertNull($copy->deadline_date);
        $this->assertSame($project->id, $copy->project_id);
        $this->assertSame(4200, (int) $copy->amount);
        $this->assertSame('Final', $copy->contract_state);
        $this->assertSame('Fassung 3', $copy->contract_state_comment);
        $this->assertTrue($copy->ksk_liable);
        $this->assertSame($admin->id, $copy->creator_id);
        $this->assertEqualsCanonicalizing(
            [$colleague->id, $admin->id],
            $copy->accessingUsers()->pluck('users.id')->all()
        );

        // Die Originaldatei bleibt unberührt, die Kopie hat nichts zum Herunterladen
        Storage::disk('local')->assertExists('contracts/original.pdf');
        $this->get(route('contracts.download', $copy))->assertNotFound();

        // Datei nachreichen: nichts Fremdes wird gelöscht, „Letzte Bearbeitung“ wird gesetzt
        $this->patch(route('contracts.update', $copy), [
            'contract_partner' => 'Compagnie Süd',
            'file' => UploadedFile::fake()->create('Kopie.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertNotSame('', (string) $copy->refresh()->basename);
        $this->assertNotNull($copy->deadline_date);
        Storage::disk('local')->assertExists('contracts/original.pdf');
    }

    #[Test]
    public function duplicating_requires_access_to_the_contract(): void
    {
        $contract = Contract::factory()->create(['project_id' => Project::factory()->create()->id]);
        $this->actingAs(User::factory()->create());

        $this->post(route('contracts.duplicate', $contract))->assertForbidden();

        $this->assertSame(1, Contract::query()->count());
    }
}
