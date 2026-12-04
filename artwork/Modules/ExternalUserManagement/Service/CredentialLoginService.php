<?php

namespace Artwork\Modules\ExternalUserManagement\Service;

use Artwork\Modules\ExternalUserManagement\Api\LdapApi;
use Artwork\Modules\ExternalUserManagement\Exceptions\AdminLockoutException;
use Artwork\Modules\ExternalUserManagement\Exceptions\AmbiguousDirectoryIdentityException;
use Artwork\Modules\ExternalUserManagement\Exceptions\IdentityLinkConflictException;
use Artwork\Modules\ExternalUserManagement\Exceptions\LdapAuthenticationFailedException;
use Artwork\Modules\ExternalUserManagement\Models\ExternalUserSource;
use Artwork\Modules\ExternalUserManagement\Repository\ExternalUserSourceRepository;
use Artwork\Modules\User\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Einziger Credential-Pfad des Passwortformulars. Trennt drei Fälle:
 *
 *  - lokale Accounts prüfen ihren lokalen Passwort-Hash,
 *  - OIDC-gebundene Accounts sind am Passwortformular gesperrt (nur SSO-Button) und
 *    scheitern dort wie ein falsches Passwort,
 *  - LDAP-Accounts (bekannt oder neu) verifizieren per Bind gegen das Directory.
 *
 * Ein lokaler Account, dessen Passwort nicht passt, kann per erfolgreichem
 * LDAP-Bind erstverknüpft werden (Erstverknüpfung über E-Mail).
 */
class CredentialLoginService
{
    /**
     * Fester bcrypt-Hash (cost 12), gegen den bei unbekannter E-Mail geprüft wird, damit die
     * Antwortzeit nicht verrät, ob ein Konto existiert (Timing-Enumeration).
     */
    private const DUMMY_PASSWORD_HASH = '$2y$12$OmzO7wJLOcrYilzWUl9R8OKTo3i85UszCZj7nyvc5Li8/lDr0HPPK';

    public function __construct(
        private readonly ExternalUserSourceRepository $sourceRepository,
        private readonly LdapService $ldapService,
        private readonly IdentityResolutionService $identityResolutionService,
        private readonly ExternalUserService $externalUserService,
        private readonly ExternalUserGroupMappingService $groupMappingService,
        private readonly AdminLockoutGuard $adminLockoutGuard,
    ) {
    }

    /**
     * @throws ValidationException wenn das Konto deaktiviert ist (erst nach erfolgreicher Prüfung).
     */
    public function attempt(string $email, string $password): ?User
    {
        $user = $this->attemptCredentials($email, $password);

        // Erst nach erfolgreicher Prüfung melden – sonst verriete die Meldung, dass das Konto existiert.
        if ($user !== null && $user->isDeactivated()) {
            throw ValidationException::withMessages([
                'email' => __('flash-messages.user.error.account_deactivated'),
            ]);
        }

        return $user;
    }

    private function attemptCredentials(string $email, string $password): ?User
    {
        $email = trim($email);

        if ($email === '' || $password === '') {
            return null;
        }

        $user = User::query()->where('email', $email)->first();

        // Die Spalte vergleicht akzentunabhängig ("ánna@" trifft "anna@"). Als Treffer zählt nur
        // dieselbe Adresse, Groß-/Kleinschreibung bleibt egal.
        if ($user !== null && !LoginAccountKey::sameAddress((string) $user->email, $email)) {
            $user = null;
        }

        // OIDC-Accounts melden sich ausschließlich über den SSO-Button an. Am Passwortformular
        // scheitern sie wie jeder andere Fehlversuch (gleiche Meldung, gleicher Hash-Aufwand): eine
        // eigene Meldung verriete jedem, dass zu dieser Adresse ein SSO-Konto existiert. Den Hinweis
        // auf den SSO-Button zeigt die Login-Seite bei jedem Fehlversuch, wenn SSO aktiv ist.
        if ($user !== null && $user->isProvider('oidc')) {
            Hash::check($password, self::DUMMY_PASSWORD_HASH);

            return null;
        }

        // Lokale Admins nicht gegen das Verzeichnis prüfen: sie werden nicht per E-Mail an LDAP
        // gebunden, ein Bind würde sonst den lokalen Login unterdrücken bzw. nie zum Ziel führen.
        if ($user !== null && $this->adminLockoutGuard->keepsLocalLogin($user)) {
            return $this->attemptLocal($user, $password);
        }

        // Zuerst den IdP prüfen: Existiert der Nutzer in einer aktiven LDAP-Quelle,
        // zählt ausschließlich der IdP – der lokale Passwort-Login greift dann nicht,
        // auch nicht bei falschem Passwort.
        $existsInIdp = false;
        $idpUser = $this->tryLdap($email, $password, $existsInIdp);

        if ($idpUser !== null) {
            return $idpUser;
        }

        if ($existsInIdp) {
            // Im Verzeichnis vorhanden, aber Bind/Domain fehlgeschlagen → abgelehnt.
            return null;
        }

        // Nicht im IdP → ganz normaler lokaler Login (Standardverhalten).
        return $this->attemptLocal($user, $password);
    }

