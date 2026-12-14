<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Services\AppCrmService;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Services\CrmContactFileService;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AppCrmFileController extends Controller
{
    public function __construct(
        private readonly AppCrmService $crm,
        private readonly CrmContactFileService $files,
    ) {
    }

    /**
     * Streams the file of a contact's upload property for a short-lived signed URL (AppCrmService::contact), opened
     * in a browser without the API token. The signed-in user id lets the download re-check the CRM access and the
     * property group's visibility, which may have changed since the link was issued.
     */
    public function __invoke(Request $request, CrmContact $crmContact, CrmProperty $crmProperty): StreamedResponse
    {
        $user = User::query()->find($request->integer('user'));
        abort_if(
            $user === null || $user->isDeactivated() || !$this->crm->canSeeProperty($user, $crmProperty),
            403
        );

        return $this->files->download($crmContact, $crmProperty, inline: true);
    }
}
