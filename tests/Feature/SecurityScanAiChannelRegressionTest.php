<?php

namespace Tests\Feature;

use App\Events\MessageRead;
use App\Events\NewChatMessage;
use App\Events\UserStatusUpdated;
use Artwork\Modules\AiAssistant\Models\AiExport;
use Artwork\Modules\AiAssistant\Settings\AiAssistantSettings;
use Artwork\Modules\AiAssistant\Support\AiScopes;
use Artwork\Modules\Chat\Events\ChatMemberLeft;
use Artwork\Modules\Chat\Models\Chat;
use Artwork\Modules\Chat\Models\ChatMessage;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventoryPropertyValue;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\Inventory\Models\InventoryTag;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\ClientRepository;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\GrantsAiAccess;
use Tests\TestCase;

/**
 * Sicherheits-Scan 02.12.2026, Runde B5: KI-Schnittstelle, Modul-Schalter, Broadcast-Kanäle, Chat und
 * Inventar-Validierung.
 */
final class SecurityScanAiChannelRegressionTest extends TestCase
{
    use GrantsAiAccess;

    private string $diskRoot;

    protected function setUp(): void
    {
        parent::setUp();

        app(ClientRepository::class)
            ->createPersonalAccessGrantClient('PAT client', config('auth.guards.api.provider'));
        $this->enableAiAssistant();

        $this->diskRoot = storage_path('framework/testing/disks/security-scan-b5-' . uniqid());
        Storage::set('local', Storage::build(['driver' => 'local', 'root' => $this->diskRoot]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->diskRoot);

        parent::tearDown();
    }

    private function actingAsAiToken(User $user): User
    {
        $this->app['auth']->forgetGuards();
        $token = $this->grantAiAccess($user)->createToken('ai-session-test', [AiScopes::READ]);
        $this->withHeader('Authorization', 'Bearer ' . $token->accessToken);

        return $user;
    }

    private function setModule(string $module, bool $visible): void
    {
        $settings = app(ModuleSettings::class);
        $settings->{$module} = $visible;
        $settings->save();
    }

    private function grant(User $user, string ...$permissions): User
    {
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        return $user->fresh();
    }

    // ---------------------------------------------------------------- F2: Zeitraum aus dem JSON-Body

    #[Test]
    public function a_period_in_the_json_body_of_a_get_request_is_capped_too(): void
    {
        $this->actingAsAiToken(User::factory()->create());
        $tooLong = ['from' => '1900-01-01', 'to' => '2200-12-31'];

        $this->json('GET', '/api/v1/ai/rooms/free-slots', $tooLong)->assertStatus(422)->assertJsonValidationErrors('to');
        $this->json('GET', '/api/v1/ai/rooms/occupancy', $tooLong)->assertStatus(422)->assertJsonValidationErrors('to');
        $this->json('GET', '/api/v1/ai/events', $tooLong)->assertStatus(422);
        $this->json('GET', '/api/v1/ai/projects', $tooLong)->assertStatus(422)->assertJsonValidationErrors('to');

        // Kurzer Zeitraum in der Query, langer im Body: geprüft wird, was der Controller liest
        $this->json('GET', '/api/v1/ai/rooms/free-slots?from=2026-09-16&to=2026-09-16', $tooLong)
            ->assertStatus(422);
    }

    #[Test]
    public function a_short_period_in_the_json_body_still_works(): void
    {
        $this->actingAsAiToken(User::factory()->create());
        $period = ['from' => '2026-09-16', 'to' => '2026-09-18'];

        $this->json('GET', '/api/v1/ai/rooms/free-slots', $period)->assertOk();
        $this->json('GET', '/api/v1/ai/rooms/occupancy', $period)->assertOk();
        $this->json('GET', '/api/v1/ai/projects', $period)->assertOk();
    }

    #[Test]
    public function the_room_availability_window_from_the_json_body_is_capped(): void
    {
        $this->actingAsAiToken(User::factory()->create());

        $this->json('GET', '/api/v1/ai/rooms/available', [
            'from' => '2026-09-16T00:00:00+02:00',
            'to' => '2200-09-16T00:00:00+02:00',
        ])->assertStatus(422)->assertJsonValidationErrors('to');

        $this->json('GET', '/api/v1/ai/rooms/available', [
            'from' => '2026-09-16T10:00:00+02:00',
            'to' => '2026-09-16T12:00:00+02:00',
        ])->assertOk();
    }

    // ---------------------------------------------------------------- F45: Kontingente der KI-Exporte

    /**
     * @return array<string, mixed>
     */
    private function exportPayload(string $title = 'Liste'): array
    {
        return [
            'title' => $title,
            'columns' => ['Projekt', 'Wert'],
            'rows' => [['Möwe', '1'], ['Ten Ways', '2']],
            'format' => 'csv',
        ];
    }

    #[Test]
    public function the_oldest_exports_of_a_person_drop_out_above_the_per_user_limit(): void
    {
        config(['ai.export_max_per_user' => 2]);
        $user = $this->actingAsAiToken(User::factory()->create());

        $first = $this->postJson('/api/v1/ai/exports', $this->exportPayload('Erste'))->assertCreated()->json('id');
        $this->travel(1)->seconds();
        $this->postJson('/api/v1/ai/exports', $this->exportPayload('Zweite'))->assertCreated();
        $firstPath = AiExport::query()->findOrFail($first)->storagePath();
        Storage::disk('local')->assertExists($firstPath);
        $this->travel(1)->seconds();
        $third = $this->postJson('/api/v1/ai/exports', $this->exportPayload('Dritte'))->assertCreated()->json('id');

        $remaining = AiExport::query()->where('user_id', $user->id)->pluck('title')->sort()->values()->all();
        $this->assertSame(['Dritte', 'Zweite'], $remaining);
        Storage::disk('local')->assertMissing($firstPath);
        $this->assertGreaterThan(0, AiExport::query()->findOrFail($third)->size_bytes);
    }

    #[Test]
    public function a_full_export_store_refuses_new_exports(): void
    {
        config(['ai.export_max_bytes_total' => 1000]);
        $user = $this->actingAsAiToken(User::factory()->create());
        AiExport::query()->create([
            'user_id' => User::factory()->create()->id,
            'file' => 'bestand.csv',
            'title' => 'Bestand',
            'row_count' => 1,
            'size_bytes' => 1000,
            'expires_at' => now()->addDay(),
        ]);

        $this->postJson('/api/v1/ai/exports', $this->exportPayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('rows');

        $this->assertSame(0, AiExport::query()->where('user_id', $user->id)->count());
    }

    #[Test]
    public function exports_are_throttled_per_person_and_not_per_token(): void
    {
        $user = User::factory()->create();
        $this->actingAsAiToken($user);

        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/v1/ai/exports', $this->exportPayload())->assertCreated();
        }

        // Ein frisch ausgestelltes Token setzt das Limit nicht zurück
        $this->actingAsAiToken($user);
        $this->postJson('/api/v1/ai/exports', $this->exportPayload())->assertStatus(429);
    }

    // ---------------------------------------------------------------- F53: Chat-Senden

    #[Test]
    public function sending_a_chat_message_does_not_return_the_whole_history_and_is_throttled(): void
    {
        $sender = User::factory()->create();
        $chat = Chat::create(['name' => 'Gruppe', 'is_group' => true, 'created_by' => $sender->id]);
        $chat->users()->attach([$sender->id, User::factory()->create()->id]);
        $this->actingAs($sender);

        foreach (['Eins', 'Zwei'] as $text) {
            $this->postJson(route('chat-system.send-message', $chat), ['message' => $text])->assertOk();
        }

        $response = $this->postJson(route('chat-system.send-message', $chat), ['message' => 'Drei'])
            ->assertOk()
            ->assertJsonPath('message.message', 'Drei')
            ->assertJsonPath('chat.id', $chat->id)
            ->assertJsonMissingPath('chat.messages');
        $this->assertNotNull($response->json('chat.last_message'));

        $middleware = Route::getRoutes()->getByName('chat-system.send-message')->gatherMiddleware();
        $this->assertContains('throttle:60,1', $middleware);
    }

    // ---------------------------------------------------------------- F54/F98: ID-Listen im Inventar

    #[Test]
    public function the_stock_batch_bounds_its_id_list_and_checks_existence_in_one_query(): void
    {
        $this->actingAs(User::factory()->create());
        $route = route('inventory.articles.available-stock.batch');
        $dates = ['start_date' => '2026-11-10', 'end_date' => '2026-11-10'];

        $this->postJson($route, ['article_ids' => range(1, 2001), ...$dates])
            ->assertStatus(422)
            ->assertJsonValidationErrors('article_ids');

        DB::enableQueryLog();
        $this->postJson($route, ['article_ids' => range(900000001, 900001500), ...$dates])
            ->assertStatus(422)
            ->assertJsonValidationErrors('article_ids');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThan(20, $queries, 'Existenzprüfung darf nicht je ID eine Abfrage stellen');

        $article = InventoryArticle::factory()->create(['quantity' => 3]);
        $this->postJson($route, ['article_ids' => [$article->id, $article->id], ...$dates])
            ->assertStatus(422)
            ->assertJsonValidationErrors('article_ids');

        $this->postJson($route, ['article_ids' => [$article->id], ...$dates])
            ->assertOk()
            ->assertJsonStructure(['data' => [$article->id]]);
    }

    #[Test]
    public function bulk_tagging_bounds_its_tag_list_and_checks_existence_in_one_query(): void
    {
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);
        $category = InventoryCategory::factory()->create();
        $article = InventoryArticle::factory()->create([
            'inventory_category_id' => $category->id,
            'inventory_sub_category_id' => InventorySubCategory::factory()->create([
                'inventory_category_id' => $category->id,
            ])->id,
        ]);
        $route = route('inventory-management.articles.bulk-update');

        $this->postJson($route, ['ids' => [$article->id], 'action' => 'add_tags', 'tag_ids' => range(1, 2001)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('tag_ids');

        DB::enableQueryLog();
        $this->postJson($route, [
            'ids' => [$article->id],
            'action' => 'add_tags',
            'tag_ids' => range(900000001, 900001500),
        ])->assertStatus(422)->assertJsonValidationErrors('tag_ids');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThan(30, $queries, 'Existenzprüfung darf nicht je ID eine Abfrage stellen');

        $tag = InventoryTag::factory()->create(['color' => '#000000', 'has_restricted_permissions' => false]);
        $this->postJson($route, ['ids' => [$article->id], 'action' => 'add_tags', 'tag_ids' => [$tag->id]])
            ->assertOk();
        $this->assertSame([$tag->id], $article->tags()->pluck('inventory_tags.id')->all());
    }

    // ---------------------------------------------------------------- F67/F70: prozent-kodierte Pfade

    #[Test]
    public function percent_encoded_ai_paths_do_not_bypass_a_disabled_module(): void
    {
        $this->setModule('contracts', false);
        $this->actingAsAiToken($this->grant(User::factory()->create(), PermissionEnum::CONTRACT_SEE_DOWNLOAD->value));

        $this->getJson('/api/v1/ai/%63ontracts')->assertForbidden();
        $this->getJson('/api/v1/ai/contracts')->assertForbidden();

        $this->setModule('contracts', true);
        $this->getJson('/api/v1/ai/%63ontracts')->assertOk();
    }

    #[Test]
    public function percent_encoded_web_paths_do_not_bypass_a_disabled_module(): void
    {
        $this->actingAsUserWith([PermissionEnum::INVENTORY_VIEW->value]);

        $this->setModule('inventory', false);
        // Ein abgeschaltetes Modul antwortet mit 403 und nennt das Modul (vorher 401 ohne Begründung).
        $this->getJson('/%69nventory/articles')
            ->assertForbidden()
            ->assertJsonPath('denial.reason', 'module');
        $this->getJson('/inventory/articles')
            ->assertForbidden()
            ->assertJsonPath('denial.reason', 'module');

        $this->setModule('inventory', true);
        $this->assertNotSame('module', $this->getJson('/%69nventory/articles')->json('denial.reason'));
    }

    // ---------------------------------------------------------------- F81: Datei einer Artikeleigenschaft löschen

    private function fileOf(InventoryArticle $article, string $path): void
    {
        Storage::disk('local')->put($path, 'inhalt');
        InventoryPropertyValue::query()->create([
            'inventory_propertyable_type' => InventoryArticle::class,
            'inventory_propertyable_id' => $article->id,
            'inventory_article_property_id' => InventoryArticleProperties::factory()->create(['type' => 'file'])->id,
            'value' => $path,
        ]);
    }

    #[Test]
    public function a_property_file_of_a_tag_protected_article_cannot_be_deleted(): void
    {
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);
        $article = InventoryArticle::factory()->create();
        $article->tags()->attach(
            InventoryTag::factory()->create(['color' => '#000000', 'has_restricted_permissions' => true])->id
        );
        $path = 'uploads/inventory-properties/aaa/geschuetzt.pdf';
        $this->fileOf($article, $path);
        $route = route('inventory-management.articles.property-file.delete');

        $this->deleteJson($route, ['path' => $path, 'article_id' => $article->id])->assertForbidden();
        $this->deleteJson($route, ['path' => $path])->assertOk()->assertJson(['deleted' => false]);
        $this->deleteJson($route, ['path' => $path, 'article_id' => InventoryArticle::factory()->create()->id])
            ->assertOk()
            ->assertJson(['deleted' => false]);

        Storage::disk('local')->assertExists($path);
    }

    #[Test]
    public function the_property_file_of_the_edited_article_is_deleted_unless_another_article_uses_it(): void
    {
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);
        $article = InventoryArticle::factory()->create();
        $route = route('inventory-management.articles.property-file.delete');

        $ownPath = 'uploads/inventory-properties/bbb/eigen.pdf';
        $this->fileOf($article, $ownPath);
        $this->deleteJson($route, ['path' => $ownPath, 'article_id' => $article->id])
            ->assertOk()
            ->assertJson(['deleted' => true]);
        Storage::disk('local')->assertMissing($ownPath);

        $sharedPath = 'uploads/inventory-properties/ccc/geteilt.pdf';
        $this->fileOf($article, $sharedPath);
        $copy = InventoryArticle::factory()->create();
        $this->fileOf($copy, $sharedPath);
        $this->deleteJson($route, ['path' => $sharedPath, 'article_id' => $article->id])
            ->assertOk()
            ->assertJson(['deleted' => false]);
        Storage::disk('local')->assertExists($sharedPath);
    }

