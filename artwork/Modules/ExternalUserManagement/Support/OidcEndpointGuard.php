<?php

namespace Artwork\Modules\ExternalUserManagement\Support;

use Artwork\Core\Validation\Rules\PublicUrlRule;
use Closure;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

/**
 * SSRF-Schutz für alle Serveraufrufe eines OIDC-Logins (Discovery, Token, Userinfo).
 *
 * Die Endpunkte stammen aus dem Discovery-Dokument und damit vom Betreiber des IdP. Jeder Aufruf
 * muss https nutzen, folgt keinen Weiterleitungen und geht an einen öffentlichen Host, dessen
 * eben geprüfte Adressen die Verbindung festlegen ({@see PublicUrlRule::pinnedRequestOptions()}).
 *
 * Einzige Ausnahme: der Host der gespeicherten Discovery-URL selbst. Quellen, die vor der
 * Speicher-Prüfung angelegt wurden, können auf einen internen IdP zeigen; deren Login soll weiter
 * funktionieren. Für diesen einen Host gilt deshalb nur https ohne Weiterleitungen, kein anderer
 * interner Host ist erreichbar.
 */
class OidcEndpointGuard
{
    /**
     * @return array<string, mixed> Guzzle-Optionen für den Aufruf von $url
     * @throws RuntimeException wenn der Aufruf nicht erlaubt ist
     */
    public static function requestOptions(string $url, string $discoveryUrl): array
    {
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            throw new RuntimeException('OIDC endpoint must use https');
        }

        try {
            return PublicUrlRule::pinnedRequestOptions($url, ['https']);
        } catch (RuntimeException $exception) {
            if (self::sameHost($url, $discoveryUrl)) {
                return ['allow_redirects' => false];
            }

            throw new RuntimeException('OIDC endpoint must point to a public host', 0, $exception);
        }
    }

    /**
     * Guzzle-Middleware, die jeden Aufruf des Socialite-Clients einzeln prüft und festlegt.
     *
     * @return Closure(callable): Closure
     */
    public static function middleware(string $discoveryUrl): Closure
    {
        return static function (callable $handler) use ($discoveryUrl): Closure {
            return static function (RequestInterface $request, array $options) use ($handler, $discoveryUrl) {
                $guarded = self::requestOptions((string) $request->getUri(), $discoveryUrl);

                if (isset($guarded['curl'])) {
                    $guarded['curl'] = $guarded['curl'] + ($options['curl'] ?? []);
                }

                return $handler($request, array_merge($options, $guarded));
            };
        };
    }

    private static function sameHost(string $url, string $other): bool
    {
        $host = static fn (string $value): string => rtrim(strtolower(trim(
            (string) parse_url($value, PHP_URL_HOST),
            '[]'
        )), '.');

        $first = $host($url);

        return $first !== '' && $first === $host($other);
    }
}
