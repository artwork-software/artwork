<?php

namespace Tests\Feature;

use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryIdentifier;
use Artwork\Modules\Inventory\Models\InventoryShopRequest;
use Artwork\Modules\Inventory\Models\InventoryTag;
use Artwork\Modules\Inventory\Notifications\InventoryShopRequestReceivedNotification;
use Artwork\Modules\Inventory\Services\InventoryShopCatalogService;
use Artwork\Modules\Inventory\Services\InventoryShopRequestService;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\ModuleSettings\Models\ModuleSettings;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;

/**
 * Regressionstests zu den Funden F28, F50, F80 und F89 des Sicherheits-Scans vom 02.12.2026 (Fundus).
 */
final class SecurityScanFundusRegressionTest extends FeatureTestCase
{
    private InventoryArticle $costume;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 10:00:00');

        $moduleSettings = app(ModuleSettings::class);
        $moduleSettings->inventory = true;
        $moduleSettings->save();

        $settings = app(InventoryLendingSettings::class);
        $settings->shop_enabled = true;
        $settings->pricing_enabled = false;
        $settings->identifier_types_enabled = ['data_matrix'];
        $settings->save();

        $category = InventoryCategory::factory()->create(['name' => 'Kostüme', 'show_in_shop' => true]);
        $this->costume = InventoryArticle::factory()->create([
            'name' => 'Gehrock',
            'quantity' => 2,
            'inventory_category_id' => $category->id,
            'is_detailed_quantity' => false,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------ F28: Tagesgrenze des Shops

    #[Test]
    public function aFloodFromFewSendersDoesNotLockOutNewCustomers(): void
    {
        $this->requestsSentToday(InventoryShopRequestService::DAILY_LIMIT);

        // wer heute noch nicht angefragt hat, kommt trotz erreichter Notbremse durch
        $this->sendRequest('198.51.100.7', ['email' => ''])->assertRedirect(route('shop.requests.sent'));
        $this->assertSame(InventoryShopRequestService::DAILY_LIMIT + 1, InventoryShopRequest::query()->count());

        // derselbe Absender ein zweites Mal: jetzt greift die Notbremse
        $this->sendRequest('198.51.100.7', ['email' => ''])->assertSessionHasErrors('items');
        $this->assertSame(InventoryShopRequestService::DAILY_LIMIT + 1, InventoryShopRequest::query()->count());
    }

    #[Test]
    public function oneSenderIsLimitedPerDayWithoutBlockingOthers(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);

        for ($attempt = 1; $attempt <= InventoryShopRequestService::DAILY_LIMIT_PER_IP; $attempt++) {
            $this->sendRequest('198.51.100.8', ['email' => ''])->assertRedirect(route('shop.requests.sent'));
        }

        $this->sendRequest('198.51.100.8', ['email' => ''])->assertSessionHasErrors('items');
        $this->sendRequest('198.51.100.9', ['email' => ''])->assertRedirect(route('shop.requests.sent'));
        $this->assertSame(InventoryShopRequestService::DAILY_LIMIT_PER_IP + 1, InventoryShopRequest::query()->count());
    }

    #[Test]
    public function theHardLimitStopsEveryone(): void
    {
        $this->requestsSentToday(InventoryShopRequestService::DAILY_HARD_LIMIT);

        $this->sendRequest('198.51.100.10', ['email' => ''])->assertSessionHasErrors('items');
        $this->assertSame(InventoryShopRequestService::DAILY_HARD_LIMIT, InventoryShopRequest::query()->count());
    }

    #[Test]
    public function strangersCannotLockSomeoneElsesAddress(): void
    {
        for ($attempt = 1; $attempt <= InventoryShopRequestService::DAILY_LIMIT_PER_EMAIL; $attempt++) {
            $this->sendRequest('203.0.113.50')->assertRedirect(route('shop.requests.sent'));
        }
        $this->sendRequest('203.0.113.50')->assertSessionHasErrors('items');

        // die Person selbst fragt von ihrem eigenen Anschluss aus weiter an
        $this->sendRequest('198.51.100.11')->assertRedirect(route('shop.requests.sent'));
        $this->assertSame(
            InventoryShopRequestService::DAILY_LIMIT_PER_EMAIL + 1,
            InventoryShopRequest::query()->count()
        );
    }

    // ------------------------------------------------ F89: Eingangsbestätigungen

    #[Test]
    public function aRegularRequestStillGetsItsConfirmation(): void
    {
        $this->sendRequest('198.51.100.12')->assertRedirect(route('shop.requests.sent'));

        Notification::assertSentOnDemandTimes(InventoryShopRequestReceivedNotification::class, 1);
        $this->get(route('shop.requests.sent'))->assertInertia(fn ($page) => $page->where('sent.has_email', true));
    }

    #[Test]
    public function variantsOfOneMailboxShareTheConfirmationLimit(): void
    {
        $addresses = ['victim+1@gmail.com', 'v.ictim+2@gmail.com', 'Victim@googlemail.com', 'victim+4@gmail.com'];

        foreach ($addresses as $index => $address) {
            $this->sendRequest('198.51.100.' . (20 + $index), ['email' => $address])
                ->assertRedirect(route('shop.requests.sent'));
        }

        // alle Anfragen sind angekommen, das Postfach bekommt aber nur die erlaubte Zahl an Mails
        $this->assertSame(4, InventoryShopRequest::query()->count());
        Notification::assertSentOnDemandTimes(
            InventoryShopRequestReceivedNotification::class,
            InventoryShopRequestService::DAILY_RECEIPTS_PER_EMAIL
        );
        // die Bestätigungsseite verspricht dann keine Mail
        $this->get(route('shop.requests.sent'))->assertInertia(fn ($page) => $page->where('sent.has_email', false));
    }

    #[Test]
    public function oneSenderTriggersOnlyAFewConfirmationsPerDay(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);

        for ($attempt = 1; $attempt <= InventoryShopRequestService::DAILY_RECEIPTS_PER_IP + 1; $attempt++) {
            $this->sendRequest('198.51.100.40', ['email' => "person{$attempt}@example.test"])
                ->assertRedirect(route('shop.requests.sent'));
        }

        $this->assertSame(
            InventoryShopRequestService::DAILY_RECEIPTS_PER_IP + 1,
            InventoryShopRequest::query()->count()
        );
        Notification::assertSentOnDemandTimes(
            InventoryShopRequestReceivedNotification::class,
            InventoryShopRequestService::DAILY_RECEIPTS_PER_IP
        );
    }

