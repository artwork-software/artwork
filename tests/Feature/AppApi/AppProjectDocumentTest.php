<?php

namespace Tests\Feature\AppApi;

use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\ComponentInTab;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectFile;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\Project\Services\ProjectDocumentPlacementService;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Uploading project documents from the app, with the web's rights and limits. */
final class AppProjectDocumentTest extends TestCase
{
    private Project $project;

    private ProjectTab $tab;

    private ComponentInTab $area;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();

        $settings = app(GeneralSettings::class);
        $settings->allowed_project_file_mimetypes = ['pdf'];
        $settings->allowed_project_file_size = 1;
        $settings->save();

        $this->project = Project::factory()->create();
        $this->tab = ProjectTab::factory()->create(['visible_for_all' => true]);
        $this->area = ComponentInTab::create([
            'project_tab_id' => $this->tab->id,
            'component_id' => Component::create([
                'name' => 'Project Documents',
                'type' => ProjectTabComponentEnum::PROJECT_DOCUMENTS->value,
                'data' => [],
                'special' => true,
                'permission_type' => 'allSeeAndEdit',
            ])->id,
            'order' => 0,
            'scope' => [$this->tab->id],
        ]);
    }

    #[Test]
    public function teamMembersUploadIntoTheDocumentComponentOfATab(): void
    {
        $user = User::factory()->create();
        $this->project->users()->attach($user->id, ['can_write' => true]);
        Passport::actingAs($user, ['app']);

        $components = $this->getJson(route('app.v1.projects.tab', [$this->project, $this->tab]))
            ->assertOk()
            ->json('components');
        $documents = collect($components)->firstWhere('type', 'documents');
        $this->assertTrue($documents['is_writable']);
        $placementKey = $documents['value']['placement_key'];
        $this->assertSame(ProjectDocumentPlacementService::keyFor($this->area->id, false), $placementKey);

        $response = $this->upload('rider.pdf', $placementKey)
            ->assertCreated()
            ->assertJsonPath('file.name', 'rider.pdf');

        $file = ProjectFile::query()->findOrFail($response->json('file.id'));
        $this->assertSame($this->tab->id, $file->tab_id);
        $this->assertSame($placementKey, $file->uploaded_via);
        $this->assertTrue($file->accessingUsers()->whereKey($user->id)->exists());
        Storage::assertExists($file->storagePath());
        $this->getJson(route('app.v1.projects.tab', [$this->project, $this->tab]))
            ->assertJsonFragment(['name' => 'rider.pdf']);
    }

    #[Test]
    public function theInstanceAndUploadAreaLimitsApply(): void
    {
        $user = User::factory()->create();
        $this->project->users()->attach($user->id);
        Passport::actingAs($user, ['app']);
        $placementKey = ProjectDocumentPlacementService::keyFor($this->area->id, false);

        $this->upload('notes.txt', $placementKey, mime: 'text/plain')->assertUnprocessable();
        $this->upload('big.pdf', $placementKey, kilobytes: 2048)->assertUnprocessable();
        $this->postJson(route('app.v1.projects.files.store', $this->project), ['tab_id' => $this->tab->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->area->update([
            'upload_settings' => ['allowed_extensions' => [], 'max_file_size_mb' => null, 'max_files' => 1],
        ]);
        $this->upload('rider.pdf', $placementKey)->assertCreated();
        $this->upload('second.pdf', $placementKey)->assertUnprocessable();
        $this->assertSame(1, ProjectFile::query()->count());
    }

    #[Test]
    public function uploadsFollowTheWebsRuleAndNeedSightOfTheTab(): void
    {
        Passport::actingAs(User::factory()->create(), ['app']);
        $this->upload('rider.pdf', null)->assertForbidden();

        // "view projects" alone is not enough; the tab offers no upload
        $this->actingAsApiUserWith(PermissionEnum::PROJECT_VIEW->value);
        $components = $this->getJson(route('app.v1.projects.tab', [$this->project, $this->tab]))->json('components');
        $this->assertFalse(collect($components)->firstWhere('type', 'documents')['is_writable']);
        $this->upload('rider.pdf', null)->assertForbidden();

        // Team members upload like in the web (ProjectFilePolicy::create), also without write rights
        $member = User::factory()->create();
        $this->project->users()->attach($member->id, ['can_write' => false]);
        Passport::actingAs($member, ['app']);
        $components = $this->getJson(route('app.v1.projects.tab', [$this->project, $this->tab]))->json('components');
        $this->assertTrue(collect($components)->firstWhere('type', 'documents')['is_writable']);
        $this->upload('rider.pdf', null)->assertCreated();

        $hidden = ProjectTab::factory()->create(['visible_for_all' => false]);
        $this->postJson(route('app.v1.projects.files.store', $this->project), [
            'file' => UploadedFile::fake()->create('rider.pdf', 10, 'application/pdf'),
            'tab_id' => $hidden->id,
        ])->assertForbidden();

        $this->assertSame(1, ProjectFile::query()->count());
    }

    private function upload(
        string $name,
        ?string $placementKey,
        int $kilobytes = 10,
        string $mime = 'application/pdf',
    ): TestResponse {
        return $this->postJson(route('app.v1.projects.files.store', $this->project), [
            'file' => UploadedFile::fake()->create($name, $kilobytes, $mime),
            'tab_id' => $this->tab->id,
            'placement_key' => $placementKey,
        ]);
    }
}
