<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;

/**
 * Setzt jeden Personal-Access-Client auf genau den Zustand, den Passport für einen frischen anlegt:
 * grant_types = ['personal_access'], keine Redirect-URIs, kein Secret.
 *
 * Bestandsinstanzen, die direkt von einem Stand vor 2026_10_12_100000 auf einen Stand mit den
 * 2026_09_14-Migrationen gehoben wurden, haben die abgeleiteten Grant Types von Passport 12
 * übernommen (authorization_code, implicit, device_code, refresh_token wegen der alten Redirect-URI
 * http://localhost). Nach dem Nullen des Secrets war der Client damit ein öffentlicher
 * authorization_code-Client: Jede angemeldete Person konnte über /oauth/authorize Tokens mit
 * beliebigen Scopes ausstellen. Der personal_access-Grant braucht weder Redirect noch Secret.
 *
 * Idempotent: Clients, die schon im Zielzustand sind, bleiben unberührt.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (
            !Schema::hasColumn('oauth_clients', 'grant_types')
            || !Schema::hasColumn('oauth_clients', 'redirect_uris')
        ) {
            return;
        }

        foreach (Passport::client()->newQuery()->cursor() as $client) {
            /** @var Client $client */
            if (!$client->hasGrantType('personal_access')) {
                continue;
            }

            $attributes = $client->getAttributes();

            if (
                $client->grant_types === ['personal_access']
                && $client->redirect_uris === []
                && ($attributes['secret'] ?? null) === null
            ) {
                continue;
            }

            Model::withoutTimestamps(fn (): bool => $client->forceFill([
                'grant_types' => ['personal_access'],
                'redirect_uris' => [],
                'secret' => null,
            ])->save());
        }
    }

    /**
     * Kein Rückweg: die entfernten Grant Types zurückzuschreiben hieße, die Lücke wiederherzustellen.
     */
    public function down(): void
    {
    }

    /**
     * Gleiche Verbindung wie Passports eigene Migrationen.
     */
    public function getConnection(): ?string
    {
        return $this->connection ?? config('passport.connection');
    }
};