    // ---------------------------------------------------------------- F95: Inventar-Katalog über /api

    #[Test]
    public function the_inventory_catalog_api_follows_the_inventory_module_switch(): void
    {
        $this->actingAs(User::factory()->create());

        $this->setModule('inventory', false);
        $this->getJson(route('inventory.categories.get-all'))->assertForbidden();
        $this->postJson(route('inventory.articles.search'), ['article_search' => 'Kabel'])->assertForbidden();

        $this->setModule('inventory', true);
        $this->getJson(route('inventory.categories.get-all'))->assertOk();

        $this->setModule('inventory', false);
        $this->actingAsAdmin();
        $this->getJson(route('inventory.categories.get-all'))->assertOk();
    }

    // ---------------------------------------------------------------- F96/F97: Chat-Ereignisse nur an aktuelle Mitglieder

    /**
     * @param list<PrivateChannel> $channels
     * @return list<string>
     */
    private function channelNames(array $channels): array
    {
        $names = array_map(static fn (PrivateChannel $channel): string => (string) $channel, $channels);
        sort($names);

        return $names;
    }

    #[Test]
    public function after_leaving_a_group_chat_no_further_chat_events_reach_the_person(): void
    {
        $creator = User::factory()->create();
        $leaver = User::factory()->create();
        $stays = User::factory()->create();
        $chat = Chat::create(['name' => 'Gruppe', 'is_group' => true, 'created_by' => $creator->id]);
        $chat->users()->attach([$creator->id, $leaver->id, $stays->id]);

        $message = ChatMessage::query()->create(['chat_id' => $chat->id, 'sender_id' => $creator->id, 'message' => 'x']);
        $this->assertContains("private-user.{$leaver->id}", $this->channelNames((new NewChatMessage($message))->broadcastOn()));

        $this->actingAs($leaver)->postJson(route('chat-system.leave-chat', $chat))->assertOk();

        $expected = $this->channelNames([
            new PrivateChannel('user.' . $creator->id),
            new PrivateChannel('user.' . $stays->id),
        ]);
        $this->assertSame($expected, $this->channelNames((new NewChatMessage($message))->broadcastOn()));
        $this->assertSame($expected, $this->channelNames((new MessageRead($message, $stays->id, now()))->broadcastOn()));
        // Die austretende Person bekommt nur die eigene Austrittsmeldung (andere Tabs schließen den Chat)
        $this->assertContains(
            "private-user.{$leaver->id}",
            $this->channelNames((new ChatMemberLeft($chat->id, $leaver->id))->broadcastOn())
        );
        $this->assertSame($chat->id, (new MessageRead($message, $stays->id, now()))->broadcastWith()['chat_id']);
    }

