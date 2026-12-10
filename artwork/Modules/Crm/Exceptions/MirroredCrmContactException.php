<?php

namespace Artwork\Modules\Crm\Exceptions;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Mirrored contacts (CrmSystemContactTypeEnum::mirroredSlugs) change only through the profile they come from. */
class MirroredCrmContactException extends AccessDeniedHttpException
{
    public function __construct()
    {
        parent::__construct('Gespiegelte Kontakte können nur über das jeweilige Profil geändert werden.');
    }
}
