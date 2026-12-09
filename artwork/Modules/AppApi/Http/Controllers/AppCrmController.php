<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Http\Requests\AppCrmContactsRequest;
use Artwork\Modules\AppApi\Services\AppCrmService;
use Artwork\Modules\Crm\Exceptions\MirroredCrmContactException;
use Artwork\Modules\Crm\Http\Requests\CrmContactRequest;
use Artwork\Modules\Crm\Http\Requests\CrmPropertyFileRequest;
use Artwork\Modules\Crm\Http\Requests\StoreCrmContactRequest;
use Artwork\Modules\Crm\Http\Requests\UpdateCrmContactRequest;
use Artwork\Modules\Crm\Http\Requests\UpdateCrmProfileImageRequest;
use Artwork\Modules\Crm\Http\Requests\UploadCrmPropertyFileRequest;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Services\CrmContactFileService;
use Artwork\Modules\Crm\Services\CrmContactService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The CRM contacts with the web's requests and services (CrmContactController): the same validation, property
 * group rights, read-only mirrored contacts, profile image and property files, and deleting (to the trash) for the
 * CRM management only.
 */
class AppCrmController extends Controller
{
    private const PER_PAGE = 30;

    public function __construct(
        private readonly AppCrmService $crm,
        private readonly CrmContactService $contacts,
        private readonly CrmContactFileService $files,
    ) {
    }

    public function types(Request $request): JsonResponse
    {
        return response()->json($this->crm->types($request->user()));
    }

    public function index(AppCrmContactsRequest $request): JsonResponse
    {
        return response()->json($this->crm->contactPage(
            $request->user(),
            $request->contactType(),
            $request->search(),
            $request->filters(),
            self::PER_PAGE,
        ));
    }

    public function show(Request $request, CrmContact $crmContact): JsonResponse
    {
        return response()->json(['contact' => $this->crm->contact($request->user(), $crmContact)]);
    }

    public function store(StoreCrmContactRequest $request): JsonResponse
    {
        $contact = $this->contacts->store($request->validated(), $request->propertyValues());

        return $this->contactResponse($request, $contact, 201);
    }

    public function update(UpdateCrmContactRequest $request, CrmContact $crmContact): JsonResponse
    {
        $contact = $this->contacts->update($crmContact, $request->validated(), $request->propertyValues());

        return $this->contactResponse($request, $contact);
    }

    public function storeProfileImage(UpdateCrmProfileImageRequest $request, CrmContact $crmContact): JsonResponse
    {
        $this->files->replaceProfileImage($crmContact, $request->uploadedFile('profile_image'));

        return $this->contactResponse($request, $crmContact);
    }

    public function storePropertyFile(UploadCrmPropertyFileRequest $request, CrmContact $crmContact): JsonResponse
    {
        $this->files->replacePropertyFile($crmContact, $request->property(), $request->uploadedFile('file'));

        return $this->contactResponse($request, $crmContact);
    }

    public function destroyPropertyFile(CrmPropertyFileRequest $request, CrmContact $crmContact): JsonResponse
    {
        $this->files->removePropertyFile($crmContact, $request->property());

        return $this->contactResponse($request, $crmContact);
    }

    public function destroy(CrmContact $crmContact): Response
    {
        if ($crmContact->isMirrored()) {
            throw new MirroredCrmContactException();
        }

        $this->contacts->destroy($crmContact);

        return response()->noContent();
    }

    private function contactResponse(CrmContactRequest $request, CrmContact $contact, int $status = 200): JsonResponse
    {
        return response()->json(
            ['contact' => $this->crm->contact($request->user(), $contact, $request->visibleGroups())],
            $status,
        );
    }
}