    #[Test]
    public function deactivated_members_get_no_further_chat_messages_or_status_updates(): void
    {
        $sender = User::factory()->create();
        $deactivated = User::factory()->create(['deactivated_at' => now()]);
        $chat = Chat::create(['name' => 'Gruppe', 'is_group' => true, 'created_by' => $sender->id]);
        $chat->users()->attach([$sender->id, $deactivated->id]);
        $message = ChatMessage::query()->create(['chat_id' => $chat->id, 'sender_id' => $sender->id, 'message' => 'x']);

        $this->assertSame(["private-user.{$sender->id}"], $this->channelNames((new NewChatMessage($message))->broadcastOn()));
        $this->assertSame(
            ['private-users.status'],
            $this->channelNames((new UserStatusUpdated($sender->id, 'online'))->broadcastOn())
        );
    }

    #[Test]
    public function status_updates_reach_chat_partners_on_their_personal_channel_only(): void
    {
        $person = User::factory()->create();
        $partner = User::factory()->create();
        $stranger = User::factory()->create();
        $chat = Chat::create(['name' => '', 'is_group' => false, 'created_by' => $person->id]);
        $chat->users()->attach([$person->id, $partner->id]);

        $channels = $this->channelNames((new UserStatusUpdated($person->id, 'online'))->broadcastOn());

        $this->assertSame(['private-user.' . $partner->id, 'private-users.status'], $channels);
        $this->assertNotContains('private-user.' . $stranger->id, $channels);
        $this->assertNotContains('private-user.' . $person->id, $channels);
    }
}
