<?php

namespace Artwork\Modules\ExternalUserManagement\Service;

use Artwork\Core\Validation\Rules\NotReservedUserEmail;
use Artwork\Modules\ExternalUserManagement\Exceptions\AmbiguousDirectoryIdentityException;
use Artwork\Modules\ExternalUserManagement\Exceptions\ExternalIdentityDeletedException;
use Artwork\Modules\ExternalUserManagement\Exceptions\IdentityLinkConflictException;
use Artwork\Modules\ExternalUserManagement\Exceptions\UnverifiedExternalEmailException;
use Artwork\Modules\ExternalUserManagement\Models\ExternalUserSource;
use Artwork\Modules\ExternalUserManagement\Repository\ExternalUserRepository;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Services\UserCredentialRevocationService;
use Artwork\Modules\User\Services\UserService;
use Artwork\Modules\User\Repositories\UserRepository;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Löst eine extern authentifizierte Identität (OIDC/LDAP) auf einen lokalen
 * artwork-User auf und legt bei Bedarf einen an – gemäß Spezifikation §3/§4:
 *
 *  1. Primär über auth_provider_id + Issuer.
 *  2. Erstverknüpfung über die E-Mail (bei OIDC nur mit verifiziertem Claim, bei LDAP nur, wenn das
 *     Verzeichnis die Adresse eindeutig einem Eintrag zuordnet; Admin-Konten nie).
 *  3. Sonst Provisionierung eines IdP-gebundenen Accounts mit Default-Rolle – bei OIDC nur mit
 *     verifizierter E-Mail oder wenn die Quelle den Adressen vertraut, und nie für Identitäten,
 *     deren artwork-Konto gelöscht wurde.
 *
 * Der lokale Datensatz inkl. aller Relationen, Rollen und Berechtigungen bleibt
 * erhalten – der IdP ersetzt ausschließlich die Credential-Prüfung.
 */
