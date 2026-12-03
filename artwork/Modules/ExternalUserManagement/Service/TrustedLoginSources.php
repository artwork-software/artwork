<?php

namespace Artwork\Modules\ExternalUserManagement\Service;

use Artwork\Modules\User\Models\User;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Vertrauenswürdige Herkünfte für die Konto-Drosseln von Web- und App-Login.
 *
 * Die Drossel je Konto zählt Fehlversuche von überall und bremst so verteilte Passwortangriffe. Damit
 * Fremde ein Konto darüber nicht für dessen Inhaber:in sperren können, bekommen Herkünfte, von denen aus
 * sich das Konto schon erfolgreich angemeldet hat, einen eigenen Eimer: das Gerät (verschlüsseltes Cookie,
 * nur im Browser) oder die IP-Adresse. Beides lässt sich nur durch eine erfolgreiche Anmeldung erwerben.
 */
class TrustedLoginSources
{
    public const DEVICE_COOKIE = 'artwork_login_device';

    public const TRUST_DAYS = 90;

    public function __construct(private readonly CacheRepository $cache)
    {
    }

    public function rememberIp(User $user, ?string $ip): void
    {
        if ($ip === null || $ip === '') {
            return;
        }

        $this->cache->put($this->ipKey('id:' . $user->id, $ip), true, now()->addDays(self::TRUST_DAYS));
    }

    public function newDeviceCookieValue(User $user): string
    {
        return $user->id . '|' . Str::random(40);
    }

    public function deviceCookieBelongsTo(mixed $cookieValue, User $user): bool
    {
        return is_string($cookieValue) && $this->deviceAccountKey($cookieValue) === 'id:' . $user->id;
    }

    /**
     * Zusatz für den Schlüssel des Konto-Eimers: leer für fremde Herkünfte (gemeinsamer Eimer des Kontos),
     * sonst ein eigener Eimer je Gerät bzw. IP.
     *
     * @param bool $acceptDeviceCookie nur dort true, wo Cookies verschlüsselt ankommen (Web-Middleware);
     *        ohne EncryptCookies könnte der Wert frei gewählt werden.
     */
    public function bucketSuffix(string $accountKey, Request $request, bool $acceptDeviceCookie): string
    {
        if (!str_starts_with($accountKey, 'id:')) {
            return '';
        }

        if ($acceptDeviceCookie) {
            $device = $request->cookie(self::DEVICE_COOKIE);
            if (is_string($device) && $this->deviceAccountKey($device) === $accountKey) {
                return '|device:' . hash('sha256', $device);
            }
        }

        $ip = (string) $request->ip();
        if ($ip !== '' && $this->cache->has($this->ipKey($accountKey, $ip))) {
            return '|ip:' . hash('sha256', $ip);
        }

        return '';
    }

    private function deviceAccountKey(string $cookieValue): ?string
    {
        $parts = explode('|', $cookieValue, 2);

        if (count($parts) !== 2 || !ctype_digit($parts[0]) || strlen($parts[1]) !== 40) {
            return null;
        }

        return 'id:' . $parts[0];
    }

    private function ipKey(string $accountKey, string $ip): string
    {
        return 'login-trusted-ip:' . hash('sha256', $accountKey . '|' . $ip);
    }
}
