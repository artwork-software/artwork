<?php

namespace Tests\Feature;

use Artwork\Modules\ExternalUserManagement\Service\TrustedLoginSources;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Test;

/**
 * Sicherheits-Scan 02.12.2026, Runde B1: Login-Drosseln ohne Fremdsperre (F30, F69) und keine
 * Konto-Ermittlung über das Zurücksetzen des Passworts (F19).
 */
final class SecurityScanLoginHardening20261202RegressionTest extends FeatureTestCase
{
    private const PASSWORD = 'Richtig!Passw0rt#2026';

    private const OWNER_IP = '198.51.100.10';

    private function owner(): User
    {
        return User::factory()->create([
            'email' => 'inhaberin-' . Str::lower(Str::random(6)) . '@haus.example',
            'password' => Hash::make(self::PASSWORD),
        ]);
    }

    private function webLogin(string $email, string $password, string $ip): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post(route('login'), ['email' => $email, 'password' => $password]);
    }

    private function logoutEverywhere(): void
    {
        Auth::guard('web')->logout();
        $this->flushSession();
    }

    /**
     * Zehn Fehlversuche von wechselnden fremden IPs: füllt den gemeinsamen Konto-Eimer, ohne die
     * Drossel je Adresse und IP (5/min) auszulösen.
     */
    private function exhaustAccountBucketFromForeignIps(string $email): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->webLogin($email, 'falsch-' . $attempt, '203.0.113.' . (10 + $attempt))
                ->assertSessionHasErrors('email');
            $this->flushSession();
        }
    }

    // ---------------------------------------------------------------------------------------
    // F30: Web-Login
    // ---------------------------------------------------------------------------------------

    #[Test]
    public function web_login_owner_on_a_known_ip_is_not_locked_out_by_foreign_failures(): void
    {
        $owner = $this->owner();
        $this->webLogin($owner->email, self::PASSWORD, self::OWNER_IP);
        $this->assertAuthenticatedAs($owner);
        $this->logoutEverywhere();

        $this->exhaustAccountBucketFromForeignIps($owner->email);
        $this->webLogin($owner->email, 'falsch', '203.0.113.99')->assertStatus(429);

        $this->webLogin($owner->email, self::PASSWORD, self::OWNER_IP)->assertRedirect();
        $this->assertAuthenticatedAs($owner);
    }

    #[Test]
    public function web_login_owner_with_a_known_device_is_not_locked_out_from_a_new_ip(): void
    {
        $owner = $this->owner();
        $deviceCookie = $this->webLogin($owner->email, self::PASSWORD, self::OWNER_IP)
            ->getCookie(TrustedLoginSources::DEVICE_COOKIE);
        $this->assertNotNull($deviceCookie);
        $this->logoutEverywhere();

        $this->exhaustAccountBucketFromForeignIps($owner->email);

        $this->withCookie(TrustedLoginSources::DEVICE_COOKIE, $deviceCookie->getValue())
            ->webLogin($owner->email, self::PASSWORD, '192.0.2.77')
            ->assertRedirect();
        $this->assertAuthenticatedAs($owner);
    }

    #[Test]
    public function web_login_still_brakes_distributed_guessing_from_unknown_sources(): void
    {
        $owner = $this->owner();

        $this->exhaustAccountBucketFromForeignIps($owner->email);

        // Auch das richtige Passwort von einer unbekannten Herkunft bleibt gesperrt.
        $this->webLogin($owner->email, self::PASSWORD, '192.0.2.200')->assertStatus(429);
        $this->assertGuest();
    }

    #[Test]
    public function web_login_device_cookie_of_another_account_grants_no_own_bucket(): void
    {
        $attacker = $this->owner();
        $victim = $this->owner();
        $deviceCookie = $this->webLogin($attacker->email, self::PASSWORD, '192.0.2.50')
            ->getCookie(TrustedLoginSources::DEVICE_COOKIE);
        $this->logoutEverywhere();

        $this->exhaustAccountBucketFromForeignIps($victim->email);

        $this->withCookie(TrustedLoginSources::DEVICE_COOKIE, $deviceCookie->getValue())
            ->webLogin($victim->email, 'geraten', '192.0.2.51')
            ->assertStatus(429);
    }

    #[Test]
    public function web_login_pending_two_factor_session_of_another_account_does_not_hide_failures(): void
    {
        $attacker = $this->owner();
        $victim = $this->owner();

        // Scan 15.12.2026 F2: ein liegengebliebenes login.id (Passwort des eigenen 2FA-Kontos geprüft,
        // Abfrage nie beendet) ließ Fehlversuche gegen fremde Konten nicht mehr zählen
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->withSession(['login.id' => $attacker->id, 'login.remember' => false])
                ->webLogin($victim->email, 'geraten-' . $attempt, '203.0.113.' . (10 + $attempt))
                ->assertSessionHasErrors('email');
            $this->flushSession();
        }

        $this->withSession(['login.id' => $attacker->id, 'login.remember' => false])
            ->webLogin($victim->email, 'geraten', '203.0.113.99')
            ->assertStatus(429);
    }

    // ---------------------------------------------------------------------------------------
    // F69: App-Login
    // ---------------------------------------------------------------------------------------

    private function prepareAppTokens(): void
    {
        if (!is_readable(Passport::keyPath('oauth-private.key'))) {
            $this->artisan('passport:keys');
        }

        app(ClientRepository::class)->createPersonalAccessGrantClient('Test Personal Access Client');
    }

    private function appLogin(string $email, string $password, string $ip): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson(route('app.v1.auth.login'), [
                'email' => $email,
                'password' => $password,
                'device_name' => 'Test iPhone',
            ]);
    }

    private function exhaustAppAccountBucketFromForeignIps(string $email): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->appLogin($email, 'falsch-' . $attempt, '203.0.113.' . (10 + $attempt))->assertUnauthorized();
        }
    }

    #[Test]
    public function app_login_owner_on_a_known_ip_is_not_locked_out_by_foreign_failures(): void
    {
        $this->prepareAppTokens();
        $owner = $this->owner();
        $this->appLogin($owner->email, self::PASSWORD, self::OWNER_IP)->assertOk();

        $this->exhaustAppAccountBucketFromForeignIps($owner->email);
        $this->appLogin($owner->email, 'falsch', '203.0.113.99')->assertTooManyRequests();

        $this->appLogin($owner->email, self::PASSWORD, self::OWNER_IP)->assertOk()->assertJsonStructure(['token']);
    }

    #[Test]
    public function app_login_still_brakes_distributed_guessing_from_unknown_sources(): void
    {
        $this->prepareAppTokens();
        $owner = $this->owner();

        $this->exhaustAppAccountBucketFromForeignIps($owner->email);

        $this->appLogin($owner->email, self::PASSWORD, '192.0.2.200')->assertTooManyRequests();
    }

    #[Test]
    public function app_login_ignores_a_forged_device_cookie(): void
    {
        $this->prepareAppTokens();
        $owner = $this->owner();
        $this->exhaustAppAccountBucketFromForeignIps($owner->email);

        // Die App-Routen entschlüsseln keine Cookies: ein selbst gebauter Wert darf keinen Eimer öffnen.
        $this->withUnencryptedCookie(TrustedLoginSources::DEVICE_COOKIE, $owner->id . '|' . Str::random(40))
            ->appLogin($owner->email, self::PASSWORD, '192.0.2.201')
            ->assertTooManyRequests();
    }

    // ---------------------------------------------------------------------------------------
    // F19: /reset-password verrät nicht, ob ein Konto existiert
    // ---------------------------------------------------------------------------------------

    /**
     * @return array<string, string>
     */
    private function resetPayload(string $email, string $token): array
    {
        return [
            'token' => $token,
            'email' => $email,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ];
    }

    #[Test]
    public function reset_password_answers_identically_for_unknown_email_and_wrong_token(): void
    {
        $owner = $this->owner();

        $known = $this->postJson(route('password.update'), $this->resetPayload($owner->email, 'erfunden'))
            ->assertUnprocessable()
            ->json('errors.email');
        $unknown = $this->postJson(
            route('password.update'),
            $this->resetPayload('niemand-' . Str::random(6) . '@haus.example', 'erfunden')
        )
            ->assertUnprocessable()
            ->json('errors.email');

        $this->assertSame($known, $unknown);
        $this->assertSame([trans('passwords.token')], $unknown);
    }

    #[Test]
    public function reset_password_with_a_valid_token_still_sets_the_new_password(): void
    {
        $owner = $this->owner();
        $token = Password::broker()->createToken($owner);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $owner->email,
            'password' => 'Neues!Passw0rt#2027',
            'password_confirmation' => 'Neues!Passw0rt#2027',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('Neues!Passw0rt#2027', $owner->fresh()->password));
    }

    #[Test]
    public function reset_password_is_throttled_per_email_and_ip_without_locking_other_sources(): void
    {
        $email = 'drossel-' . Str::random(6) . '@haus.example';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
                ->postJson(route('password.update'), $this->resetPayload($email, 'erfunden'))
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->postJson(route('password.update'), $this->resetPayload($email, 'erfunden'))
            ->assertTooManyRequests();

        $this->withServerVariables(['REMOTE_ADDR' => self::OWNER_IP])
            ->postJson(route('password.update'), $this->resetPayload($email, 'erfunden'))
            ->assertUnprocessable();
    }
}
