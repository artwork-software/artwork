<?php

namespace Artwork\Modules\AppApi\Services;

use Artwork\Modules\AppApi\Support\PublicFileUrl;
use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Artwork\Modules\InternalIssue\Models\InternalIssue;
use Artwork\Modules\InternalIssue\Models\SpecialItem;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\ModuleSettings\Services\ModuleSettingsService;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Services\ProjectTabMaterialIssueService;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;

/**
 * The project tab "Materialausgaben": the project's internal and external material issues as the web
 * component loads them (ProjectTabMaterialIssueService), with what the user may do on each
 * (MaterialIssuePolicy, and only while the inventory module is on, like the web's routes). There is no
 * picked/packed state per issue or article in core.
 */
class AppMaterialIssueService
{
    public function __construct(
        private readonly ProjectTabMaterialIssueService $tabService,
        private readonly ModuleSettingsService $moduleSettingsService,
    ) {
    }

    public function canCreate(User $user, Project $project): bool
    {
        return $this->may($user, 'create', [InternalIssue::class, $project->id]);
    }

    /**
     * @return array<string, mixed>
     */
    public function value(User $user, Project $project): array
    {
        $payload = $this->tabService->buildMaterialIssuePayload($project);

        return [
            'internal' => $payload['materials']
                ->sortBy(static fn (InternalIssue $issue): string => $issue->start_date?->toDateString() ?? '')
                ->map(fn (InternalIssue $issue): array => $this->mapInternal($user, $issue))
                ->values()
                ->all(),
            'external' => $payload['externalMaterials']
                ->sortBy(static fn (ExternalIssue $issue): string => $issue->issue_date?->toDateString() ?? '')
                ->map(fn (ExternalIssue $issue): array => $this->mapExternal($user, $issue))
                ->values()
                ->all(),
            'rooms' => Room::query()
                ->without(['admins', 'creator'])
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(static fn (Room $room): array => ['id' => $room->id, 'name' => $room->name])
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function internalPayload(User $user, InternalIssue $issue): array
    {
        return $this->mapInternal(
            $user,
            $issue->refresh()->load(['room', 'articles.images', 'specialItems', 'responsibleUsers']),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function externalPayload(User $user, ExternalIssue $issue): array
    {
        return $this->mapExternal(
            $user,
            $issue->refresh()->load(['articles.images', 'specialItems', 'issuedBy', 'receivedBy']),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function mapInternal(User $user, InternalIssue $issue): array
    {
        return [
            'id' => $issue->id,
            'name' => $issue->name,
            'start_date' => $issue->start_date?->toDateString(),
            // TIME columns (H:i:s), required on every issue
            'start_time' => substr($issue->start_time, 0, 5),
            'end_date' => $issue->end_date?->toDateString(),
            'end_time' => substr($issue->end_time, 0, 5),
            'room' => $issue->room === null ? null : ['id' => $issue->room->id, 'name' => $issue->room->name],
            'notes' => $issue->notes ?: null,
            'responsible_users' => $issue->responsibleUsers
                ->map(static fn (User $person): array => ['id' => $person->id, 'name' => $person->full_name])
                ->values()
                ->all(),
            'articles' => $this->articles($issue),
            'special_items' => $this->specialItems($issue),
            'special_items_done' => (bool) $issue->special_items_done,
            'can_edit' => $this->may($user, 'update', $issue),
            'can_delete' => $this->may($user, 'delete', $issue),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapExternal(User $user, ExternalIssue $issue): array
    {
        return [
            'id' => $issue->id,
            'name' => $issue->name,
            'issue_date' => $issue->issue_date?->toDateString(),
            'return_date' => $issue->return_date?->toDateString(),
            'material_value' => (float) $issue->material_value,
            'borrower' => [
                'name' => $issue->external_name,
                'address' => $issue->external_address ?: null,
                'email' => $issue->external_email ?: null,
                'phone' => $issue->external_phone ?: null,
            ],
            'issued_by' => $issue->issuedBy === null
                ? null
                : ['id' => $issue->issuedBy->id, 'name' => $issue->issuedBy->full_name],
            'received_by' => $issue->receivedBy === null
                ? null
                : ['id' => $issue->receivedBy->id, 'name' => $issue->receivedBy->full_name],
            'return_status' => $issue->return_status,
            'is_returned' => $issue->isReturned(),
            'is_overdue' => $issue->overdue_unreturned,
            'return_remarks' => $issue->return_remarks ?: null,
            'articles' => $this->articles($issue),
            'special_items' => $this->specialItems($issue),
            'special_items_done' => (bool) $issue->special_items_done,
            'can_edit' => $this->may($user, 'update', $issue),
            'can_delete' => $this->may($user, 'delete', $issue),
            'can_handle_return' => $this->may($user, 'handleReturn', $issue),
        ];
    }

    /**
     * The articles with the quantity the issue holds. `available` is what is free of the article over the
     * internal issue's period counting every issue (the web tab's period_usage); null for external issues.
     *
     * @return list<array<string, mixed>>
     */
    private function articles(InternalIssue|ExternalIssue $issue): array
    {
        return $issue->articles
            ->map(static function (InventoryArticle $article): array {
                $mainImage = $article->images->sortByDesc('is_main_image')->first();
                $usage = $article->getAttribute('period_usage');

                return [
                    'id' => $article->id,
                    'name' => $article->name,
                    'inventory_number' => $article->inventory_number,
                    'quantity' => (int) $article->getRelation('pivot')->getAttribute('quantity'),
                    'thumbnail_url' => $mainImage === null
                        ? null
                        : PublicFileUrl::for($mainImage->thumbnail ?: $mainImage->image),
                    'available' => is_array($usage) ? (float) $usage['available'] : null,
                    'is_deleted' => $article->trashed(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array{
     *     id: int,
     *     name: string,
     *     quantity: int,
     *     description: string|null,
     *     inventory_category_id: int|null,
     *     inventory_sub_category_id: int|null,
     * }>
     */
    private function specialItems(InternalIssue|ExternalIssue $issue): array
    {
        return $issue->specialItems
            ->map(static fn (SpecialItem $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'quantity' => (int) $item->quantity,
                'description' => $item->description ?: null,
                'inventory_category_id' => $item->inventory_category_id,
                'inventory_sub_category_id' => $item->inventory_sub_category_id,
            ])
            ->values()
            ->all();
    }

    private function may(User $user, string $ability, mixed $arguments): bool
    {
        return $this->moduleSettingsService->isModuleOpenFor($user, 'inventory') && $user->can($ability, $arguments);
    }
}
