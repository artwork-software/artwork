<?php

namespace Artwork\Core\Services;

use Artwork\Core\Str\StrService;
use Illuminate\Cache\CacheManager;
use Throwable;

/**
 * Kurzlebige Download-Token (z. B. Exporte). Die Token kommen als Pfadsegment vom Client zurück und sind
 * deshalb nie selbst Cache-Schlüssel: Einträge liegen unter einem eigenen Präfix, nur Token im
 * ausgegebenen Format werden nachgeschlagen, und ein Eintrag ist an die Person gebunden, die ihn angelegt
 * hat. Fremde oder erfundene Token können so weder andere Cache-Einträge (etwa Login-Zähler) lesen oder
 * löschen noch einen fremden Export verbrauchen.
 */
final class CacheService
{
    private const TEN_SECONDS = 10;

    private const TOKEN_LENGTH = 128;

    private const KEY_PREFIX = 'download-token:';

    public function __construct(
        private readonly StrService $strService,
        private readonly CacheManager $cacheManager,
    ) {
    }

    /**
     * @throws Throwable
     */
    public function setValueAndGetCacheTokenValidForTenSeconds(mixed $value, ?int $ownerId = null): string
    {
        $token = $this->strService->createToken(self::TOKEN_LENGTH);

        $this->cacheManager->set(
            $this->keyFor($token),
            ['owner_id' => $ownerId, 'value' => $value],
            self::TEN_SECONDS
        );

        return $token;
    }

    /**
     * Liefert den Wert nur einmal und nur der Person, für die das Token ausgegeben wurde; sonst null.
     *
     * @throws Throwable
     */
    public function getValueByToken(string $token, ?int $ownerId = null): mixed
    {
        if (!$this->isIssuedTokenFormat($token)) {
            return null;
        }

        $key = $this->keyFor($token);
        $entry = $this->cacheManager->get($key);

        if (!is_array($entry) || !array_key_exists('value', $entry)) {
            return null;
        }

        if (($entry['owner_id'] ?? null) !== $ownerId) {
            return null;
        }

        $this->cacheManager->delete($key);

        return $entry['value'];
    }

    private function isIssuedTokenFormat(string $token): bool
    {
        return preg_match('/^[A-Za-z0-9]{' . self::TOKEN_LENGTH . '}$/', $token) === 1;
    }

    private function keyFor(string $token): string
    {
        return self::KEY_PREFIX . $token;
    }
}
