<?php

namespace App\Listeners;

use Artwork\Modules\ExternalUserManagement\Service\TrustedLoginSources;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Cookie\QueueingFactory as CookieJar;
use Illuminate\Http\Request;

/**
 * Merkt sich nach jeder erfolgreichen Browser-Anmeldung IP und Gerät als vertrauenswürdige Herkunft,
 * damit Fremde das Konto über die Login-Drossel nicht für diese Person sperren können.
 */
class RememberTrustedLoginSource
{
    public function __construct(
        private readonly TrustedLoginSources $trustedLoginSources,
        private readonly CookieJar $cookieJar,
        private readonly Request $request,
    ) {
    }

    public function handle(Login $event): void
    {
        if (!$event->user instanceof User || $event->guard !== config('fortify.guard', 'web')) {
            return;
        }

        $this->trustedLoginSources->rememberIp($event->user, $this->request->ip());

        $existingDevice = $this->request->cookie(TrustedLoginSources::DEVICE_COOKIE);
        if ($this->trustedLoginSources->deviceCookieBelongsTo($existingDevice, $event->user)) {
            return;
        }

        $this->cookieJar->queue(
            TrustedLoginSources::DEVICE_COOKIE,
            $this->trustedLoginSources->newDeviceCookieValue($event->user),
            TrustedLoginSources::TRUST_DAYS * 24 * 60
        );
    }
}
