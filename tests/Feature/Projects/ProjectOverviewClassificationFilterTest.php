<?php

namespace Tests\Feature\Projects;

use Artwork\Modules\Category\Models\Category;
use Artwork\Modules\Genre\Models\Genre;
use Artwork\Modules\Project\Enum\ProjectSortEnum;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Sector\Models\Sector;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Services\UserProjectManagementSettingService;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Projektübersicht: Filter nach Kategorie, Genre und Bereich. Jeder Filter steht für sich
 * (einer der gewählten Werte genügt), mehrere Filter grenzen gemeinsam ein.
 */
final class ProjectOverviewClassificationFilterTest extends FeatureTestCase
{
    private User $admin;

    private Project $dancePiece;

    private Project $danceWorkshop;

    private Project $concert;

    private Project $unclassified;

    private Category $performance;

    private Category $workshop;

    private Genre $dance;

    private Genre $music;

    private Sector $youth;

    protected function setUp(): void
    {
        parent::setUp();

        Project::query()->delete();

        $this->admin = $this->actingAsAdmin();
        $this->admin->update(['entities_per_page' => 25]);

        $this->performance = Category::factory()->create(['name' => 'Aufführung']);
        $this->workshop = Category::factory()->create(['name' => 'Workshop']);
        $this->dance = Genre::factory()->create(['name' => 'Tanz']);
        $this->music = Genre::factory()->create(['name' => 'Musik']);
        $this->youth = Sector::factory()->create(['name' => 'Jugend']);

        $this->dancePiece = Project::factory()->create(['name' => 'Tanzstück']);
        $this->dancePiece->categories()->attach($this->performance);
        $this->dancePiece->genres()->attach($this->dance);
        $this->dancePiece->sectors()->attach($this->youth);

        $this->danceWorkshop = Project::factory()->create(['name' => 'Tanzworkshop']);
        $this->danceWorkshop->categories()->attach($this->workshop);
        $this->danceWorkshop->genres()->attach($this->dance);

        $this->concert = Project::factory()->create(['name' => 'Konzert']);
        $this->concert->categories()->attach($this->performance);
        $this->concert->genres()->attach($this->music);

        $this->unclassified = Project::factory()->create(['name' => 'Ohne Zuordnung']);
    }

    #[Test]
    public function without_classification_filters_all_projects_are_listed(): void
    {
        $this->saveFilters([]);

        $this->assertListedProjects([$this->dancePiece, $this->danceWorkshop, $this->concert, $this->unclassified]);
    }

    #[Test]
    public function the_overview_can_be_filtered_by_category(): void
    {
        $this->saveFilters(['project_category_ids' => [$this->performance->id]]);

        $this->assertListedProjects([$this->dancePiece, $this->concert]);
    }

    #[Test]
    public function the_overview_can_be_filtered_by_genre(): void
    {
        $this->saveFilters(['project_genre_ids' => [$this->dance->id]]);

        $this->assertListedProjects([$this->dancePiece, $this->danceWorkshop]);
    }

    #[Test]
    public function the_overview_can_be_filtered_by_sector(): void
    {
        $this->saveFilters(['project_sector_ids' => [$this->youth->id]]);

        $this->assertListedProjects([$this->dancePiece]);
    }

    #[Test]
    public function several_values_of_one_filter_widen_the_result(): void
    {
        $this->saveFilters(['project_category_ids' => [$this->performance->id, $this->workshop->id]]);

        $this->assertListedProjects([$this->dancePiece, $this->danceWorkshop, $this->concert]);
    }

    #[Test]
    public function different_filters_narrow_the_result_together(): void
    {
        $this->saveFilters([
            'project_category_ids' => [$this->performance->id],
            'project_genre_ids' => [$this->dance->id],
        ]);

        $this->assertListedProjects([$this->dancePiece]);
    }

    #[Test]
    public function classification_filters_combine_with_the_existing_filters(): void
    {
        $this->concert->update(['is_group' => true]);

        $this->saveFilters([
            'project_category_ids' => [$this->performance->id],
            'project_filters' => ['showProjects' => 1],
        ]);

        $this->assertListedProjects([$this->dancePiece]);
    }

    #[Test]
    public function the_selection_is_stored_with_the_account_and_can_be_cleared(): void
    {
        $this->saveFilters(['project_genre_ids' => [$this->music->id]]);

        $settings = app(UserProjectManagementSettingService::class)
            ->getFromUser($this->admin)
            ->getAttribute('settings');
        $this->assertSame([$this->music->id], $settings['project_genre_ids']);
        $this->assertSame([], $settings['project_category_ids']);

        $this->saveFilters([]);

        $this->assertListedProjects([$this->dancePiece, $this->danceWorkshop, $this->concert, $this->unclassified]);
    }

    #[Test]
    public function unknown_ids_are_rejected(): void
    {
        $this->postJson(route('projects.filter'), ['project_genre_ids' => [999999]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['project_genre_ids.0']);
    }

    #[Test]
    public function the_neighbor_navigation_follows_the_classification_filters(): void
    {
        $this->saveFilters([
            'sort' => ProjectSortEnum::ALPHABETICALLY_ASCENDING->value,
            'project_genre_ids' => [$this->dance->id],
        ]);

        $this->getJson(route('projects.neighbors', ['project' => $this->dancePiece->id]))
            ->assertOk()
            ->assertExactJson(['previous' => null, 'next' => $this->danceWorkshop->id]);

        $this->getJson(route('projects.neighbors', ['project' => $this->concert->id]))
            ->assertOk()
            ->assertExactJson(['previous' => null, 'next' => null]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function saveFilters(array $payload): void
    {
        $this->post(route('projects.filter'), $payload)->assertSuccessful();
    }

    /**
     * @param array<int, Project> $expected
     */
    private function assertListedProjects(array $expected): void
    {
        $expectedIds = collect($expected)->pluck('id')->sort()->values()->all();

        $this->get(route('projects'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where(
                    'projects.data',
                    fn ($projects) => collect($projects)->pluck('id')->sort()->values()->all() === $expectedIds
                ));
    }
}
