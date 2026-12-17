<?php

namespace Tests\Feature\Projects;

use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Models\Component;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectComponentValue;
use Artwork\Modules\Project\Support\ComponentTextLimit;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\FeatureTestCase;

/**
 * Zeichenbegrenzung von Text-Komponenten: einstellbar je Komponente (`data.max_length`),
 * beim Speichern des Projektwerts auf dem Server erzwungen.
 */
final class ProjectComponentTextLimitTest extends FeatureTestCase
{
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsAdmin();
        $this->project = Project::factory()->create();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function textTypes(): array
    {
        return [
            'text field' => ['TextField'],
            'text area' => ['TextArea'],
        ];
    }

    #[Test]
    #[DataProvider('textTypes')]
    public function a_text_up_to_the_limit_is_saved(string $type): void
    {
        $component = $this->makeComponent($type, ['max_length' => 10]);

        $this->patchValue($component, '1234567890')->assertOk();

        $this->assertSame('1234567890', $this->storedText($component));
    }

    #[Test]
    #[DataProvider('textTypes')]
    public function a_text_above_the_limit_is_rejected(string $type): void
    {
        $component = $this->makeComponent($type, ['max_length' => 10]);
        $this->patchValue($component, 'kurz')->assertOk();

        $this->patchValue($component, '12345678901')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data.text']);

        $this->assertSame('kurz', $this->storedText($component));
    }

    #[Test]
    public function without_a_limit_long_texts_are_saved_as_before(): void
    {
        $text = str_repeat('a', 5000);

        foreach ([[], ['max_length' => null], ['max_length' => ''], ['max_length' => 0]] as $data) {
            $component = $this->makeComponent('TextArea', $data);
            $this->patchValue($component, $text)->assertOk();
            $this->assertSame($text, $this->storedText($component));
        }
    }

    #[Test]
    public function umlauts_emojis_and_line_breaks_count_as_one_character_each(): void
    {
        $component = $this->makeComponent('TextArea', ['max_length' => 5]);

        $this->patchValue($component, "äö\r\n🎭ß")->assertOk();
        $this->patchValue($component, "äö\n🎭ßx")->assertUnprocessable();
    }

    #[Test]
    public function the_limit_does_not_apply_to_other_component_types(): void
    {
        $link = $this->makeComponent('Link', ['max_length' => 5]);

        $this->patchValue($link, 'https://example.org/langer-pfad')->assertOk();
        $this->assertNull(ComponentTextLimit::of('Link', ['max_length' => 5]));
    }

    #[Test]
    public function the_limit_is_offered_as_a_setting_of_text_components_only(): void
    {
        $fields = collect(ProjectTabComponentEnum::getValues())->keyBy('name')
            ->map(fn (array $type) => $type['availableFields'] ?? []);

        $this->assertArrayHasKey('max_length', $fields['TextField']);
        $this->assertArrayHasKey('max_length', $fields['TextArea']);
        $this->assertArrayNotHasKey('max_length', $fields['Link']);
        $this->assertArrayNotHasKey('max_length', $fields['Checkbox']);
    }

    #[Test]
    public function the_limit_can_be_set_and_removed_in_the_component_settings(): void
    {
        $this->post(route('component.store'), [
            'name' => 'Intro',
            'type' => 'TextArea',
            'data' => ['label' => 'Intro', 'text' => '', 'placeholder' => '', 'max_length' => 135],
        ])->assertOk();

        $component = Component::query()->where('name', 'Intro')->firstOrFail();
        $this->assertSame(135, ComponentTextLimit::of($component->type, $component->data));

        $this->patch(route('component.update', $component), [
            'name' => 'Intro',
            'data' => ['label' => 'Intro', 'text' => '', 'placeholder' => '', 'max_length' => null],
        ])->assertOk();

        $component->refresh();
        $this->assertNull(ComponentTextLimit::of($component->type, $component->data));
    }

    #[Test]
    public function an_invalid_limit_is_rejected_in_the_component_settings(): void
    {
        foreach ([0, -5, 'viele', 70000, 12.5] as $invalid) {
            $this->postJson(route('component.store'), [
                'name' => 'Intro',
                'type' => 'TextField',
                'data' => ['max_length' => $invalid],
            ])->assertUnprocessable()->assertJsonValidationErrors(['data.max_length']);
        }
    }

    #[Test]
    public function the_prefilled_text_must_fit_into_the_limit(): void
    {
        $this->postJson(route('component.store'), [
            'name' => 'Intro',
            'type' => 'TextField',
            'data' => ['text' => 'zu langer Standardtext', 'max_length' => 5],
        ])->assertUnprocessable()->assertJsonValidationErrors(['data.text']);

        $this->postJson(route('component.store'), [
            'name' => 'Intro',
            'type' => 'TextField',
            'data' => ['text' => 'kurz', 'max_length' => 5],
        ])->assertOk();
    }

    #[Test]
    public function bi_text_fields_take_the_limit_too(): void
    {
        $field = Component::query()->forceCreate([
            'name' => 'Notiz',
            'type' => 'TextField',
            'data' => [],
            'special' => false,
            'sidebar_enabled' => false,
            'is_bi_field' => true,
            'bi_order' => 1,
        ]);

        $this->patchJson(route('bi.settings.update', $field), [
            'name' => 'Notiz',
            'data' => ['max_length' => 'x'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['data.max_length']);

        $this->patch(route('bi.settings.update', $field), [
            'name' => 'Notiz',
            'data' => ['max_length' => 3],
        ])->assertRedirect();

        $this->patchValue($field->fresh(), 'abcd')->assertUnprocessable();
        $this->patchValue($field->fresh(), 'abc')->assertOk();
    }

    #[Test]
    public function a_text_that_was_longer_before_the_limit_stays_until_it_is_edited(): void
    {
        $component = $this->makeComponent('TextArea');
        $this->patchValue($component, 'ein langer bestehender Text')->assertOk();

        $component->update(['data' => ['max_length' => 10]]);

        $this->assertSame('ein langer bestehender Text', $this->storedText($component));
        $this->patchValue($component->fresh(), 'ein langer bestehender Text!')->assertUnprocessable();
        $this->patchValue($component->fresh(), 'gekürzt')->assertOk();
    }

    /**
     * @param array<string, mixed> $componentData
     */
    private function makeComponent(string $type, array $componentData = []): Component
    {
        return Component::create([
            'name' => $type,
            'type' => $type,
            'data' => $componentData,
            'permission_type' => 'allSeeAndEdit',
        ]);
    }

    private function patchValue(Component $component, string $text): TestResponse
    {
        return $this->patchJson(route('project.tab.component.update', [
            'project' => $this->project->id,
            'component' => $component->id,
        ]), ['data' => ['text' => $text]]);
    }

    private function storedText(Component $component): ?string
    {
        return ProjectComponentValue::query()
            ->where('project_id', $this->project->id)
            ->where('component_id', $component->id)
            ->first()
            ?->data['text'] ?? null;
    }
}
