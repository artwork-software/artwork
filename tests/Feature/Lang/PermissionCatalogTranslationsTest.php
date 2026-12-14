<?php

namespace Tests\Feature\Lang;

use Artwork\Modules\Permission\Catalog\PermissionCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Die Rechteseite zeigt Titel, Wirkung und Hinweise der Rechte über Übersetzungsschlüssel aus dem Katalog.
 * Fehlt ein Schlüssel in lang/de.json, erscheint dort der englische Text. Neue Katalog-Texte kommen mit
 * `artwork:permissions:check-translations --merge` in die Sprachdateien.
 */
final class PermissionCatalogTranslationsTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['de' => ['de'], 'en' => ['en'], 'nl' => ['nl']];
    }

    #[Test]
    #[DataProvider('locales')]
    public function everyCatalogKeyIsTranslated(string $locale): void
    {
        $translations = json_decode(
            (string) file_get_contents(lang_path($locale . '.json')),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $missing = array_values(array_filter(
            app(PermissionCatalog::class)->translationKeys(),
            static fn (string $key): bool => !array_key_exists($key, $translations)
        ));

        $this->assertSame([], $missing, "Fehlende Rechte-Texte in lang/{$locale}.json");
    }
}
