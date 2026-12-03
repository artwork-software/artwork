<?php

namespace Artwork\Modules\ExternalAccess\Exceptions;

use DomainException;

/**
 * Die prüfende Person dürfte die Änderung intern nicht selbst vornehmen. DomainException, damit die
 * Prüfseite mit Hinweis zurückleitet statt mit 403 abzubrechen.
 */
class ReviewerMayNotApplyChangeException extends DomainException
{
    public static function make(): self
    {
        return new self(
            'You are not allowed to change these contact details yourself. '
            . 'Please ask a person with edit rights or an administrator to approve.'
        );
    }
}
