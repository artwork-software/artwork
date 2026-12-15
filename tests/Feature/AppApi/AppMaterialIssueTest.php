<?php

namespace Tests\Feature\AppApi;

use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\InternalIssue\Models\InternalIssue;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\ComponentInTab;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The project tab "Materialausgaben" in the app: the issues, and what the web lets a user do on them. */
final class AppMaterialIssueTest extends TestCase
{
    private Project $project;

    private ProjectTab $tab;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->tab = ProjectTab::factory()->create(['visible_for_all' => true]);
        ComponentInTab::create([
            'project_tab_id' => $this->tab->id,
            'component_id' => Component::create([
                'name' => 'Materialausgaben',
                'type' => ProjectTabComponentEnum::PROJECT_MATERIAL_ISSUE_COMPONENT->value,
                'data' => [],
                'special' => true,
                'permission_type' => 'allSeeAndEdit',
            ])->id,
            'order' => 0,
        ]);
    }

    #[Test]
    public function theTabListsTheProjectsIssuesWithTheirArticles(): void
    {
        $reader = $this->member(canWrite: false);
        $room = Room::factory()->create(['name' => 'Probebühne']);
        $fresnel = InventoryArticle::factory()->create(['name' => 'Fresnel', 'quantity' => 4]);
        $internal = InternalIssue::factory()->create([
            'name' => 'Probenbedarf',
            'project_id' => $this->project->id,
            'room_id' => $room->id,
            'start_date' => '2030-03-02',
            'start_time' => '09:00:00',
            'end_date' => '2030-03-04',
            'end_time' => '18:30:00',
            'notes' => null,
        ]);
        $internal->articles()->attach($fresnel->id, ['quantity' => 3]);
        $subCategory = InventorySubCategory::factory()->create();
        $internal->specialItems()->create([
            'name' => 'Gaffa',
            'quantity' => 2,
            'inventory_category_id' => $subCategory->inventory_category_id,
            'inventory_sub_category_id' => $subCategory->id,
        ]);
        $internal->responsibleUsers()->attach($reader->id);
        $external = ExternalIssue::factory()->create([
            'name' => 'Leihe',
            'project_id' => $this->project->id,
            'external_name' => 'Theater am Markt',
            'external_phone' => '+49 30 123',
            'issue_date' => '2030-02-01',
            'return_date' => '2030-02-10',
        ]);
        InternalIssue::factory()->create(['project_id' => Project::factory()->create()->id]);

        $component = $this->materialComponent();

        $this->assertFalse($component['is_writable']);
        $this->assertCount(1, $component['value']['internal']);
        $issue = $component['value']['internal'][0];
        $this->assertSame([
            'id' => $internal->id,
            'name' => 'Probenbedarf',
            'start_date' => '2030-03-02',
            'start_time' => '09:00',
            'end_date' => '2030-03-04',
            'end_time' => '18:30',
            'room' => ['id' => $room->id, 'name' => 'Probebühne'],
            'notes' => null,
            'responsible_users' => [['id' => $reader->id, 'name' => $reader->full_name]],
        ], array_intersect_key($issue, array_flip([
            'id', 'name', 'start_date', 'start_time', 'end_date', 'end_time', 'room', 'notes', 'responsible_users',
        ])));
        $this->assertSame('Fresnel', $issue['articles'][0]['name']);
        $this->assertSame(3, $issue['articles'][0]['quantity']);
        // Free over the issue's period after this issue's 3 of 4 (the article has no status stock: total counts)
        $this->assertEquals(1, $issue['articles'][0]['available']);
        $this->assertSame('Gaffa', $issue['special_items'][0]['name']);
        // Sent back unchanged on edit, so the app must not drop the category
        $this->assertSame($subCategory->inventory_category_id, $issue['special_items'][0]['inventory_category_id']);
        $this->assertSame($subCategory->id, $issue['special_items'][0]['inventory_sub_category_id']);
        $this->assertFalse($issue['can_edit']);
        $this->assertSame($external->id, $component['value']['external'][0]['id']);
        $this->assertSame('+49 30 123', $component['value']['external'][0]['borrower']['phone']);
        $this->assertFalse($component['value']['external'][0]['can_handle_return']);
    }

    #[Test]
    public function projectWritersCreateEditAndDeleteInternalIssues(): void
    {
        $this->member(canWrite: true);
        $fresnel = InventoryArticle::factory()->create(['name' => 'Fresnel']);
        $this->assertTrue($this->materialComponent()['is_writable']);

        $body = [
            'name' => 'Probenbedarf',
            'start_date' => '2030-03-02',
            'start_time' => '09:00',
            'end_date' => '2030-03-02',
            'end_time' => '18:00',
            'articles' => [['id' => $fresnel->id, 'quantity' => 2]],
            'special_items' => [['name' => 'Gaffa', 'quantity' => 1]],
        ];
        $id = $this->postJson(route('app.v1.projects.material-issues.internal.store', $this->project), $body)
            ->assertCreated()
            ->assertJsonPath('issue.articles.0.quantity', 2)
            ->assertJsonPath('issue.can_edit', true)
            ->json('issue.id');
        $this->assertSame($this->project->id, InternalIssue::query()->findOrFail($id)->project_id);

        $this->postJson(route('app.v1.projects.material-issues.internal.store', $this->project), [
            ...$body,
            'end_time' => '08:00',
        ])->assertUnprocessable()->assertJsonValidationErrors('end_time');

        $route = ['project' => $this->project, 'internalIssue' => $id];
        $this->patchJson(route('app.v1.projects.material-issues.internal.update', $route), [
            ...$body,
            'name' => 'Endproben',
            'articles' => [['id' => $fresnel->id, 'quantity' => 5]],
        ])
            ->assertOk()
            ->assertJsonPath('issue.name', 'Endproben')
            ->assertJsonPath('issue.articles.0.quantity', 5);

        $this->postJson(route('app.v1.projects.material-issues.internal.special-items-done', $route))
            ->assertOk()
            ->assertJsonPath('issue.special_items_done', true);

        $this->deleteJson(route('app.v1.projects.material-issues.internal.destroy', $route))->assertNoContent();
        $this->assertModelMissing(InternalIssue::query()->make(['id' => $id]));
    }

    #[Test]
    public function readersMayNotChangeIssues(): void
    {
        $this->member(canWrite: false);
        $issue = InternalIssue::factory()->create(['project_id' => $this->project->id]);
        $route = ['project' => $this->project, 'internalIssue' => $issue];

        $this->postJson(route('app.v1.projects.material-issues.internal.store', $this->project), [
            'name' => 'X', 'start_date' => '2030-03-02', 'start_time' => '09:00',
            'end_date' => '2030-03-02', 'end_time' => '10:00',
        ])->assertForbidden();
        $this->patchJson(route('app.v1.projects.material-issues.internal.update', $route), ['name' => 'X'])
            ->assertForbidden();
        $this->deleteJson(route('app.v1.projects.material-issues.internal.destroy', $route))->assertForbidden();
        $this->getJson(route('app.v1.projects.material-issues.people', $this->project))->assertForbidden();
    }

    #[Test]
    public function issuesAreReadOnlyWhileTheInventoryModuleIsOff(): void
    {
        $this->member(canWrite: true);
        $issue = InternalIssue::factory()->create(['project_id' => $this->project->id]);
        $settings = app(ModuleSettings::class);
        $settings->inventory = false;
        $settings->save();

        $component = $this->materialComponent();
        $this->assertFalse($component['is_writable']);
        $this->assertFalse($component['value']['internal'][0]['can_edit']);
        $this->assertFalse($component['value']['internal'][0]['can_delete']);
        $this->deleteJson(route('app.v1.projects.material-issues.internal.destroy', [
            'project' => $this->project, 'internalIssue' => $issue,
        ]))->assertForbidden();
        $this->assertModelExists($issue);
    }

    #[Test]
    public function anIssueOfAnotherProjectIsNotFoundHere(): void
    {
        $this->actingAsApiUserWith(PermissionEnum::INVENTORY_DISPOSITION->value);
        $foreign = InternalIssue::factory()->create(['project_id' => Project::factory()->create()->id]);

        $this->deleteJson(route('app.v1.projects.material-issues.internal.destroy', [
            'project' => $this->project, 'internalIssue' => $foreign,
        ]))->assertNotFound();
    }

    #[Test]
    public function externalIssuesAreLentAndTheirReturnRecorded(): void
    {
        $dispatcher = $this->actingAsApiUserWith(PermissionEnum::INVENTORY_DISPOSITION->value);
        $body = [
            'name' => 'Leihe',
            'material_value' => 250,
            'issue_date' => '2030-02-01',
            'return_date' => '2030-02-10',
            'external_name' => 'Theater am Markt',
            'external_email' => 'technik@markt.example',
        ];

        $id = $this->postJson(route('app.v1.projects.material-issues.external.store', $this->project), $body)
            ->assertCreated()
            ->assertJsonPath('issue.borrower.email', 'technik@markt.example')
            ->assertJsonPath('issue.can_handle_return', true)
            ->json('issue.id');
        $route = ['project' => $this->project, 'externalIssue' => $id];

        $this->patchJson(route('app.v1.projects.material-issues.external.update', $route), [
            ...$body,
            'return_date' => '2030-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('return_date');

        $this->postJson(route('app.v1.projects.material-issues.external.return-decline', $route))
            ->assertOk()
            ->assertJsonPath('issue.return_status', ExternalIssue::RETURN_STATUS_NOT_RETURNED);
        $this->postJson(route('app.v1.projects.material-issues.external.return', $route), [
            'return_remarks' => 'Ein Kabel fehlt',
        ])
            ->assertOk()
            ->assertJsonPath('issue.return_status', ExternalIssue::RETURN_STATUS_RETURNED)
            ->assertJsonPath('issue.is_returned', true)
            ->assertJsonPath('issue.received_by.id', $dispatcher->id)
            ->assertJsonPath('issue.return_remarks', 'Ein Kabel fehlt');
    }

    #[Test]
    public function theAppTakesNoRentalDeskValuesAndKeepsTheStoredOnes(): void
    {
        $settings = app(InventoryLendingSettings::class);
        $settings->pricing_enabled = true;
        $settings->rental_desk_enabled = true;
        $settings->save();
        $this->actingAsApiUserWith(PermissionEnum::INVENTORY_DISPOSITION->value);
        $article = InventoryArticle::factory()->create(['quantity' => 5, 'is_detailed_quantity' => false]);
        $piece = InventoryDetailedQuantityArticle::factory()->create(['inventory_article_id' => $article->id]);
        $body = [
            'name' => 'Leihe',
            'material_value' => 250,
            'issue_date' => '2030-02-01',
            'return_date' => '2030-02-10',
            'external_name' => 'Theater am Markt',
            'is_rental' => true,
            'price_mode' => 'flat',
            'discount' => ['type' => 'percent', 'value' => 100],
            'charges' => [['name' => 'Gutschrift', 'amount' => 5]],
            'charges_present' => 1,
            'articles' => [['id' => $article->id, 'quantity' => 1, 'unit_price' => 0.01]],
        ];

        $id = $this->postJson(route('app.v1.projects.material-issues.external.store', $this->project), $body)
            ->assertCreated()
            ->json('issue.id');
        $issue = ExternalIssue::query()->findOrFail($id);
        $this->assertFalse((bool) $issue->is_rental);
        $this->assertNull($issue->discount_value);
        $this->assertSame(0, $issue->charges()->count());
        $this->assertNull($issue->articles()->first()->pivot->unit_price);

        // die Kasse hat Preis, Rabatt und ein Stück festgehalten: das Speichern aus der App lässt sie stehen
        $issue->articles()->updateExistingPivot($article->id, [
            'unit_price' => 15,
            'discount_name' => 'Stammkundschaft',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'detailed_article_ids' => json_encode([$piece->id]),
        ]);
        $this->patchJson(
            route('app.v1.projects.material-issues.external.update', ['project' => $this->project, 'externalIssue' => $id]),
            [...$body, 'articles' => [['id' => $article->id, 'quantity' => 2, 'unit_price' => 0.01]]]
        )->assertOk();

        $pivot = $issue->fresh()->articles()->first()->pivot;
        $this->assertSame(2, (int) $pivot->quantity);
        $this->assertEqualsWithDelta(15.0, (float) $pivot->unit_price, 0.001);
        $this->assertEqualsWithDelta(10.0, (float) $pivot->discount_value, 0.001);
        $this->assertSame([$piece->id], ExternalIssue::pieceIds($pivot->detailed_article_ids));
    }

    #[Test]
    public function theRentalPermissionAloneCreatesNoIssueInAProjectThroughTheApp(): void
    {
        $settings = app(InventoryLendingSettings::class);
        $settings->rental_desk_enabled = true;
        $settings->save();
        $this->actingAsApiUserWith(PermissionEnum::INVENTORY_RENTAL->value);

        // is_rental=true würde den Verleih-Zweig der Rechteprüfung nehmen; gespeichert würde eine Projektausgabe
        $this->postJson(route('app.v1.projects.material-issues.external.store', $this->project), [
            'name' => 'Untergeschoben',
            'material_value' => 1,
            'issue_date' => '2030-02-01',
            'return_date' => '2030-02-10',
            'external_name' => 'Jemand',
            'is_rental' => true,
        ])->assertForbidden();

        $this->assertSame(0, ExternalIssue::query()->where('project_id', $this->project->id)->count());
    }

    #[Test]
    public function onlyDispositionOrTheIssuerAnswersAReturn(): void
    {
        $this->member(canWrite: true);
        $issue = ExternalIssue::factory()->create(['project_id' => $this->project->id, 'issued_by_id' => null]);

        $this->postJson(route('app.v1.projects.material-issues.external.return', [
            'project' => $this->project, 'externalIssue' => $issue,
        ]))->assertForbidden();
    }

    #[Test]
    public function thePeoplePickerSearchesUsersForWhoMayCreateIssues(): void
    {
        $this->member(canWrite: true);
        User::factory()->create(['first_name' => 'Greta', 'last_name' => 'Lichtwald']);
        // Deaktivierte Accounts bietet die Auswahl nicht an
        User::factory()->create(['first_name' => 'Gero', 'last_name' => 'Lichtaus', 'deactivated_at' => now()]);

        $this->getJson(route('app.v1.projects.material-issues.people', [$this->project, 'q' => 'licht']))
            ->assertOk()
            ->assertJsonCount(1, 'users')
            ->assertJsonPath('users.0.name', 'Greta Lichtwald')
            ->assertJsonPath('has_more', false);

        $this->getJson(route('app.v1.projects.material-issues.people', [$this->project, 'q' => ['licht']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }

    private function member(bool $canWrite): User
    {
        $user = User::factory()->create();
        $this->project->users()->attach($user->id, ['can_write' => $canWrite]);
        Passport::actingAs($user, ['app']);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function materialComponent(): array
    {
        $components = $this->getJson(route('app.v1.projects.tab', [$this->project, $this->tab]))
            ->assertOk()
            ->json('components');
        $component = collect($components)->firstWhere('type', 'material-issues');
        $this->assertIsArray($component);

        return $component;
    }
}
