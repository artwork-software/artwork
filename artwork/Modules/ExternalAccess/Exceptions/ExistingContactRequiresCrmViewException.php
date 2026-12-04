<?php

namespace Artwork\Modules\ExternalAccess\Exceptions;

class ExistingContactRequiresCrmViewException extends ExternalAccessException
{
    public static function make(): self
    {
        return new self(
            'This email address belongs to an existing contact. Only persons with access to the CRM can invite it.'
        );
    }
}
