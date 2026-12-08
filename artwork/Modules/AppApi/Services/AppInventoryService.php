<?php

namespace Artwork\Modules\AppApi\Services;

use Artwork\Modules\AppApi\Support\PublicFileUrl;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\AppApi\Enums\InventoryEditorPropertyType;
use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\InternalIssue\Models\InternalIssue;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryArticleImage;
use Artwork\Modules\Inventory\Models\InventoryArticleProperties;
use Artwork\Modules\Inventory\Models\InventoryArticleStatus;
use Artwork\Modules\Inventory\Models\InventoryCategory;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventorySubCategory;
use Artwork\Modules\Inventory\Models\InventoryTag;
use Artwork\Modules\Inventory\Services\InventoryArticleService;
use Artwork\Modules\Inventory\Services\InventoryTagPermissionService;
use Artwork\Modules\ModuleSettings\Services\ModuleSettingsService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Inventory for the crew on site: look an article up, see its stock per status, where it is and
 * whether it is free on a date. Viewing follows the web ("View inventory" while the module is on); the
 * list, search and availability are the web's own (InventoryArticleService, readyQuantity).
 */
class AppInventoryService
{
    /** File properties link to a web-only download; the app leaves them out. */
    private const HIDDEN_PROPERTY_TYPES = ['file', 'room'];

    public function __construct(
        private readonly InventoryArticleService $articleService,
        private readonly ModuleSettingsService $moduleSettingsService,
        private readonly InventoryTagPermissionService $tagPermissions,
    ) {
    }

    /** Mirrors the routes' module and permission gate, so the app never shows an Inventar that answers 403. */
    public function canViewInventory(User $user): bool
    {
        return $this->moduleSettingsService->isModuleOpenFor($user, 'inventory') && $user->can('view-inventory');
    }