    private function attemptLocal(?User $user, string $password): ?User
    {
        if ($user === null || $user->password === null || $user->password === '') {
            // Gleicher Rechenaufwand wie bei bekanntem Konto, Ergebnis wird verworfen.
            Hash::check($password, self::DUMMY_PASSWORD_HASH);

            return null;
        }

        if (Hash::check($password, $user->password)) {
            return $user;
        }

        return null;
    }

    /**
     * Prüft den Login gegen die aktiven LDAP-Quellen.
     *
     * @param bool $existsInIdp wird auf true gesetzt, sobald der Nutzer in einer
     *        Quelle gefunden wurde – unabhängig davon, ob die Authentifizierung
     *        gelang. Der Aufrufer unterdrückt dann den lokalen Fallback.
     */
    private function tryLdap(string $email, string $password, bool &$existsInIdp): ?User
    {
        foreach ($this->sourceRepository->getAllActiveLdapSources() as $source) {
            /** @var ExternalUserSource $source */
            try {
                $profile = $this->ldapService->authenticateAndFetch($source, $email, $password);
            } catch (LdapAuthenticationFailedException $e) {
                // Nutzer existiert im Verzeichnis, Passwort ist falsch → nur IdP zählt.
                $existsInIdp = true;

                return null;
            } catch (\Throwable $e) {
                // Eine nicht erreichbare/fehlkonfigurierte Quelle darf den Login
                // nicht abbrechen – nächste aktive Quelle versuchen.
                report($e);
                continue;
            }

            if ($profile === null || empty($profile['identifier'])) {
                // In dieser Quelle nicht gefunden.
                continue;
            }

            // Ab hier existiert der Nutzer im IdP und wurde authentifiziert.
            $existsInIdp = true;
            $resolvedEmail = $profile['email'] ?? $email;

            if (!$source->allowsEmailDomain($resolvedEmail, true)) {
                return null;
            }

            try {
                if ($this->identifierIsAmbiguous($source, (string) $profile['identifier'])) {
                    return null;
                }

                $user = $this->identityResolutionService->resolveAndLink(
                    $source,
                    (string) $profile['identifier'],
                    $resolvedEmail,
                    true,
                    [
                        'first_name' => $profile['first_name'] ?? '',
                        'last_name' => $profile['last_name'] ?? '',
                    ]
                );

                $this->syncGroupsAfterLogin($source, $user, $profile);

                return $user;
            } catch (AdminLockoutException $e) {
                // Der letzte lokale Admin darf nicht ans Directory gebunden werden.
                // Das Konto muss lokal bleiben → lokalen Passwort-Fallback zulassen,
                // sonst wäre genau dieser Account komplett ausgesperrt.
                report($e);
                $existsInIdp = false;

                return null;
            } catch (AmbiguousDirectoryIdentityException $e) {
                // Das Verzeichnis belegt die Zuordnung per E-Mail nicht eindeutig: nicht verknüpfen. Ein
                // noch lokales Konto behält seinen lokalen Login, sonst wäre es ausgesperrt.
                Log::warning('LDAP login did not link an account by email: ' . $e->getMessage(), [
                    'source_id' => $source->id,
                ]);
                $existsInIdp = false;

                return null;
            } catch (IdentityLinkConflictException $e) {
                // E-Mail gehört zu einem Konto, das an eine andere Quelle gebunden
                // ist → Login ablehnen statt 500.
                report($e);

                return null;
            } catch (\Throwable $e) {
                // Verknüpfung/Sync fehlgeschlagen (z. B. E-Mail-Unique-Kollision)
                // → Login ablehnen statt 500.
                report($e);

                return null;
            }
        }

        return null;
    }

    /**
     * Ob ein änderbarer Identifier (mail, uid, sAMAccountName, userPrincipalName) im Verzeichnis mehrfach
     * vorkommt. Dann ließe sich ein fremdes, schon verknüpftes Konto übernehmen, indem man das Attribut am
     * eigenen Eintrag auf den Wert der Kollegin setzt: Die Anmeldung wird abgelehnt und protokolliert.
     */
    private function identifierIsAmbiguous(ExternalUserSource $source, string $identifier): bool
    {
        if (!LdapApi::hasMutableIdentifier($source->config ?? [])) {
            return false;
        }

        if ($this->ldapService->countEntriesWithIdentifier($source, $identifier) <= 1) {
            return false;
        }

        Log::warning('LDAP login refused: the identifier attribute value is not unique in the directory.', [
            'source_id' => $source->id,
            'identifier_attribute' => LdapApi::identifierAttribute($source->config ?? []),
        ]);

        return true;
    }

    /**
     * Wendet die Gruppen-Mappings direkt beim interaktiven Login an, statt auf den
     * nächsten 30-Minuten-Sync zu warten – die Gruppen liegen im Bind-Profil bereits
     * vor. Ein Fehler hier darf den bereits authentifizierten Login nicht abbrechen.
     *
     * @param array<string, mixed> $profile
     */
    private function syncGroupsAfterLogin(ExternalUserSource $source, User $user, array $profile): void
    {
        try {
            $this->externalUserService->findOrCreateExternalUser(
                $source,
                (string) $profile['identifier'],
                $profile['meta_data'] ?? [],
                $user
            );

            $this->externalUserService->syncUserGroups(
                $source,
                $user,
                $profile['groups'] ?? [],
                $this->groupMappingService
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