    #[Test]
    public function theConfirmationContainsNoTextFromTheForm(): void
    {
        $this->sendRequest('198.51.100.41', ['name' => 'Billige Uhren beim Uhrenkoenig kaufen'])
            ->assertRedirect(route('shop.requests.sent'));

        Notification::assertSentOnDemand(
            InventoryShopRequestReceivedNotification::class,
            function (InventoryShopRequestReceivedNotification $notification): bool {
                $html = (string) $notification->toMail(new AnonymousNotifiable())->render();

                return !str_contains($html, 'Uhrenkoenig') && str_contains($html, 'Gehrock');
            }
        );
    }

    #[Test]
    public function addressesAreNormalizedForCounting(): void
    {
        $normalize = static fn (string $email): string => InventoryShopRequestService::normalizedEmail($email);

        $this->assertSame('victim@gmail.com', $normalize(' V.ic.tim+abc@GoogleMail.com '));
        // Punkte zählen nur bei Gmail nicht, anderswo bleiben sie Teil der Adresse
        $this->assertSame('mara.lind@example.test', $normalize('Mara.Lind+shop@example.test'));
    }

    // ------------------------------------------------ F50: Verfügbarkeits-Cache

    #[Test]
    public function arbitraryPeriodsDoNotCreateNewCacheEntries(): void
    {
        $writtenKeys = [];
        Event::listen(KeyWritten::class, static function (KeyWritten $event) use (&$writtenKeys): void {
            $writtenKeys[] = $event->key;
        });
        $catalog = app(InventoryShopCatalogService::class);

        for ($day = 1; $day <= 15; $day++) {
            $start = Carbon::parse('2026-12-01')->addDays($day)->toDateString();
            $this->assertContains($this->costume->id, $catalog->availableArticleIds($start, $start));
        }

        $availabilityKeys = array_values(array_unique(array_filter(
            $writtenKeys,
            static fn (string $key): bool => str_starts_with($key, 'inventory_shop_available')
        )));
        $this->assertSame(['inventory_shop_available'], $availabilityKeys);
        $this->assertLessThanOrEqual(12, count(Cache::get('inventory_shop_available')['periods']));
    }

