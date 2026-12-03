<?php

namespace Artwork\Modules\Inventory\Services;

use Artwork\Modules\Inventory\Enums\InventoryIdentifierContentModeEnum;
use Artwork\Modules\Inventory\Enums\InventoryIdentifierTypeEnum;
use Artwork\Modules\Inventory\Models\InventoryArticle;
use Artwork\Modules\Inventory\Models\InventoryDetailedQuantityArticle;
use Artwork\Modules\Inventory\Models\InventoryIdentifier;
use Artwork\Modules\Inventory\Settings\InventoryLendingSettings;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryIdentifierService
{
    /** Ohne 0/O, 1/I: die Kennung steht auch als Klartext auf dem Etikett. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const GENERATED_LENGTH = 10;

    private const MAX_GENERATION_ATTEMPTS = 5;

    public function __construct(private readonly InventoryLendingSettings $settings)
    {
    }

    public function generate(
        InventoryArticle|InventoryDetailedQuantityArticle $owner,
        InventoryIdentifierTypeEnum $type,
        InventoryIdentifierContentModeEnum $contentMode,
        ?User $createdBy = null
    ): InventoryIdentifier {
        $this->ensureTypeEnabled($type);

        for ($attempt = 1; $attempt <= self::MAX_GENERATION_ATTEMPTS; $attempt++) {
            try {
                return $owner->identifiers()->create([
                    'type' => $type,
                    'value' => $this->randomValue(),
                    'content_mode' => $contentMode,
                    'is_generated' => true,
                    'created_by_id' => $createdBy?->id,
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt === self::MAX_GENERATION_ATTEMPTS) {
                    throw $exception;
                }
            }
        }

        throw new \LogicException('No identifier could be generated.');
    }

    /**
     * Ordnet einen vorhandenen, bereits gedruckten Code einem Stück zu.
     */
    public function adopt(
        InventoryArticle|InventoryDetailedQuantityArticle $owner,
        InventoryIdentifierTypeEnum $type,
        string $scannedContent,
        ?User $createdBy = null
    ): InventoryIdentifier {
        $this->ensureTypeEnabled($type);

        $value = $this->normalize($scannedContent);

        if ($value === '') {
            throw ValidationException::withMessages(['value' => __('The scanned code is empty.')]);
        }

        $existing = InventoryIdentifier::query()->where('value', $value)->first();

        if ($existing) {
            throw ValidationException::withMessages(['value' => $this->alreadyAssignedMessage($existing)]);
        }

        try {
            return $owner->identifiers()->create([
                'type' => $type,
                'value' => $value,
                'content_mode' => InventoryIdentifierContentModeEnum::Plain,
                'is_generated' => false,
                'created_by_id' => $createdBy?->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'value' => __('This code is already assigned to another article.'),
            ]);
        }
    }

    /**
     * Findet das Stück zu einem gescannten oder getippten Inhalt: zuerst über die Kennung,
     * sonst über die Inventarnummer.
     *
     * @return array{
     *     article: InventoryArticle,
     *     detailed_article: InventoryDetailedQuantityArticle|null,
     *     identifier: InventoryIdentifier|null
     * }|null
     */
    public function resolve(string $scannedContent, bool $identifiersOnly = false): ?array
    {
        $value = $this->normalize($scannedContent);

        if ($value === '') {
            return null;
        }

        $identifier = InventoryIdentifier::query()->where('value', $value)->with('identifiable')->first();

        if ($identifier) {
            return $this->resolvedFromOwner($identifier->identifiable, $identifier);
        }

        if ($identifiersOnly) {
            return null;
        }

        $article = InventoryArticle::query()->where('inventory_number', $value)->first();

        if ($article) {
            return $this->resolvedFromOwner($article, null);
        }

        return $this->resolvedFromOwner(
            InventoryDetailedQuantityArticle::query()->where('inventory_number', $value)->first(),
            null
        );
    }

    /**
     * Inhalt, der in den Code geschrieben wird.
     */
    public function encodedContent(InventoryIdentifier $identifier): string
    {
        if ($identifier->content_mode === InventoryIdentifierContentModeEnum::Url) {
            return route('inventory.identifiers.open', ['code' => $identifier->value]);
        }

        return $identifier->value;
    }

    /**
     * Ein gescannter Code mit unserer eigenen Adresse wird auf die reine Kennung gekürzt, alles
     * andere bleibt unverändert, damit fremde Codes genau so wiedergefunden werden, wie sie gedruckt sind.
     */
    public function normalize(string $scannedContent): string
    {
        $content = trim($scannedContent);
        $prefix = Str::before(route('inventory.identifiers.open', ['code' => '__code__']), '__code__');

        if (Str::startsWith($content, $prefix)) {
            $code = Str::before(Str::after($content, $prefix), '?');

            return trim(rawurldecode($code), "/ \t\n\r");
        }

        return Str::limit($content, 255, '');
    }

    /**
     * Stellt sicher, dass jedes Stück eine Kennung des Verfahrens hat, und liefert je Stück die erste.
     *
     * @param Collection<int, InventoryArticle> $articles
     * @return \Illuminate\Support\Collection<int, InventoryIdentifier>
     */
    public function ensureForArticles(
        Collection $articles,
        InventoryIdentifierTypeEnum $type,
        InventoryIdentifierContentModeEnum $contentMode,
        ?User $createdBy = null
    ): \Illuminate\Support\Collection {
        $articles->loadMissing(['identifiers', 'detailedArticleQuantities.identifiers']);
        $identifiers = collect();

        foreach ($articles as $article) {
            foreach ($this->labelOwners($article) as $owner) {
                // das Etikett eines Einzelstücks nennt seinen Artikel: ohne das eine Abfrage je Etikett
                if ($owner instanceof InventoryDetailedQuantityArticle) {
                    $owner->setRelation('article', $article);
                }
                $identifier = $owner->identifiers->firstWhere('type', $type)
                    ?? $this->generate($owner, $type, $contentMode, $createdBy);
                $identifier->setRelation('identifiable', $owner);
                $identifiers->push($identifier);
            }
        }

        return $identifiers;
    }

    /**
     * Ob für den Artikel beim Etikettendruck noch eine Kennung dieser Art erzeugt würde.
     */
    public function needsGeneratedIdentifier(InventoryArticle $article, InventoryIdentifierTypeEnum $type): bool
    {
        $article->loadMissing(['identifiers', 'detailedArticleQuantities.identifiers']);

        return $this->labelOwners($article)->contains(
            static fn (InventoryArticle|InventoryDetailedQuantityArticle $owner): bool => $owner->identifiers
                ->firstWhere('type', $type) === null
        );
    }

    /**
     * Was ein Etikett bekommt: die Einzelstücke eines Artikels mit Einzelstücken, sonst der Artikel selbst.
     *
     * @return \Illuminate\Support\Collection<int, InventoryArticle|InventoryDetailedQuantityArticle>
     */
    private function labelOwners(InventoryArticle $article): \Illuminate\Support\Collection
    {
        return $article->is_detailed_quantity && $article->detailedArticleQuantities->isNotEmpty()
            ? $article->detailedArticleQuantities->toBase()
            : collect([$article]);
    }

    private function ensureTypeEnabled(InventoryIdentifierTypeEnum $type): void
    {
        if (!$this->settings->isIdentifierTypeEnabled($type)) {
            throw ValidationException::withMessages([
                'type' => __('This type of code is not enabled in the inventory settings.'),
            ]);
        }
    }

    private function randomValue(): string
    {
        $value = '';
        $max = strlen(self::ALPHABET) - 1;

        for ($i = 0; $i < self::GENERATED_LENGTH; $i++) {
            $value .= self::ALPHABET[random_int(0, $max)];
        }

        return $value;
    }

    private function alreadyAssignedMessage(InventoryIdentifier $existing): string
    {
        $article = $existing->article();

        if (!$article) {
            return __('This code is already assigned to another article.');
        }

        return __('This code is already assigned to ":name" (:number).', [
            'name' => $article->name,
            'number' => $article->inventory_number,
        ]);
    }

    /**
     * @return array{
     *     article: InventoryArticle,
     *     detailed_article: InventoryDetailedQuantityArticle|null,
     *     identifier: InventoryIdentifier|null
     * }|null
     */
    private function resolvedFromOwner(mixed $owner, ?InventoryIdentifier $identifier): ?array
    {
        if ($owner instanceof InventoryDetailedQuantityArticle) {
            $article = $owner->article;

            return $article ? ['article' => $article, 'detailed_article' => $owner, 'identifier' => $identifier] : null;
        }

        if ($owner instanceof InventoryArticle) {
            return ['article' => $owner, 'detailed_article' => null, 'identifier' => $identifier];
        }

        return null;
    }
}