    /**
     * The web's edit rule: "Create and edit inventory", and no restricted tag on the article the user
     * is not cleared for (InventoryArticleController::authorizeTagAccess; admins pass).
     */
    public function canEdit(User $user, InventoryArticle $article): bool
    {
        return $user->can(PermissionEnum::INVENTORY_CREATE_EDIT->value)
            && (
                $user->hasRole(RoleEnum::ARTWORK_ADMIN->value)
                || $this->tagPermissions->userCanEditArticle($user, $article)
            );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function categories(): array
    {
        return InventoryCategory::query()
            ->with(['subCategories' => fn ($query) => $query->orderBy('name')])
            ->orderBy('name')
            ->get()
            ->map(static fn (InventoryCategory $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'subcategories' => $category->subCategories
                    ->map(static fn (InventorySubCategory $sub): array => ['id' => $sub->id, 'name' => $sub->name])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * One page of the article list, in the web's order (category, subcategory, name), narrowed like the
     * web's filter (status, property filters, tags) and optionally to a room (article or unit kept there).
     *
     * @param list<array{property_id: int, operator: string, value: string|null}> $filters
     * @param list<int> $tagIds
     * @return array{articles: list<array<string, mixed>>, meta: array{current_page: int, last_page: int, total: int}}
     */
    public function articlePage(
        ?InventoryCategory $category,
        ?InventorySubCategory $subCategory,
        string $search,
        ?int $roomId,
        ?int $statusId,
        array $filters,
        array $tagIds,
        int $perPage,
    ): array {
        $page = $this->articleService->getArticleList(
            $category,
            $subCategory,
            $search,
            resolvedFilters: $filters,
            resolvedTagIds: $tagIds,
            statusId: $statusId,
            perPage: $perPage,
            roomId: $roomId,
        );
        /** @var Collection<int, InventoryArticle> $articles */
        $articles = collect($page->items());
        InventoryArticle::preloadPropertyLookups($articles);

        return [
            'articles' => $articles
                ->map(fn (InventoryArticle $article): array => $this->summary($article))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function article(InventoryArticle $article, User $user): array
    {
        $article->load([
            'properties',
            'images' => fn ($query) => $query->orderByDesc('is_main_image')->orderBy('order')->orderBy('id'),
            'statusValues',
            'detailedArticleQuantities' => fn ($query) => $query->orderBy('detail_number')->orderBy('id'),
            'detailedArticleQuantities.status',
            'detailedArticleQuantities.properties',
        ]);
        InventoryArticle::preloadPropertyLookupsDeep($article);

        return [
            ...$this->summary($article),
            'description' => $article->description ?: null,
            'images' => $article->images
                ->map(static fn (InventoryArticleImage $image): array => [
                    'id' => $image->id,
                    'url' => PublicFileUrl::for($image->image),
                    'thumbnail_url' => $image->thumbnail ? PublicFileUrl::for($image->thumbnail) : null,
                    'is_main' => $image->is_main_image,
                ])
                ->values()
                ->all(),
            'statuses' => $this->statuses($article),
            'properties' => $this->properties($article),
            'units' => $article->is_detailed_quantity
                ? $article->detailedArticleQuantities
                    ->map(fn (InventoryDetailedQuantityArticle $unit): array => $this->unit($unit))
                    ->values()
                    ->all()
                : [],
            'can_edit' => $this->canEdit($user, $article),
        ];
    }

    /**
     * The article as the web editor's form holds it — raw stored values, every status with its
     * quantity — so the app can send it back to the update endpoint as it is.
     *
     * @return array<string, mixed>
     */
    public function editorForm(InventoryArticle $article): array
    {
        $article->load([
            'properties',
            'statusValues',
            'tags',
            'detailedArticleQuantities' => fn ($query) => $query->orderBy('detail_number')->orderBy('id'),
            'detailedArticleQuantities.properties',
        ]);
        $propertyValues = fn (InventoryArticle|InventoryDetailedQuantityArticle $owner): array => $owner->properties
            ->map(fn (InventoryArticleProperties $property): array => [
                'id' => $property->id,
                'value' => (string) $this->pivotValue($property),
            ])
            ->values()
            ->all();
        $stock = $article->statusValues->mapWithKeys(
            fn (InventoryArticleStatus $status): array => [$status->id => (int) $this->pivotValue($status)],
        );

        return [
            'name' => $article->name,
            'description' => $article->description ?: null,
            'inventory_category_id' => $article->inventory_category_id,
            'inventory_sub_category_id' => $article->inventory_sub_category_id,
            'quantity' => $article->quantity,
            'is_detailed_quantity' => $article->is_detailed_quantity,
            'statusValues' => InventoryArticleStatus::query()
                ->orderBy('order')
                ->pluck('id')
                ->map(static fn (int $id): array => ['id' => $id, 'value' => $stock->get($id, 0)])
                ->all(),
            'properties' => $propertyValues($article),
            'detailed_article_quantities' => $article->detailedArticleQuantities
                ->map(static fn (InventoryDetailedQuantityArticle $unit): array => [
                    'id' => $unit->id,
                    'inventory_number' => $unit->inventory_number,
                    'name' => $unit->name,
                    'description' => $unit->description ?: null,
                    'quantity' => (int) $unit->quantity,
                    'status' => $unit->inventory_article_status_id === null
                        ? null
                        : ['id' => $unit->inventory_article_status_id],
                    'properties' => $propertyValues($unit),
                ])
                ->values()
                ->all(),
            'tag_ids' => $article->tags->pluck('id')->values()->all(),
        ];
    }

    /**
     * What the web editor offers: categories with the properties they bring (and their preset values),
     * every property definition, statuses, rooms and manufacturers to pick, and the tags with whether
     * this user may set them.
     *
     * @return array<string, mixed>
     */
    public function editorOptions(User $user): array
    {
        $presets = fn (InventoryCategory|InventorySubCategory $owner): array => $owner->properties
            ->map(fn (InventoryArticleProperties $property): array => [
                'id' => $property->id,
                'value' => (string) ($this->pivotValue($property) ?? ''),
            ])
            ->values()
            ->all();
        $isAdmin = $user->hasRole(RoleEnum::ARTWORK_ADMIN->value);

        return [
            'categories' => InventoryCategory::query()
                ->with([
                    'properties',
                    'subCategories' => fn ($query) => $query->orderBy('name'),
                    'subCategories.properties',
                ])
                ->orderBy('name')
                ->get()
                ->map(static fn (InventoryCategory $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'properties' => $presets($category),
                    'subcategories' => $category->subCategories
                        ->map(static fn (InventorySubCategory $sub): array => [
                            'id' => $sub->id,
                            'name' => $sub->name,
                            'properties' => $presets($sub),
                        ])
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
            'properties' => InventoryArticleProperties::query()
                ->ordered()
                ->get()
                ->map(static fn (InventoryArticleProperties $property): array => [
                    'id' => $property->id,
                    'name' => $property->name,
                    'type' => InventoryEditorPropertyType::fromStored($property->type)->value,
                    'tooltip' => $property->tooltip_text ?: null,
                    'is_required' => $property->is_required,
                    'select_values' => array_values(array_map('strval', $property->select_values ?? [])),
                    'across_articles' => $property->across_articles,
                    'individual_value' => $property->individual_value,
                ])
                ->values()
                ->all(),
            'statuses' => InventoryArticleStatus::query()
                ->orderBy('order')
                ->get()
                ->map(static fn (InventoryArticleStatus $status): array => [
                    'id' => $status->id,
                    'name' => $status->name,
                    'color' => $status->color,
                    'ready' => $status->id === InventoryArticleStatus::defaultStatusId(),
                ])
                ->values()
                ->all(),
            'rooms' => Room::query()
                ->without(['admins', 'creator'])
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(static fn (Room $room): array => ['id' => $room->id, 'name' => $room->name])
                ->all(),
            'manufacturers' => CrmContact::query()
                ->whereHas(
                    'contactType',
                    static fn ($query) => $query->where('slug', CrmSystemContactTypeEnum::MANUFACTURER->value),
                )
                ->orderBy('display_name')
                ->get(['id', 'display_name'])
                ->map(static fn (CrmContact $contact): array => [
                    'id' => $contact->id,
                    'name' => $contact->display_name,
                ])
                ->all(),
            'tags' => InventoryTag::query()
                ->with(['group', 'allowedUsers:id', 'allowedDepartments:id'])
                ->orderBy('position')
                ->get()
                ->map(fn (InventoryTag $tag): array => [
                    'id' => $tag->id,
                    'name' => $tag->name,
                    'color' => $tag->color ?: null,
                    'group' => $tag->group?->name,
                    'can_use' => $isAdmin || $this->tagPermissions->userCanEditTag($user, $tag),
                ])
                ->values()
                ->all(),
            'units_always_quantity_one' => app(GeneralSettings::class)->inventory_detailed_articles_always_quantity_one,
            'image_max_size_mb' => app(GeneralSettings::class)->inventory_article_image_max_size_mb,
        ];
    }

    /**
     * What is free in a window: the web's availability (ready stock minus the peak of
     * overlapping internal and external issues), and the issues that hold stock in it.
     *
     * @return array{available: float, reserved: float, total: float, bookings: list<array<string, mixed>>}
     */
    public function availability(InventoryArticle $article, string $start, string $end): array
    {
        $stock = $this->articleService->getAvailableStock($article, $start, $end);

        return [
            'available' => (float) $stock['available'],
            'reserved' => (float) $stock['reserved'],
            'total' => (float) $stock['total'],
            'bookings' => $this->bookings($article, $start, $end),
        ];
    }

    /**
     * The material issues holding the article in the window, earliest first. Each issue's span is
     * the one availability counts (an external issue not yet returned stays booked).
     *
     * @return list<array<string, mixed>>
     */
    private function bookings(InventoryArticle $article, string $start, string $end): array
    {
        [$internalIssues, $externalIssues] = $article->issuesBetween($start, $end);
        [$windowStart, $windowEnd] = InventoryArticle::availabilityWindow($start, $end);
        $issues = $internalIssues->map(static fn (InternalIssue $issue): array => [
            $issue,
            InventoryArticle::usageIntervals(collect([$issue]), collect()),
        ])->concat($externalIssues->map(static fn (ExternalIssue $issue): array => [
            $issue,
            InventoryArticle::usageIntervals(collect(), collect([$issue])),
        ]));

        $bookings = [];
        foreach ($issues as [$issue, $intervals]) {
            foreach ($intervals as [$from, $until, $quantity]) {
                if ($from >= $windowEnd || $until <= $windowStart) {
                    continue;
                }
                $external = $issue instanceof ExternalIssue;
                $bookings[] = [
                    'type' => $external ? 'external' : 'internal',
                    'name' => $issue->name ?: null,
                    'borrower' => $external ? ($issue->external_name ?: null) : null,
                    'project' => $issue->project === null
                        ? null
                        : ['id' => $issue->project->id, 'name' => $issue->project->name],
                    'start' => $this->localDate($from),
                    // The span ends exclusive; the last booked day is the one before
                    'end' => $this->localDate($until - 1),
                    'quantity' => (float) $quantity,
                ];
            }
        }

        usort(
            $bookings,
            static fn (array $a, array $b): int => [$a['start'], $a['end']] <=> [$b['start'], $b['end']],
        );

        return $bookings;
    }

    /** The intervals are timestamps of local times (Carbon::parse in the app timezone). */
    private function localDate(int $timestamp): string
    {
        return Carbon::createFromTimestamp($timestamp, date_default_timezone_get())->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(InventoryArticle $article): array
    {
        $mainImage = $article->images->first();

        return [
            'id' => $article->id,
            'name' => $article->name,
            'inventory_number' => $article->inventory_number,
            'category' => $article->category === null
                ? null
                : ['id' => $article->category->id, 'name' => $article->category->name],
            'subcategory' => $article->subCategory === null
                ? null
                : ['id' => $article->subCategory->id, 'name' => $article->subCategory->name],
            'thumbnail_url' => $mainImage === null
                ? null
                : PublicFileUrl::for($mainImage->thumbnail ?: $mainImage->image),
            'room' => $this->room($article->room),
            'is_detailed_quantity' => $article->is_detailed_quantity,
            'ready_quantity' => $article->readyQuantity(),
            'total_quantity' => (float) $article->quantity,
        ];
    }

    /**
     * Stock per status; units count into the status they are in.
     *
     * @return list<array{id: int, name: string, color: string|null, quantity: float, ready: bool}>
     */
    private function statuses(InventoryArticle $article): array
    {
        $readyId = InventoryArticleStatus::defaultStatusId();
        $row = static fn (InventoryArticleStatus $status, float $quantity): array => [
            'id' => $status->id,
            'name' => $status->name,
            'color' => $status->color,
            'quantity' => $quantity,
            'ready' => $status->id === $readyId,
        ];

        if (!$article->is_detailed_quantity) {
            return $article->statusValues
                ->map(fn (InventoryArticleStatus $status): array => $row($status, (float) $this->pivotValue($status)))
                ->values()
                ->all();
        }

        return $article->detailedArticleQuantities
            ->filter(static fn (InventoryDetailedQuantityArticle $unit): bool => $unit->status !== null)
            ->groupBy('inventory_article_status_id')
            ->sortBy(static fn ($units): int => (int) $units->first()->status->order)
            ->map(static fn ($units): array => $row(
                $units->first()->status,
                (float) $units->sum('quantity'),
            ))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function unit(InventoryDetailedQuantityArticle $unit): array
    {
        return [
            'id' => $unit->id,
            'inventory_number' => $unit->inventory_number,
            'name' => $unit->name ?: null,
            'quantity' => (float) $unit->quantity,
            'status' => $unit->status === null
                ? null
                : ['id' => $unit->status->id, 'name' => $unit->status->name, 'color' => $unit->status->color],
            'room' => $this->room($unit->room),
            'properties' => $this->properties($unit),
        ];
    }

    /**
     * Filled properties as display values: the manufacturer by name, a checkbox as "1" or "0",
     * everything else as stored. The room is a field of its own.
     *
     * @return list<array{id: int, name: string, type: string, value: string}>
     */
    private function properties(InventoryArticle|InventoryDetailedQuantityArticle $owner): array
    {
        $rows = [];
        foreach ($owner->properties as $property) {
            $stored = $this->pivotValue($property);
            $hidden = in_array($property->type, self::HIDDEN_PROPERTY_TYPES, true);
            if ($hidden || $stored === null || $stored === '') {
                continue;
            }

            $value = match ($property->type) {
                'manufacturer' => $owner->manufacturer['name'] ?? null,
                'checkbox' => filter_var($stored, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
                default => (string) $stored,
            };
            if ($value === null) {
                continue;
            }

            $rows[] = ['id' => $property->id, 'name' => $property->name, 'type' => $property->type, 'value' => $value];
        }

        return $rows;
    }

    /**
     * @param array{id: int, name: string, property_id: int}|null $room
     * @return array{id: int, name: string}|null
     */
    private function room(?array $room): ?array
    {
        return $room === null ? null : ['id' => $room['id'], 'name' => $room['name']];
    }

    /** The value a status (quantity) or property carries on the pivot it was loaded through. */
    private function pivotValue(Model $model): mixed
    {
        return $model->getRelation('pivot')->getAttribute('value');
    }
}
