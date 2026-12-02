<?php

namespace Artwork\Modules\ExternalUserManagement\Exceptions;

/**
 * Wird geworfen, wenn eine LDAP-Identität per E-Mail mit einem bestehenden Konto verknüpft oder auf ein
 * neues Subject umgeschlüsselt werden soll, das Verzeichnis die Zuordnung aber nicht eindeutig belegt:
 * mehrere Einträge tragen dieselbe Adresse, oder die bisher verknüpfte Identität existiert noch.
 * Das mail-Attribut ist in vielen Verzeichnissen selbst schreibbar; eine solche Zuordnung wäre eine
 * Kontoübernahme.
 */
class AmbiguousDirectoryIdentityException extends IdentityLinkConflictException
{
}
