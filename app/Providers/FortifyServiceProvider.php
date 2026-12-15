<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Responses\NeutralFailedPasswordResetResponse;
use App\Http\Responses\NeutralPasswordResetLinkRequestResponse;
use Artwork\Modules\ExternalUserManagement\Repository\ExternalUserSourceRepository;
use Artwork\Modules\ExternalUserManagement\Service\CredentialLoginService;
use Artwork\Modules\ExternalUserManagement\Service\LoginAccountKey;
use Artwork\Modules\ExternalUserManagement\Service\TrustedLoginSources;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\User\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;
use Artwork\Modules\Inventory\Services\InventoryShopStartPage;
use Laravel\Fortify\Contracts\LoginResponse;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // @phpstan-ignore-next-line
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        // Einziger Credential-Pfad des Passwortformulars: lokaler Hash für lokale
        // Accounts, Bind gegen das Directory für LDAP, Sperre für OIDC (nur SSO).
        Fortify::authenticateUsing(function (Request $request) {
            return app(CredentialLoginService::class)->attempt(
                (string) $request->input(Fortify::username()),
                (string) $request->input('password')
            );
        });

        // Login-View mit aktiven Identity-Provider-Quellen für die OIDC/SSO-Buttons anreichern.
        Fortify::loginView(function () {
            return Inertia::render('Auth/Login', [
                'canResetPassword' => Route::has('password.request'),
                'status' => session('status'),
                // Shop als Startseite: Hinweis für Besucher*innen, die versehentlich bei der Anmeldung landen
                'shopUrl' => rescue(
                    fn () => app(InventoryShopStartPage::class)->isActive() ? route('shop.index') : null,
                    null,
                    false
                ),
                'identityProviderSources' => rescue(
                    fn () => app(ExternalUserSourceRepository::class)->getActiveIdentityProviderSourcesForLogin(),
                    collect(),
                    false
                ),
            ]);
        });

        RateLimiter::for('login', function (Request $request) {
            // Läuft vor der Request-Validierung: Bots posten "email" auch als Array
            $email = $request->input(Fortify::username());
            $email = is_string($email) ? $email : '';

            $accountKey = LoginAccountKey::for($email);
            // Stand vor diesem Versuch: ein liegengebliebenes login.id aus einer früheren Anmeldung
            // darf Fehlversuche gegen andere Konten nicht als Erfolg tarnen
            $pendingLoginIdBefore = $request->hasSession() ? $request->session()->get('login.id') : null;

            return [
                Limit::perMinute(5)->by($email . $request->ip()),
                // Pro Konto unabhängig von der IP: bremst verteiltes Durchprobieren von Passwörtern.
                // Schlüssel am aufgelösten Konto: Akzentvarianten derselben Adresse teilen sich einen Eimer.
                // Gezählt werden nur Fehlversuche. Geräte und IPs, von denen aus sich das Konto schon
                // angemeldet hat, haben einen eigenen Eimer: Fremde können die Inhaber:in so nicht aussperren.
                Limit::perMinutes(15, 10)
                    ->by(
                        'account|' . $accountKey
                        . app(TrustedLoginSources::class)->bucketSuffix($accountKey, $request, true)
                    )
                    ->after(fn (): bool => !$this->loginSucceeded($request, $accountKey, $pendingLoginIdBefore)),
            ];
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('password-reset', function (Request $request) {
            $email = $request->input(Fortify::email());
            $email = is_string($email) ? Str::lower(trim($email)) : '';

            return Limit::perMinute(5)->by($email . '|' . $request->ip());
        });

        // Neues Passwort setzen: bremst Durchprobieren je Adresse und Herkunft. Der Schlüssel enthält die
        // IP, damit Fremde das Zurücksetzen eines Kontos nicht für dessen Inhaber:in sperren können.
        RateLimiter::for('password-update', function (Request $request) {
            $email = $request->input(Fortify::email());
            $email = is_string($email) ? Str::lower(trim($email)) : '';

            return [
                Limit::perMinute(5)->by('password-update|' . $email . '|' . $request->ip()),
                Limit::perMinute(30)->by('password-update-ip|' . $request->ip()),
            ];
        });

        // Fortify registriert password.email und password.update ohne Throttle; die Routen existieren erst
        // nach dem Booten.
        $this->app->booted(function (): void {
            Route::getRoutes()->getByName('password.email')?->middleware('throttle:password-reset');
            Route::getRoutes()->getByName('password.update')?->middleware('throttle:password-update');
        });

        // Unbekannte E-Mail antwortet wie der Erfolgsfall (keine Nutzer-Enumeration).
        $this->app->singleton(
            FailedPasswordResetLinkRequestResponse::class,
            NeutralPasswordResetLinkRequestResponse::class
        );

        // Beim Setzen des neuen Passworts: unbekannte E-Mail meldet dasselbe wie ein ungültiger Schlüssel.
        $this->app->singleton(
            FailedPasswordResetResponse::class,
            NeutralFailedPasswordResetResponse::class
        );

        ResetPassword::toMailUsing(
            function (User $notifiable, string $token) {
                /** @var GeneralSettings $settings */
                $settings = $this->app->make(GeneralSettings::class);
                $config = $this->app->make(Repository::class);
                $fallbackSenderMail = $config->get('mail.system_mail');
                $pageTitle = $settings->page_title !== '' ?
                    $settings->page_title :
                    $config->get('mail.fallback_page_title');

                return (new MailMessage())
                    ->from(
                        $settings->business_email !== '' ? $settings->business_email : $fallbackSenderMail,
                        $pageTitle
                    )
                    ->subject(__('Reset password'))
                    ->markdown(
                        'emails.password_reset',
                        [
                            'name' => $notifiable->first_name . ' ' . $notifiable->last_name,
                            'page_title' => $settings->page_title !== '' ? $settings->page_title : 'Artwork',
                            'url' => sprintf(
                                '%s/reset-password/%s?email=%s',
                                $config->get('app.url'),
                                $token,
                                urlencode($notifiable->email)
                            )
                        ]
                    );
            }
        );

        // Custom Login Response für Inertia.js - erzwingt Full-Page-Reload nach Login
        $this->app->singleton(LoginResponse::class, function () {
            return new class implements LoginResponse {
                public function toResponse($request)
                {
                    $intended = redirect()->intended(RouteServiceProvider::HOME)->getTargetUrl();

                    // Für Inertia-Requests: Force Full-Page-Reload
                    if ($request->header('X-Inertia')) {
                        return response('', 409)
                            ->header('X-Inertia-Location', $intended);
                    }

                    return redirect()->intended(RouteServiceProvider::HOME);
                }
            };
        });
    }

    /**
     * Passwort des eingegebenen Kontos geprüft: angemeldet oder auf dem Weg zur Zwei-Faktor-Abfrage.
     * Der Erfolg muss zum Konto aus der Eingabe gehören; ohne aufgelöstes Konto zählt nur ein login.id,
     * das dieser Versuch selbst gesetzt hat.
     */
    private function loginSucceeded(Request $request, string $accountKey, mixed $pendingLoginIdBefore): bool
    {
        $expectedUserId = str_starts_with($accountKey, 'id:') ? (int) substr($accountKey, 3) : null;

        $authenticatedUser = Auth::guard(config('fortify.guard'))->user();
        if ($authenticatedUser !== null) {
            return $expectedUserId === null || (int) $authenticatedUser->getAuthIdentifier() === $expectedUserId;
        }

        $pendingLoginId = $request->hasSession() ? $request->session()->get('login.id') : null;
        if ($pendingLoginId === null) {
            return false;
        }

        if ($expectedUserId !== null) {
            return (int) $pendingLoginId === $expectedUserId;
        }

        return $pendingLoginId !== $pendingLoginIdBefore;
    }
}