    #[Test]
    public function theAvailableFilterStillWorksAndFollowsNewIssues(): void
    {
        $catalog = app(InventoryShopCatalogService::class);
        $this->assertContains($this->costume->id, $catalog->availableArticleIds('2026-12-10', '2026-12-12'));

        $issue = \Artwork\Modules\ExternalIssue\Models\ExternalIssue::factory()->create([
            'issue_date' => '2026-12-10',
            'return_date' => '2026-12-12',
        ]);
        $issue->articles()->attach($this->costume->id, ['quantity' => 2]);

        $this->assertNotContains($this->costume->id, $catalog->availableArticleIds('2026-12-10', '2026-12-12'));
        $this->assertContains($this->costume->id, $catalog->availableArticleIds('2026-12-14', '2026-12-16'));
    }

    // ------------------------------------------------ F80: Kennungen und eingeschränkte Tags

    #[Test]
    public function codesOfTagProtectedArticlesCannotBeChangedWithoutTagAccess(): void
    {
        [$article] = $this->protectedArticle();
        $piece = InventoryDetailedQuantityArticle::query()->create([
            'inventory_article_id' => $article->id,
            'name' => 'Stück 1',
            'quantity' => 1,
            'external_id' => 'ext-' . uniqid(),
            'inventory_number' => 'INV-' . uniqid(),
        ]);
        $existing = InventoryIdentifier::factory()->forOwner($article)->adopted('GESCHUETZT-1')->create();
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);

        $this->postJson(route('inventory.identifiers.store'), [
            'owner_type' => 'article',
            'owner_id' => $article->id,
            'type' => 'data_matrix',
            'value' => 'FREMD-1',
        ])->assertForbidden();
        $this->postJson(route('inventory.identifiers.store'), [
            'owner_type' => 'detailed_article',
            'owner_id' => $piece->id,
            'type' => 'data_matrix',
        ])->assertForbidden();
        $this->deleteJson(route('inventory.identifiers.destroy', $existing))->assertForbidden();
        $this->postJson(route('inventory.identifiers.labels'), ['article_ids' => [$article->id]])->assertForbidden();

        $this->assertSame(1, InventoryIdentifier::query()->count());
        $this->assertModelExists($existing);
    }

    #[Test]
    public function usersWithTagAccessKeepManagingCodes(): void
    {
        [$article, $tag] = $this->protectedArticle();
        $existing = InventoryIdentifier::factory()->forOwner($article)->adopted('GESCHUETZT-2')->create();
        $user = $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);
        $tag->allowedUsers()->attach($user->id);

        $this->postJson(route('inventory.identifiers.store'), [
            'owner_type' => 'article',
            'owner_id' => $article->id,
            'type' => 'data_matrix',
            'value' => 'EIGEN-1',
        ])->assertCreated();
        $this->deleteJson(route('inventory.identifiers.destroy', $existing))->assertNoContent();
        $this->assertModelMissing($existing);

        // Artikel ohne eingeschränkte Tags bleiben für alle mit Bearbeiten-Recht offen
        $free = InventoryArticle::factory()->create(['is_detailed_quantity' => false]);
        $this->actingAsUserWith(PermissionEnum::INVENTORY_CREATE_EDIT->value);
        $this->postJson(route('inventory.identifiers.store'), [
            'owner_type' => 'article',
            'owner_id' => $free->id,
            'type' => 'data_matrix',
        ])->assertCreated();
    }

    /**
     * @return array{0: InventoryArticle, 1: InventoryTag}
     */
    private function protectedArticle(): array
    {
        $article = InventoryArticle::factory()->create(['is_detailed_quantity' => true]);
        $tag = InventoryTag::query()->create(['name' => 'Geschützt', 'has_restricted_permissions' => true]);
        $article->tags()->attach($tag->id);

        return [$article, $tag];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function sendRequest(string $ip, array $overrides = []): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('shop.requests.store'), array_merge([
            'name' => 'Mara Lind',
            'email' => 'mara@example.test',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'items' => [['id' => $this->costume->id, 'quantity' => 1]],
        ], $overrides));
    }

    private function requestsSentToday(int $count): void
    {
        $rows = InventoryShopRequest::factory()->count($count)->make()
            ->map(static fn (InventoryShopRequest $request): array => array_merge($request->getAttributes(), [
                'created_at' => now(),
                'updated_at' => now(),
            ]))
            ->all();

        foreach (array_chunk($rows, 250) as $chunk) {
            InventoryShopRequest::query()->insert($chunk);
        }
    }
}
