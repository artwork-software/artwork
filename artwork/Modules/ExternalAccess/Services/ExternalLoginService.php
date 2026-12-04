<?php

namespace Artwork\Modules\ExternalAccess\Services;

use Artwork\Core\Str\StrService;
use Artwork\Modules\ExternalAccess\Models\ExternalAccess;
use Artwork\Modules\ExternalAccess\Models\ExternalInvitation;
use Artwork\Modules\ExternalAccess\Models\ExternalLoginToken;
use Artwork\Modules\ExternalAccess\Notifications\ExternalInvitationNotification;
use Artwork\Modules\ExternalAccess\Notifications\ExternalLoginLinkNotification;
use Artwork\Modules\ExternalAccess\Repositories\ExternalAccessRepository;
use Artwork\Modules\ExternalAccess\Repositories\ExternalLoginTokenRepository;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use RuntimeException;
use Throwable;

class ExternalLoginService
{
    public const SESSION_LOGIN_AT_KEY = 'external_login_at';

    /**
     * Stille Obergrenze je Adresse über alle Herkünfte: Vielfaches der Einstellung „pro E-Mail und IP“.
     */
    private const LOGIN_FORM_MAIL_BUDGET_FACTOR = 4;

    public function __construct(
        private readonly ExternalAccessRepository $externalAccessRepository,
        private readonly ExternalLoginTokenRepository $externalLoginTokenRepository,
        private readonly StrService $strService,
        private readonly ExternalAccessSettingsResolver $settingsResolver,
    ) {
    }

    /**
     * Link-Anfrage über das öffentliche Login-Formular.
     *
     * Die eigentliche Arbeit (Nachschlagen, Token, Mail) läuft erst nach dem Absenden der Antwort: so
     * verrät die Antwortzeit nicht, ob zu der Adresse ein aktiver Zugang gehört. Je Adresse gilt über alle
     * Herkünfte eine stille Obergrenze, die nur den Versand unterdrückt (Schutz vor Mailflut). Die
     * Drossel am Formular selbst zählt je Adresse und IP, damit Fremde niemanden aussperren können.
     */
    public function requestLoginLinkFromLoginForm(string $email, ?string $ip, ?string $userAgent): void
    {
        $handled = false;

        // Die Liste der Terminating-Callbacks wird nicht geleert (mehrere Requests in einem Testlauf,
        // langlebige Worker): darum nur einmal ausführen.
        app()->terminating(function () use (&$handled, $email, $ip, $userAgent): void {
            if ($handled) {
                return;
            }
            $handled = true;

            try {
                if (!$this->consumeLoginFormMailBudget($email)) {
                    return;
                }

                $this->requestLoginLink($email, $ip, $userAgent);
            } catch (Throwable $throwable) {
                report($throwable);
            }
        });
    }

    private function consumeLoginFormMailBudget(string $email): bool
    {
        $key = 'external-link:mail-budget:' . hash('sha256', $email);
        $perEmailAndIp = $this->settingsResolver->rateLimits()['request_link_per_email_per_hour'];
        $maxAttempts = max(1, $perEmailAndIp) * self::LOGIN_FORM_MAIL_BUDGET_FACTOR;

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return false;
        }

        RateLimiter::hit($key, 3600);

        return true;
    }

    public function requestLoginLink(
        string $email,
        ?string $ip,
        ?string $userAgent,
        bool $isInvitation = false,
        ?User $invitedBy = null,
        ?Project $invitedFromProject = null,
    ): void {
        $external = $this->externalAccessRepository->findByEmail($email);

        if ($external === null || $external->revoked_at !== null || !$external->hasAnyActiveAccess()) {
            return;
        }

        $plainToken = $this->strService->random(64);
        $tokenHash = hash('sha256', $plainToken);
        $lifetimeMinutes = $this->settingsResolver->loginTokenLifetimeMinutes();

        ExternalLoginToken::query()->create([
            'external_access_id' => $external->id,
            'token_hash' => $tokenHash,
            'expires_at' => now()->addMinutes($lifetimeMinutes),
            'ip_address' => $ip,
            'user_agent' => $userAgent,
        ]);

        // Ohne CRM-Zugang ist es eine reine Tab-Einladung (kein „eigene Daten erfassen“ in der Mail)
        $notification = $isInvitation
            ? new ExternalInvitationNotification(
                $plainToken,
                $invitedBy,
                $invitedFromProject,
                maintainsOwnData: $external->isCrmAccessActive(),
            )
            : new ExternalLoginLinkNotification($plainToken);

        Notification::route('mail', $external->routeNotificationForMail())
            ->notify($notification);
    }

    public function redeemToken(string $plainToken): ?ExternalAccess
    {
        $tokenHash = hash('sha256', $plainToken);

        $external = DB::transaction(function () use ($tokenHash): ?ExternalAccess {
            $token = $this->externalLoginTokenRepository->findByHashWithLock($tokenHash);

            if ($token === null || !$token->isValid()) {
                return null;
            }

            $external = $token->externalAccess()->lockForUpdate()->first();

            if ($external === null || $external->revoked_at !== null || !$external->hasAnyActiveAccess()) {
                return null;
            }

            $token->forceFill(['used_at' => now()])->save();
            $external->forceFill(['last_login_at' => now()])->save();

            ExternalInvitation::query()
                ->where('external_access_id', $external->id)
                ->whereNull('first_redeemed_at')
                ->orderBy('id')
                ->limit(1)
                ->update(['first_redeemed_at' => now()]);

            return $external;
        });

        if ($external === null) {
            return null;
        }

        $guard = Auth::guard('external');
        if (!method_exists($guard, 'login')) {
            throw new RuntimeException('External guard does not support stateful login.');
        }
        $guard->login($external);
        Session::regenerate();
        // Absolute Session-Lebensdauer: unabhängig von Aktivität endet die Sitzung nach
        // session_absolute_lifetime_minutes (geprüft in CheckExternalAccessValid).
        Session::put(self::SESSION_LOGIN_AT_KEY, now()->timestamp);

        return $external;
    }

    public function logout(): void
    {
        $guard = Auth::guard('external');
        if (method_exists($guard, 'logout')) {
            $guard->logout();
        }
        Session::invalidate();
        Session::regenerateToken();
    }
}
