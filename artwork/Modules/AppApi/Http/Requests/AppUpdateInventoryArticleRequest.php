<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Modules\AppApi\Services\AppInventoryService;
use Artwork\Modules\Inventory\Http\Requests\UpdateInventoryArticleRequest;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\User\Models\User;
use Illuminate\Validation\Validator;

/**
 * The web editor's form (UpdateInventoryArticleRequest, saved by InventoryArticleService::update), sent as
 * JSON: lists present in the body replace the stored ones, absent ones stay. Images have their own endpoints.
 * The checks the web editor makes before it lets a user save are enforced here as well.
 */
class AppUpdateInventoryArticleRequest extends UpdateInventoryArticleRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $article = $this->article();

        return $user instanceof User && $article !== null
            && app(AppInventoryService::class)->canEdit($user, $article);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            // The service reads a unit's status from status.id; the web editor never saves a unit without one
            'detailed_article_quantities.*.status' => ['required', 'array'],
            'detailed_article_quantities.*.status.id' => [
                'required',
                'integer',
                'exists:inventory_article_statuses,id',
            ],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty()) {
                    $this->checkStatusSum($validator);
                }
            },
            // The web's required-field check (ValidatesRequiredInventoryProperties)
            ...parent::after(),
        ];
    }

    protected function article(): ?InventoryArticle
    {
        $article = $this->route('article');

        return $article instanceof InventoryArticle ? $article : null;
    }

    /** Without units, the stock per status has to add up to the total, as the web editor demands. */
    private function checkStatusSum(Validator $validator): void
    {
        if ($this->boolean('is_detailed_quantity') || !$this->filled('statusValues')) {
            return;
        }

        $sum = $this->collect('statusValues')->sum(static fn (array $status): int => (int) ($status['value'] ?? 0));
        if ($sum !== $this->integer('quantity')) {
            $validator->errors()->add(
                'quantity',
                __('The total quantity has to match the sum of the quantities per status.'),
            );
        }
    }
}
