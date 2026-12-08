<?php

namespace Artwork\Modules\Crm\Http\Requests;

use Artwork\Modules\Crm\Exceptions\MirroredCrmContactException;
use Artwork\Modules\Crm\Models\CrmContact;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A change to an existing contact (its fields, profile image or upload properties), for the web and the app alike.
 * Mirrored contacts stay read-only.
 */
abstract class ExistingCrmContactRequest extends CrmContactRequest
{
    public function authorize(): bool
    {
        if ($this->contact()->isMirrored()) {
            throw new MirroredCrmContactException();
        }

        return true;
    }

    public function contact(): CrmContact
    {
        $contact = $this->route('crmContact');
        if (!$contact instanceof CrmContact) {
            throw new NotFoundHttpException();
        }

        return $contact;
    }
}
