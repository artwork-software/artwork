<?php

namespace Artwork\Modules\Sage100\Clients;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Sage100Client implements SageClient
{
    /**
     * TLS-Verifikation ist standardmäßig an; nur der Schalter verify_ssl in den Schnittstellen-Einstellungen schaltet sie ab.
     */
    public function __construct(
        private readonly ?string $domain,
        private readonly ?string $endpoint,
        private readonly ?string $user,
        private readonly ?string $password,
        private readonly bool $verifySsl = true
    ) {
    }

    private function client(): PendingRequest|null
    {
        if (is_null($this->domain) || is_null($this->user) || is_null($this->password) || is_null($this->endpoint)) {
            return null;
        }

        if ($this->safeEndpoint() === null) {
            report(new \RuntimeException('Sage endpoint points to another host than the Sage host. Request refused.'));

            return null;
        }

        return Http::baseUrl($this->domain)
            ->withBasicAuth($this->user, $this->password)
            ->withOptions([
                'verify' => $this->verifySsl,
            ])
            ->acceptJson()
            // Sage läuft meist im internen Netz, daher keine PublicUrlRule – aber auch keine Redirects,
            // die Basic-Auth-Daten an ein anderes Ziel tragen.
            ->withoutRedirecting()
            ->throw();
    }

    /**
     * @return array<object>
     */
    public function getData(array $query = []): array
    {
        $client = $this->client();

        if (!$client instanceof PendingRequest) {
            $msg = 'SageAPI-Client requested without necessary parameters. Return empty results.';
            report(new \Exception($msg));
            return [];
        }

        try {
            return $client
                ->get($this->safeEndpoint(), $query)
                ->json('$resources') ?? [];
        } catch (\Throwable $t) {
            report($t);
            return [];
        }
    }

    public function testConnection(): bool
    {
        $client = $this->client();
        if (!$client instanceof PendingRequest) {
            return false;
        }

        try {
            return $client->get(
                $this->safeEndpoint(),
                [
                    "startIndex" => 0,
                    "count" => 1,
                ]
            )->status() === 200;
        } catch (\Throwable $t) {
            report($t);
            return false;
        }
    }

    /**
     * Der Endpunkt darf das Ziel nie vom Host weg verlegen: Laravel ignoriert die baseUrl, sobald der
     * Pfad mit http:// oder https:// beginnt, und schickte die Basic-Auth-Daten dann dorthin. Relative
     * Pfade gehen unverändert durch; volle URLs (Altbestand) nur mit Schema, Host und Port des Hosts.
     */
    private function safeEndpoint(): ?string
    {
        $endpoint = trim((string) $this->endpoint);

        if (!preg_match('/^[a-z][a-z0-9+.\-]*:/i', $endpoint) && !preg_match('#^[/\\\\]{2}#', $endpoint)) {
            return $endpoint;
        }

        return $this->origin($endpoint) !== null && $this->origin($endpoint) === $this->origin((string) $this->domain)
            ? $endpoint
            : null;
    }

    private function origin(string $url): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['user'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : ($scheme === 'http' ? 80 : null));

        return $scheme . '://' . strtolower($parts['host']) . ':' . $port;
    }
}