class IdentityResolutionService
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly AdminLockoutGuard $adminLockoutGuard,
        private readonly UserService $userService,
        private readonly ExternalUserRepository $externalUserRepository,
        private readonly UserCredentialRevocationService $credentialRevocationService,
        private readonly LdapService $ldapService,
    ) {
    }

    /**
     * @param array{first_name?: string, last_name?: string} $profile
     */
    public function resolveAndLink(
        ExternalUserSource $source,
        string $subjectId,
        ?string $email,
        bool $emailVerified,
        array $profile
    ): User {
        $provider = $source->providerKey();
        $issuer = $source->resolvedIssuer();

        // 1. Primärauflösung über den stabilen Subject-Identifier + Issuer.
        $user = $this->findByProviderIdentity($provider, $subjectId, $issuer);

        $mayAdoptEmail = $this->mayAdoptEmail($source, $provider, $emailVerified);

        if ($user !== null) {
            return $this->refreshProfile($user, $email, $profile, $mayAdoptEmail);
        }

        // 2. Erstverknüpfung über die E-Mail – bei OIDC nur mit verifiziertem Claim.
        if ($this->mayLinkByEmail($provider, $email, $emailVerified)) {
            $existing = $this->userRepository->getNewModelQuery()
                ->where('email', $email)
                ->first();

            if ($existing !== null) {
                return $this->linkExistingUser(
                    $source,
                    $existing,
                    $provider,
                    $subjectId,
                    $issuer,
                    $email,
                    $profile,
                    $mayAdoptEmail
                );
            }
        }

        // 3. Provisionierung eines neuen, direkt IdP-gebundenen Accounts.
        return $this->provision($source, $provider, $subjectId, $issuer, $email, $profile, $emailVerified);
    }

    private function assertMayProvision(
        ExternalUserSource $source,
        string $provider,
        string $subjectId,
        bool $emailVerified
    ): void {
        // Ohne verifizierte Adresse könnte ein fremder IdP-Account beliebige Adressen der
        // erlaubten Domains behaupten.
        if ($provider !== 'ldap' && !$emailVerified && !$source->trustsIdpEmail()) {
            throw new UnverifiedExternalEmailException(
                'Cannot provision an account from an unverified identity provider email.'
            );
        }

        // In artwork gelöschte Personen legt weder Sync noch Login wieder an.
        if ($this->externalUserRepository->identityBelongedToDeletedUser($source->id, $subjectId)) {
            throw new ExternalIdentityDeletedException(
                'The artwork account for this external identity was deleted.'
            );
        }
    }

    /**
     * Ob eine geänderte Adresse aus dem IdP in users.email übernommen werden darf. Ein unverifizierter
     * OIDC-Claim lässt sich am IdP oft selbst setzen; ohne diese Prüfung könnte sich ein Konto die Adresse
     * einer Kollegin aneignen. Wie bei der Provisionierung gilt er nur, wenn die Quelle den Adressen des
     * IdP ausdrücklich vertraut.
     */
    private function mayAdoptEmail(ExternalUserSource $source, string $provider, bool $emailVerified): bool
    {
        return $provider === 'ldap' || $emailVerified || $source->trustsIdpEmail();
    }

    private function findByProviderIdentity(string $provider, string $subjectId, ?string $issuer): ?User
    {
        return $this->userRepository->getNewModelQuery()
            ->where('auth_provider', $provider)
            ->where('auth_provider_id', $subjectId)
            ->where('auth_provider_issuer', $issuer)
            ->first();
    }

    private function mayLinkByEmail(string $provider, ?string $email, bool $emailVerified): bool
    {
        if ($email === null || $email === '') {
            return false;
        }

        // Ein unverifizierter OIDC-Claim darf nie auf einen bestehenden Account matchen.
        return $provider === 'ldap' || $emailVerified;
    }

    /**
     * @param array{first_name?: string, last_name?: string} $profile
     */
    private function linkExistingUser(
        ExternalUserSource $source,
        User $existing,
        string $provider,
        string $subjectId,
        ?string $issuer,
        ?string $email,
        array $profile,
        bool $mayAdoptEmail
    ): User {
        // Bereits an dieselbe Verbindung gebunden, nur mit neuem Subject → re-key.
        $sameConnection = $existing->isProvider($provider) && $existing->auth_provider_issuer === $issuer;

        if ($existing->isIdpBound() && !$sameConnection) {
            throw new IdentityLinkConflictException(
                'Email matches an account already bound to a different identity provider.'
            );
        }

        // Gilt auch für den Re-Key auf ein neues Subject derselben Verbindung.
        $this->adminLockoutGuard->assertMayLinkByEmail($existing, $provider);

        if ($provider === 'ldap') {
            $this->assertDirectoryBacksEmailLink($source, $existing, (string) $email, $sameConnection);
        }

        if (!$existing->isIdpBound()) {
            // Lokaler Account wird IdP-gebunden – Admin-Lockout verhindern.
            $this->adminLockoutGuard->assertNotLastLocalAdmin($existing);
        }

        // Ab der Verknüpfung gilt nur noch der IdP: wer das Konto bisher genutzt hat (z. B. nach einer
        // vorab auf die Verzeichnisadresse geänderten E-Mail), verliert Passwort, Sitzungen und Tokens.
        // Läuft auch beim Re-Key auf ein neues Subject derselben Verbindung.
        $this->credentialRevocationService->revokeAll($existing);

        $existing->auth_provider = $provider;
        $existing->auth_provider_id = $subjectId;
        $existing->auth_provider_issuer = $issuer;
        // Legacy-Felder additiv mitführen, damit der bestehende LDAP-Sync
        // und weitere Leser konsistent bleiben.
        $existing->ad_managed = true;
        $existing->ad_identifier = $subjectId;

        return $this->refreshProfile($existing, $email, $profile, $mayAdoptEmail);
    }

    /**
     * Zusätzliche Bedingung für jede Verknüpfung über das LDAP-Attribut mail: Das Verzeichnis muss die
     * Zuordnung eindeutig belegen. Wer die eigene Adresse auf die einer Kollegin ändert, erzeugt einen
     * zweiten Eintrag mit derselben Adresse; ein Re-Key setzt voraus, dass die bisher verknüpfte
     * Identität im Verzeichnis nicht mehr existiert (neu angelegter Eintrag, geänderter Identifier).
     *
     * @throws AmbiguousDirectoryIdentityException
     */
    private function assertDirectoryBacksEmailLink(
        ExternalUserSource $source,
        User $existing,
        string $email,
        bool $isRekey
    ): void {
        if ($this->ldapService->countEntriesWithEmail($source, $email) > 1) {
            throw new AmbiguousDirectoryIdentityException(
                'Several directory entries carry this email address; refusing to link an existing account.'
            );
        }

        $previousSubject = (string) $existing->auth_provider_id;

        if (
            $isRekey
            && $previousSubject !== ''
            && $this->ldapService->countEntriesWithIdentifier($source, $previousSubject, false, 1) > 0
        ) {
            throw new AmbiguousDirectoryIdentityException(
                'The directory identity this account is linked to still exists; refusing to re-key it by email.'
            );
        }
    }

    /**
     * @param array{first_name?: string, last_name?: string} $profile
     */
    private function provision(
        ExternalUserSource $source,
        string $provider,
        string $subjectId,
        ?string $issuer,
        ?string $email,
        array $profile,
        bool $emailVerified
    ): User {
        if ($email === null || $email === '') {
            throw new \InvalidArgumentException('Cannot provision an external user without an email address');
        }

        // An dieser Stelle konnte weder über den Subject-Identifier noch über eine
        // verifizierte E-Mail verknüpft werden. Existiert die E-Mail dennoch bereits,
        // handelt es sich um einen unverifizierten Übernahmeversuch – abweisen.
        if ($this->userRepository->getNewModelQuery()->where('email', $email)->exists()) {
            throw new IdentityLinkConflictException(
                'Cannot link an external identity to an existing account without a verified email address.'
            );
        }

        $this->assertMayProvision($source, $provider, $subjectId, $emailVerified);

        /** @var User $user */
        $user = $this->userRepository->getNewModelInstance();
        $user->fill([
            'first_name' => $profile['first_name'] ?? '',
            'last_name' => $profile['last_name'] ?? '',
            'email' => $email,
            'password' => Hash::make(Str::random(64)),
            // Beim SSO-Login die Browsersprache (Localization-Middleware), im LDAP-Sync die Instanzsprache
            'language' => app()->getLocale(),
            'opened_checklists' => [],
            'opened_areas' => [],
            'ad_managed' => true,
            'ad_identifier' => $subjectId,
        ]);
        $user->auth_provider = $provider;
        $user->auth_provider_id = $subjectId;
        $user->auth_provider_issuer = $issuer;
        $this->userRepository->save($user);

        // Ohne Kalendereinstellungen/-filter bricht u. a. der Projekt-Kalendertab ab, ohne
        // Benachrichtigungseinstellungen kommen keine Mails an – wie bei eingeladenen Konten anlegen.
        $this->userService->initializeAccountDefaults($user);

        $this->assignDefaultRole($user, $source);

        return $user;
    }

    private function assignDefaultRole(User $user, ExternalUserSource $source): void
    {
        $roleId = $source->defaultRoleId();

        if ($roleId === null) {
            return;
        }

        $role = Role::find($roleId);

        if ($role !== null) {
            $user->assignRole($role);
        }
    }

    /**
     * @param array{first_name?: string, last_name?: string} $profile
     */
    private function refreshProfile(User $user, ?string $email, array $profile, bool $mayAdoptEmail): User
    {
        $firstName = $profile['first_name'] ?? '';
        $lastName = $profile['last_name'] ?? '';

        if ($firstName !== '') {
            $user->first_name = $firstName;
        }

        if ($lastName !== '') {
            $user->last_name = $lastName;
        }

        // E-Mail nur übernehmen, wenn der Claim vertrauenswürdig ist, die Adresse nicht reserviert ist und
        // kein anderes Konto sie bereits nutzt (sonst stirbt der Save an users_email_unique mit 500).
        if (
            $mayAdoptEmail
            && $email !== null
            && $email !== ''
            && !NotReservedUserEmail::isReserved($email)
            && !$this->userRepository->getNewModelQuery()
                ->where('email', $email)
                ->whereKeyNot($user->getKey())
                ->exists()
        ) {
            $user->email = $email;
        }

        $this->userRepository->save($user);

        return $user;
    }
}
