<?php

namespace Artwork\Modules\ExternalUserManagement\Service;

use Artwork\Core\Mail\MailService;
use Artwork\Modules\ExternalUserManagement\Exceptions\AdminLockoutException;
use Artwork\Modules\ExternalUserManagement\Exceptions\AmbiguousDirectoryIdentityException;
use Artwork\Modules\ExternalUserManagement\Exceptions\ExternalIdentityDeletedException;
use Artwork\Modules\ExternalUserManagement\Models\ExternalUserSource;
use Illuminate\Support\Facades\DB;

class ExternalUserSyncService
{
    public function __construct(
        private readonly LdapService $ldapService,
        private readonly ExternalUserService $externalUserService,
        private readonly ExternalUserGroupMappingService $groupMappingService,
        private readonly MailService $mailService
    ) {
    }

    /**
     * Synchronize a single LDAP source.
     *
     * @param callable|null $log Optional callback receiving progress lines (level, message).
     * @return array{total:int, synced:int, skipped:int}
     */
    public function syncSource(ExternalUserSource $source, ?callable $log = null): array
    {
        $notify = static function (string $level, string $message) use ($log): void {
            if ($log !== null) {
                $log($level, $message);
            }
        };

        $ldapUsers = $this->ldapService->fetchUsers($source);

        if ($ldapUsers->isEmpty()) {
            $notify('warn', "No users found for source: {$source->name}");
            $this->rememberSyncTime($source);

            return ['total' => 0, 'synced' => 0, 'skipped' => 0];
        }

        $total = $ldapUsers->count();
        $synced = 0;
        $skipped = 0;
        $notify('info', "Found {$total} users in LDAP");

        // Teilen sich mehrere Einträge denselben Identifier (bei änderbaren Attributen wie mail möglich),
        // ist die Zuordnung zum Konto nicht eindeutig: keinen davon übernehmen.
        $identifierCounts = $ldapUsers
            ->map(static fn (array $ldapUser): string => mb_strtolower((string) ($ldapUser['identifier'] ?? '')))
            ->filter(static fn (string $identifier): bool => $identifier !== '')
            ->countBy();

        foreach ($ldapUsers as $ldapUser) {
            if (empty($ldapUser['identifier'])) {
                $skipped++;
                $notify('warn', 'Skipping user without identifier (dn: ' .
                    ($ldapUser['meta_data']['distinguished_name'] ?? 'unknown') . ')');
                continue;
            }

            if (($identifierCounts[mb_strtolower((string) $ldapUser['identifier'])] ?? 0) > 1) {
                $skipped++;
                $notify('warn', "Skipping user {$ldapUser['identifier']}: identifier is not unique in the directory");
                continue;
            }

            // Gleiche Regel wie beim LDAP-Login: ohne eingetragene Allowlist ist jede Domain erlaubt.
            if (!$source->allowsEmailDomain($ldapUser['email'] ?? null, true)) {
                $skipped++;
                $notify('info', "Skipping user {$ldapUser['identifier']}: email domain not allowed");
                continue;
            }

            try {
                $this->syncUser($source, $ldapUser);
                $synced++;
            } catch (ExternalIdentityDeletedException) {
                $skipped++;
                $notify('info', "Skipping user {$ldapUser['identifier']}: account was deleted in artwork");
            } catch (AmbiguousDirectoryIdentityException) {
                $skipped++;
                $notify('warn', "Skipping user {$ldapUser['identifier']}: email link is not unique in the directory");
            } catch (AdminLockoutException) {
                // Lokale Admin-Konten werden nicht per E-Mail an das Verzeichnis gebunden.
                $skipped++;
                $notify('info', "Skipping user {$ldapUser['identifier']}: matches a local admin account");
            } catch (\InvalidArgumentException $e) {
                // Erwartete Exception: User ohne E-Mail wird übersprungen
                $skipped++;
                $notify('warn', "Skipping user {$ldapUser['identifier']}: {$e->getMessage()}");
            } catch (\Throwable $e) {
                // Ein fehlgeschlagener User darf nicht den restlichen Lauf abbrechen
                // (sonst stoppt z. B. ein einzelner DB-/Mail-Fehler den 30-Minuten-Sync komplett)
                report($e);
                $skipped++;
                $notify('error', "Failed to sync user {$ldapUser['identifier']}");
            }
        }

        $notify('info', "Successfully synced source: {$source->name}");
        $this->rememberSyncTime($source);

        return ['total' => $total, 'synced' => $synced, 'skipped' => $skipped];
    }

    /**
     * Hält den Zeitpunkt des durchgelaufenen Abgleichs an der Quelle fest (Anzeige „Letzter Abgleich“).
     * Ein Fehler dabei darf den Abgleich selbst nie scheitern lassen.
     */
    private function rememberSyncTime(ExternalUserSource $source): void
    {
        try {
            ExternalUserSource::query()
                ->whereKey($source->getKey())
                ->toBase()
                ->update(['last_synced_at' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function syncUser(ExternalUserSource $source, array $ldapUser): void
    {
        DB::transaction(function () use ($source, $ldapUser): void {
            $identifier = $ldapUser['identifier'];
            $groups = $ldapUser['groups'] ?? [];

            $user = $this->externalUserService->findOrCreateUser($source, $ldapUser, $identifier);

            if (!$user->ad_managed) {
                return;
            }

            $externalUser = $this->externalUserService->findOrCreateExternalUser(
                $source,
                $identifier,
                $ldapUser,
                $user
            );

            $this->externalUserService->syncUserGroups($source, $user, $groups, $this->groupMappingService);

            // Beim ersten Import einmalig eine Willkommens-Mail senden (Anmeldung mit den
            // Verzeichnis-Zugangsdaten – kein Passwort-Reset, der Account ist IdP-gebunden).
            // Das Flag wird atomar mit dem Import gesetzt; der Versand erfolgt erst nach
            // erfolgreichem Commit, damit die Mail bei einem Rollback nicht rausgeht.
            if ($externalUser->import_notification_sent_at === null && !empty($user->email)) {
                $externalUser->forceFill(['import_notification_sent_at' => now()])->save();

                DB::afterCommit(function () use ($externalUser, $user): void {
                    try {
                        $this->mailService->sendExternalUserImported($user, $externalUser);
                    } catch (\Throwable $e) {
                        // Mail-Fehler (z. B. SMTP down) darf den Sync nicht abbrechen und die
                        // Willkommens-Mail nicht dauerhaft verlieren: Flag zurücksetzen,
                        // damit der nächste Lauf den Versand erneut versucht
                        report($e);
                        $externalUser->forceFill(['import_notification_sent_at' => null])->save();
                    }
                });
            }
        });
    }
}
