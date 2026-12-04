<?php

namespace Artwork\Modules\ExternalUserManagement\Service;

use Artwork\Modules\ExternalUserManagement\Api\LdapApi;
use Artwork\Modules\ExternalUserManagement\Models\ExternalUserSource;
use Illuminate\Support\Collection;

class LdapService
{
    public function __construct(
        private readonly LdapApi $ldapApi
    ) {
    }

    public function testConnection(ExternalUserSource $source): bool
    {
        return $this->ldapApi->testConnection($source);
    }

    public function fetchUsers(ExternalUserSource $source): Collection
    {
        return $this->ldapApi->fetchUsers($source);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function previewUsers(ExternalUserSource $source, int $limit = 3): array
    {
        return $this->ldapApi->previewUsers($source, $limit);
    }

    public function fetchUserGroups(
        ExternalUserSource $source,
        string $userIdentifier,
        bool $includeNested = true
    ): array {
        return $this->ldapApi->fetchUserGroups($source, $userIdentifier, $includeNested);
    }

    /**
     * Wie viele Verzeichniseinträge (höchstens $limit) das konfigurierte Identifier-Attribut mit diesem
     * Wert tragen.
     */
    public function countEntriesWithIdentifier(
        ExternalUserSource $source,
        string $identifier,
        bool $withinUserFilter = true,
        int $limit = 2
    ): int {
        return $this->ldapApi->countEntriesWithIdentifier($source, $identifier, $withinUserFilter, $limit);
    }

    /**
     * Wie viele Verzeichniseinträge unter dem user_filter (höchstens $limit) diese Adresse tragen.
     */
    public function countEntriesWithEmail(ExternalUserSource $source, string $email, int $limit = 2): int
    {
        return $this->ldapApi->countEntriesWithEmail($source, $email, $limit);
    }

    public function authenticate(ExternalUserSource $source, string $username, string $password): bool
    {
        return $this->ldapApi->authenticate($source, $username, $password);
    }

    /**
     * Verifiziert die Credentials per Bind und liefert bei Erfolg das
     * normalisierte Nutzerprofil (inkl. stabilem Identifier) zurück, sonst null.
     *
     * @return array<string, mixed>|null
     */
    public function authenticateAndFetch(ExternalUserSource $source, string $username, string $password): ?array
    {
        return $this->ldapApi->authenticateAndFetch($source, $username, $password);
    }
}
