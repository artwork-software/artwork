<?php

namespace Artwork\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Rules\InventoryPropertyFileValue;
use Artwork\Modules\Inventory\Http\Requests\UploadInventoryPropertyFileRequest;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryPropertyValue;
use Artwork\Modules\Inventory\Services\InventoryTagPermissionService;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Handles single-file uploads for inventory article properties of type "file".
 *
 * The stored relative path is returned to the frontend and kept as the property
 * value (inventory_property_values.value, varchar(255)). The article-save flow
 * then persists that path like any other property value – no extra table needed.
 */
class InventoryArticlePropertyFileController extends Controller
{
    private const BASE_DIR = InventoryPropertyFileValue::BASE_DIR;

    public function upload(UploadInventoryPropertyFileRequest $request): JsonResponse
    {
        $file = $request->file('file');

        // Unique uuid sub-folder keeps the original (sanitized) name human readable
        // while avoiding collisions between articles using the same file name.
        $dir = self::BASE_DIR . '/' . Str::uuid()->toString();
        $name = $this->sanitizeName($file->getClientOriginalName());

        $path = $file->storeAs($dir, $name);

        return response()->json([
            'path' => $path,
            'name' => $name,
            'url' => route('inventory-management.articles.property-file.download', ['path' => $path]),
        ]);
    }

    public function download(Request $request): StreamedResponse
    {
        $path = $this->validatedPath($request);

        abort_unless(Storage::exists($path), 404);

        return Storage::download($path, basename($path));
    }

    /**
     * Löscht die Datei nur, wenn sie noch keinem Artikel gehört (frischer Upload) oder ausschließlich dem
     * mitgegebenen Artikel, den die Person nach den Tag-Beschränkungen bearbeiten darf. Hängt dieselbe
     * Datei auch an anderen Artikeln (z. B. nach dem Duplizieren), bleibt sie liegen.
     */
    public function destroy(Request $request, InventoryTagPermissionService $tagPermissions): JsonResponse
    {
        $path = $this->validatedPath($request);
        $request->validate(['article_id' => ['nullable', 'integer']]);
        $articleId = $request->filled('article_id') ? (int) $request->input('article_id') : null;

        $ownerArticleIds = $this->ownerArticleIds($path);

        if ($ownerArticleIds !== []) {
            if ($articleId === null || !in_array($articleId, $ownerArticleIds, true)) {
                return response()->json(['deleted' => false]);
            }

            $article = InventoryArticle::withTrashed()->with('tags')->findOrFail($articleId);
            /** @var User $user */
            $user = $request->user();
            abort_unless(
                $user->hasRole(RoleEnum::ARTWORK_ADMIN->value) || $tagPermissions->userCanEditArticle($user, $article),
                403,
                'Dieser Artikel ist über eingeschränkte Tags geschützt.'
            );

            if (count($ownerArticleIds) > 1) {
                return response()->json(['deleted' => false]);
            }
        }

        if (Storage::fileExists($path)) {
            Storage::delete($path);
            // Remove the now-empty uuid folder so storage doesn't accumulate dirs.
            Storage::deleteDirectory(dirname($path));
        }

        return response()->json(['deleted' => true]);
    }

    /**
     * Artikel, deren Eigenschaftswerte (direkt oder über Einzelartikel) auf die Datei zeigen. Werte an
     * anderen Modellen zählen als fremder Eigentümer (ID 0), damit die Datei dort nicht verschwindet.
     *
     * @return list<int>
     */
    private function ownerArticleIds(string $path): array
    {
        $values = InventoryPropertyValue::query()
            ->where('value', $path)
            ->get(['inventory_propertyable_type', 'inventory_propertyable_id']);

        $articleIds = $values
            ->where('inventory_propertyable_type', InventoryArticle::class)
            ->pluck('inventory_propertyable_id');

        $detailedIds = $values
            ->where('inventory_propertyable_type', InventoryDetailedQuantityArticle::class)
            ->pluck('inventory_propertyable_id');

        if ($detailedIds->isNotEmpty()) {
            $articleIds = $articleIds->merge(
                InventoryDetailedQuantityArticle::withTrashed()
                    ->whereIn('id', $detailedIds->all())
                    ->pluck('inventory_article_id')
            );
        }

        $otherOwners = $values->whereNotIn(
            'inventory_propertyable_type',
            [InventoryArticle::class, InventoryDetailedQuantityArticle::class]
        );

        $ids = $articleIds->map(static fn ($id): int => (int) $id)->unique()->values()->all();

        if ($otherOwners->isNotEmpty()) {
            $ids[] = 0;
        }

        return $ids;
    }

    /**
     * Resolve and harden the path from the request: only exactly one file inside
     * an upload folder below the property uploads directory is accepted, so neither
     * traversal nor directory paths (e.g. "uploads/inventory-properties/." –
     * destroy() would otherwise wipe the whole base folder) get through.
     */
    private function validatedPath(Request $request): string
    {
        $path = (string) ($request->input('path') ?? $request->query('path', ''));

        abort_unless(InventoryPropertyFileValue::isSafePath($path), 403);

        return $path;
    }

    /**
     * Keep a filesystem/URL friendly name, preserve the extension and cap the
     * length so the full relative path always fits into the value column (255).
     */
    private function sanitizeName(string $name): string
    {
        $name = basename($name);
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $base = pathinfo($name, PATHINFO_FILENAME);

        $base = preg_replace('/[^\p{L}\p{N}\-_ ]/u', '_', $base) ?: 'file';
        $base = trim(substr($base, 0, 150));

        return $extension !== '' ? $base . '.' . strtolower($extension) : $base;
    }
}
