<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Artwork\Core\FileHandling\Upload\ReadsValidatedUpload;
use Artwork\Modules\AppApi\Services\AppInventoryService;
use Artwork\Modules\Inventory\Http\Requests\UpdateInventoryArticleRequest;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\User\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/** One photo for an article, under the web editor's image rules (size setting, HEIC allowed). */
class AppStoreInventoryImageRequest extends FormRequest
{
    use ReadsValidatedUpload;

    public function authorize(AppInventoryService $inventory): bool
    {
        $user = $this->user();
        $article = $this->route('article');

        return $user instanceof User && $article instanceof InventoryArticle && $inventory->canEdit($user, $article);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'image' => ['required', 'file', ...UpdateInventoryArticleRequest::newImageRules()],
            'is_main' => ['sometimes', 'boolean'],
        ];
    }
}
