<?php

namespace Artwork\Modules\ExternalUserManagement\Api;

use Artwork\Modules\ExternalUserManagement\Models\ExternalUserSource;
use Artwork\Modules\ExternalUserManagement\Socialite\GenericOidcProvider;
use Artwork\Modules\ExternalUserManagement\Support\OidcEndpointGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

class OidcApi implements ExternalUserManagementApi
{
    /**
     * Baut die Redirect-Response zum Identity Provider (Authorization-Code-Flow).
     */
    public function redirect(ExternalUserSource $source): RedirectResponse
    {
        return $this->provider($source)->redirect();
    }

    /**
     * Tauscht den Authorization-Code gegen ein Token, holt die Claims vom
     * Userinfo-Endpoint und normalisiert sie auf dieselbe Shape wie
     * {@see \Artwork\Modules\ExternalUserManagement\Api\LdapApi::fetchUsers()}.
     *
     * @return array{
     *     identifier: string,
     *     email: string|null,
     *     first_name: string,
     *     last_name: string,
     *     groups: array<int,
     *     string>,
     *     email_verified: bool,
     *     meta_data: array<string,
     *     mixed>,
     * }
     */
    public function userFromCallback(ExternalUserSource $source): array
    {
        $config = $source->config ?? [];

        /** @var SocialiteUser $oidcUser */
        $oidcUser = $this->provider($source)->user();

        return $this->normalizeClaims(
            $oidcUser->getRaw(),
            $oidcUser->getId(),
            $oidcUser->getEmail(),
            $oidcUser->getName(),
            $config['identifier_attribute'] ?? 'sub',
            $config['groups_claim'] ?? 'groups'
        );
    }

    /**
     * Normalisiert rohe OIDC-Claims auf dieselbe Shape wie
     * {@see \Artwork\Modules\ExternalUserManagement\Api\LdapApi::fetchUsers()}.
     * Pure Funktion (ohne I/O) — direkt unit-testbar.
     *
     * @param array<string, mixed> $raw
     * @return array{
     *     identifier: string,
     *     email: string|null,
     *     first_name: string,
     *     last_name: string,
     *     groups: array<int,
     *     string>,
     *     email_verified: bool,
     *     meta_data: array<string,
     *     mixed>,
     * }
     */
    public function normalizeClaims(
        array $raw,
        ?string $fallbackId,
        ?string $email,
        ?string $name,
        string $identifierAttribute = 'sub',
        string $groupsClaim = 'groups'
    ): array {
        $identifier = $raw[$identifierAttribute] ?? $fallbackId;

        if ($identifier === null || $identifier === '') {
            throw new \RuntimeException("OIDC identifier claim '{$identifierAttribute}' is missing");
        }

        $groups = $raw[$groupsClaim] ?? [];
        if (!is_array($groups)) {
            $groups = array_filter([$groups]);
        }
        $groups = array_values(array_map('strval', $groups));

        return [
            'identifier' => (string) $identifier,
            'email' => $email,
            'first_name' => $raw['given_name'] ?? '',
            'last_name' => $raw['family_name'] ?? '',
            'groups' => $groups,
            'email_verified' => self::isVerifiedClaim($raw['email_verified'] ?? null),
            'meta_data' => [
                'sub' => $raw['sub'] ?? null,
                'preferred_username' => $raw['preferred_username'] ?? null,
                'name' => $name,
                'email_verified' => $raw['email_verified'] ?? null,
                'groups' => $groups,
            ],
        ];
    }

    /**
     * Wertet den email_verified-Claim strikt aus. Manche IdPs (z. B. AWS Cognito)
     * liefern ihn als String – ein (bool)-Cast machte aus "false" sonst true und
     * erlaubte die Verknüpfung mit fremden Konten über eine unbestätigte Adresse.
     */
    public static function isVerifiedClaim(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return is_string($value) && strtolower(trim($value)) === 'true';
    }

    /**
     * Prüft, ob das OIDC-Discovery-Dokument erreichbar ist und die
     * erforderlichen Endpoints enthält.
     */
    public function testConnection(ExternalUserSource $source): bool
    {
        $discovery = $this->resolveDiscovery($source, useCache: false);

        foreach (['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint'] as $key) {
            if (empty($discovery[$key])) {
                throw new \RuntimeException("OIDC discovery document is missing '{$key}'");
            }
        }

        return true;
    }

    private function provider(ExternalUserSource $source): GenericOidcProvider
    {
        $config = $source->config ?? [];
        $discovery = $this->resolveDiscovery($source);

        /** @var GenericOidcProvider $provider */
        $provider = Socialite::buildProvider(GenericOidcProvider::class, [
            'client_id' => $config['client_id'] ?? '',
            'client_secret' => $config['client_secret'] ?? '',
            'redirect' => route('auth.oidc.callback', ['externalUserSource' => $source->id]),
            'scopes' => $config['scopes'] ?? ['openid', 'profile', 'email'],
        ]);

        return $provider->setOpenidConfig($discovery)
            ->setDiscoveryUrl($this->discoveryUrl($config))
            ->enablePKCE();
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveDiscovery(ExternalUserSource $source, bool $useCache = true): array
    {
        $url = $this->discoveryUrl($source->config ?? []);
        $fetch = fn (): array => $this->fetchDiscovery($url);

        if (!$useCache) {
            return $fetch();
        }

        return Cache::remember('oidc_discovery_' . md5($url), now()->addHour(), $fetch);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function discoveryUrl(array $config): string
    {
        if (!empty($config['discovery_url'])) {
            return $config['discovery_url'];
        }

        return rtrim((string) ($config['issuer'] ?? ''), '/') . '/.well-known/openid-configuration';
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchDiscovery(string $url): array
    {
        self::assertHttps($url, 'discovery_url');

        $discovery = Http::acceptJson()
            ->connectTimeout(5)
            ->timeout(10)
            // SSRF: Prüfung zur Sendezeit, Verbindung nur an die geprüften Adressen, keine Redirects.
            ->withOptions(OidcEndpointGuard::requestOptions($url, $url))
            ->withoutRedirecting()
            ->retry(2, 200)
            ->get($url)
            ->throw()
            ->json() ?? [];

        // Die Identität kommt aus dem userinfo-Endpunkt (kein ID-Token-Signaturcheck) – Token und
        // Claims dürfen deshalb nur über TLS fließen.
        foreach (['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint'] as $key) {
            if (!empty($discovery[$key])) {
                self::assertHttps((string) $discovery[$key], $key);
            }
        }

        // Token und Userinfo ruft der Server selbst auf: nur öffentliche Hosts oder der IdP-Host der
        // gespeicherten Discovery-URL (der Socialite-Client prüft jeden Aufruf zusätzlich zur Sendezeit).
        foreach (['token_endpoint', 'userinfo_endpoint'] as $key) {
            if (!empty($discovery[$key])) {
                OidcEndpointGuard::requestOptions((string) $discovery[$key], $url);
            }
        }

        return $discovery;
    }

    private static function assertHttps(string $url, string $name): void
    {
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            throw new \RuntimeException("OIDC {$name} must use https");
        }
    }
}
