<?php

namespace Artwork\Modules\Crm\Http\Controllers;

use Artwork\Core\FileHandling\Upload\SafeUploadFile;
use App\Http\Controllers\Controller;
use Artwork\Core\FileHandling\Download\PrivateFileResponse;
use Artwork\Core\FileHandling\Naming\StoredFileName;
use Artwork\Modules\Accommodation\Models\AccommodationRoomType;
use Artwork\Modules\Crm\Enums\CrmPropertyTypeEnum;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Rules\SafeCrmLinkValue;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Services\CrmContactService;
use Artwork\Modules\Crm\Services\CrmPropertyFileService;
use Artwork\Modules\Crm\Services\CrmPropertyGroupService;
use Artwork\Modules\Crm\Support\CrmPropertyValueValidator;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CrmContactController extends Controller
{
    public function __construct(
        private readonly CrmContactService $contactService,
        private readonly CrmPropertyGroupService $propertyGroupService,
        private readonly CrmPropertyFileService $propertyFileService,
        private readonly CrmPropertyValueValidator $propertyValueValidator,
    ) {
    }

    private function abortIfMirrored(CrmContact $crmContact): void
    {
        if (CrmSystemContactTypeEnum::isMirrored($crmContact->contactType?->slug)) {
            abort(403, 'Gespiegelte Kontakte können nur über das jeweilige Profil geändert werden.');
        }
    }

    public function search(Request $request): JsonResponse
    {
        $typeId = $request->integer('type_id') ?: null;

        // Alternativ zur type_id kann der stabile Slug (z.B. "artist") übergeben werden.
        if ($typeId === null && ($typeSlug = $request->string('type_slug')->toString()) !== '') {
            $typeId = CrmContactType::query()->where('slug', $typeSlug)->value('id');

            if ($typeId === null) {
                return response()->json([]);
            }
        }

        $user = auth()->user();
        $deptIds = $user->departments?->pluck('id')->toArray() ?? [];
        $isCrmManager = $user->can(PermissionEnum::CRM_MANAGER->value);

        // Nur in Eigenschaften suchen, die die Person sehen darf; sonst verrät die Trefferliste
        // Werte vertraulicher Gruppen.
        $visiblePropertyIds = array_map(
            'intval',
            $this->propertyGroupService->getVisiblePropertyIds($user->id, $deptIds, $isCrmManager)
        );

        $contacts = $this->contactService->searchForLinking(
            $request->get('search'),
            $typeId,
            20,
            $visiblePropertyIds
        );

        return response()->json($contacts->map(fn ($c) => [
            'id' => $c->id,
            'display_name' => $c->display_name,
            'profile_photo_url' => $c->profile_photo_url,
            'contact_type' => $c->contactType ? [
                'id' => $c->contactType->id,
                'name' => $c->contactType->name,
                'slug' => $c->contactType->slug,
                'color' => $c->contactType->color,
            ] : null,
        ]));
    }

    /**
     * Liefert die Anlage-Maske für einen Kontakttyp: alle für den aktuellen User
     * editierbaren Properties des Typs, gruppiert nach Property-Gruppen.
     * Upload-Felder sind ausgenommen (brauchen einen bestehenden Kontakt).
     */
    public function createMask(Request $request): JsonResponse
    {
        $typeSlug = $request->string('type_slug')->toString();
        $contactType = CrmContactType::query()
            ->where('slug', $typeSlug)
            ->with('properties')
            ->firstOrFail();

        $user = auth()->user();
        $deptIds = $user->departments?->pluck('id')->toArray() ?? [];
        $isCrmManager = $user->can(PermissionEnum::CRM_MANAGER->value);

        $editablePropertyIds = array_flip(
            $this->propertyGroupService->getEditablePropertyIds($user->id, $deptIds, $isCrmManager)
        );
        $typeProperties = $contactType->properties->keyBy('id');

        $groups = $this->propertyGroupService->getVisibleForUser($user->id, $deptIds, $isCrmManager);
        $groups->loadMissing('properties');

        $maskGroups = $groups
            ->map(function ($group) use ($editablePropertyIds, $typeProperties) {
                $properties = $group->properties
                    ->filter(fn ($property) => isset($editablePropertyIds[$property->id])
                        && $typeProperties->has($property->id)
                        && $property->type !== CrmPropertyTypeEnum::UPLOAD)
                    ->sortBy(fn ($property) => $typeProperties[$property->id]->pivot->sort_order ?? 0)
                    ->values()
                    ->map(fn ($property) => [
                        'id' => $property->id,
                        'name' => $property->name,
                        'type' => $property->type,
                        'select_values' => $property->select_values,
                        'multiselect_display' => $property->multiselect_display,
                        'tooltip_text' => $property->tooltip_text,
                        'is_required' => (bool) ($typeProperties[$property->id]->pivot->is_required ?? false),
                    ]);

                return [
                    'id' => $group->id,
                    'name' => $group->name,
                    'icon' => $group->icon,
                    'properties' => $properties,
                    // Gruppen-Reihenfolge des Typs (kleinste Pivot-sort_order der Gruppe)
                    'sort_order' => $properties
                        ->map(fn ($property) => $typeProperties[$property['id']]->pivot->sort_order ?? 0)
                        ->min() ?? 0,
                ];
            })
            ->filter(fn ($group) => count($group['properties']) > 0)
            ->sortBy('sort_order')
            ->values();

        return response()->json([
            'contact_type' => [
                'id' => $contactType->id,
                'name' => $contactType->name,
                'slug' => $contactType->slug,
            ],
            'groups' => $maskGroups,
        ]);
    }

    /**
     * Schlanke Tooltip-Daten (Gegenstück zu UserController::tooltipInfo) —
     * liefert nur Basisdaten + Kontaktfelder aus für den User sichtbaren Gruppen.
     */
    public function tooltipInfo(CrmContact $crmContact): JsonResponse
    {
        $crmContact->load(['contactType', 'propertyValues.property.group']);

        $user = auth()->user();
        $deptIds = $user->departments?->pluck('id')->toArray() ?? [];
        $isCrmManager = $user->can(PermissionEnum::CRM_MANAGER->value);

        $groups = $this->propertyGroupService->getVisibleForUser($user->id, $deptIds, $isCrmManager);
        $groups->loadMissing('properties');
        $visiblePropertyIds = $groups->flatMap(fn ($g) => $g->properties)->pluck('id')->all();

        $visibleValue = static function (string $propertyName) use ($crmContact, $visiblePropertyIds): ?string {
            return $crmContact->propertyValues
                ->first(
                    static fn ($propertyValue) => $propertyValue->property?->name === $propertyName
                        && in_array($propertyValue->crm_property_id, $visiblePropertyIds, true)
                )?->value;
        };

        return response()->json([
            'id' => $crmContact->id,
            'display_name' => $crmContact->display_name,
            'profile_photo_url' => $crmContact->profile_photo_url,
            'contact_type' => $crmContact->contactType ? [
                'id' => $crmContact->contactType->id,
                'name' => $crmContact->contactType->name,
                'slug' => $crmContact->contactType->slug,
                'color' => $crmContact->contactType->color,
                'icon' => $crmContact->contactType->icon,
            ] : null,
            'email' => $visibleValue('Email'),
            'phone_number' => $visibleValue('Telefon'),
            'city' => $visibleValue('Stadt'),
        ]);
    }

    public function getData(CrmContact $crmContact): JsonResponse
    {
        $crmContact->load(['contactType.properties', 'propertyValues.property.group']);

        $user = auth()->user();
        $deptIds = $user->departments?->pluck('id')->toArray() ?? [];
        $isCrmManager = $user->can(PermissionEnum::CRM_MANAGER->value);

        $groups = $this->propertyGroupService->getVisibleForUser($user->id, $deptIds, $isCrmManager);
        $groups->loadMissing('properties');
        $this->propertyGroupService->annotateEditPermissions($groups, $user->id, $deptIds, $isCrmManager);

        // Filter property values to only include those from visible groups
        $visiblePropertyIds = $groups->flatMap(fn ($g) => $g->properties)->pluck('id')->toArray();
        $crmContact->setRelation(
            'propertyValues',
            $crmContact->propertyValues->whereIn('crm_property_id', $visiblePropertyIds)->values()
        );

        return response()->json([
            'contact' => $crmContact,
            'propertyGroups' => $groups,
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'crm_contact_type_id' => ['required', 'integer', CrmContactType::writableExistsRule()],
            'display_name' => 'required|string|max:255',
            // Kein freier Bildpfad: das Profilbild kommt nur über den Upload-Endpunkt (sonst Verweis
            // auf beliebige Dateien der public-Disk).
            'is_active' => 'boolean',
            'property_values' => 'array',
            'property_values.*' => ['nullable', new SafeCrmLinkValue()],
        ]);

        $propertyValues = $validated['property_values'] ?? [];
        $this->authorizePropertyEdits(array_keys($propertyValues));
        $this->propertyValueValidator->validate(
            CrmContactType::query()->findOrFail($validated['crm_contact_type_id']),
            $propertyValues,
            $this->editablePropertyIds()
        );

        $contact = $this->contactService->store(
            $validated,
            $propertyValues
        );

        // JSON-Clients (z.B. "Neue Künstler*in anlegen & verknüpfen" im Projekt)
        // brauchen den Kontakt direkt zurück statt eines Redirects
        if ($request->wantsJson()) {
            $contact->load('contactType');

            return response()->json([
                'id' => $contact->id,
                'display_name' => $contact->display_name,
                'profile_photo_url' => $contact->profile_photo_url,
                'contact_type' => $contact->contactType ? [
                    'id' => $contact->contactType->id,
                    'name' => $contact->contactType->name,
                    'slug' => $contact->contactType->slug,
                    'color' => $contact->contactType->color,
                ] : null,
            ], 201);
        }

        return redirect()->route('crm.contacts.show', $contact);
    }

    public function update(Request $request, CrmContact $crmContact): RedirectResponse
    {
        $this->abortIfMirrored($crmContact);

        // Profilbild nur über den Upload-Endpunkt (kein frei wählbarer Pfad).
        $validated = $request->validate([
            'display_name' => 'sometimes|string|max:255',
            'is_active' => 'sometimes|boolean',
            'property_values' => 'array',
            'property_values.*' => ['nullable', new SafeCrmLinkValue()],
        ]);

        // Deaktivieren wirkt wie Löschen und ist wie dieses der CRM-Verwaltung vorbehalten.
        if (array_key_exists('is_active', $validated)) {
            abort_unless($request->user()->can(PermissionEnum::CRM_MANAGER->value), 403);
        }

        $propertyValues = $validated['property_values'] ?? [];
        $this->authorizePropertyEdits(array_keys($propertyValues));
        if ($propertyValues !== [] && $crmContact->contactType !== null) {
            $this->propertyValueValidator->validate($crmContact->contactType, $propertyValues);
        }

        $this->contactService->update(
            $crmContact,
            $validated,
            $propertyValues
        );

        return redirect()->back();
    }

    public function changeType(Request $request, CrmContact $crmContact): RedirectResponse
    {
        $this->abortIfMirrored($crmContact);

        // Entity-gebundene Kontakte (Künstler*innen, Unterkünfte, Hersteller …) hängen
        // strukturell an ihrem Typ — der Wechsel ist nur für freie Kontakte erlaubt.
        if ($crmContact->entity_type !== null) {
            abort(403, 'Der Kontakttyp von verknüpften Kontakten kann nicht geändert werden.');
        }

        $validated = $request->validate([
            'crm_contact_type_id' => 'required|integer|exists:crm_contact_types,id',
        ]);

        $newType = CrmContactType::findOrFail($validated['crm_contact_type_id']);

        if (CrmSystemContactTypeEnum::isMirrored($newType->slug)) {
            abort(422, 'Kontakte können nicht in einen system-verwalteten Typ umgewandelt werden.');
        }

        $this->contactService->changeType($crmContact, $newType);

        return redirect()->back();
    }

    public function destroy(CrmContact $crmContact): RedirectResponse
    {
        $this->abortIfMirrored($crmContact);

        $this->contactService->destroy($crmContact);

        // Zurück in die Liste derselben Kontaktart statt auf den ersten Reiter
        return redirect()->route('crm.index', array_filter(['type' => $crmContact->contactType?->slug]));
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer|exists:crm_contacts,id',
        ]);

        $contacts = CrmContact::with('contactType')->whereIn('id', $validated['ids'])->get();

        foreach ($contacts as $contact) {
            // Gespiegelte Kontakte werden übersprungen statt die ganze Auswahl zu blocken
            if (CrmSystemContactTypeEnum::isMirrored($contact->contactType?->slug)) {
                continue;
            }

            $this->contactService->destroy($contact);
        }

        return redirect()->back();
    }

    public function getTrashed(Request $request): \Inertia\Response
    {
        $search = trim((string) $request->input('search', ''));
        $perPage = (int) $request->input('entitiesPerPage', 25);

        $trashedContacts = CrmContact::onlyTrashed()
            ->with('contactType')
            ->when($search !== '', fn ($query) => $query->where('display_name', 'like', '%' . $search . '%'))
            ->orderBy('display_name')
            ->paginate($perPage)
            ->withQueryString();
        $trashInfo = app(\Artwork\Modules\Trash\Services\TrashInfoService::class)->forModels($trashedContacts->getCollection());
        $trashedContacts->through(fn (CrmContact $contact) => [
                'id' => $contact->id,
                'trash' => $trashInfo[$contact->id] ?? null,
                'display_name' => $contact->display_name,
                'profile_photo_url' => $contact->profile_photo_url,
                'deleted_at' => $contact->deleted_at?->format('d.m.Y H:i'),
                'contact_type' => $contact->contactType ? [
                    'name' => $contact->contactType->name,
                    'icon' => $contact->contactType->icon,
                    'color' => $contact->contactType->color,
                ] : null,
            ]);

        return \Inertia\Inertia::render('Trash/CrmContacts', [
            'trashed_contacts' => $trashedContacts,
        ]);
    }

    public function restore(int $id): RedirectResponse
    {
        CrmContact::onlyTrashed()->findOrFail($id)->restore();

        return redirect()->back();
    }

    public function forceDelete(int $id): RedirectResponse
    {
        CrmContact::onlyTrashed()->findOrFail($id)->forceDelete();

        return redirect()->back();
    }

    public function forceDeleteAll(): RedirectResponse
    {
        CrmContact::onlyTrashed()->get()->each(fn (CrmContact $contact) => $contact->forceDelete());

        return redirect()->back();
    }

    public function updateProfileImage(Request $request, CrmContact $crmContact): RedirectResponse
    {
        $this->abortIfMirrored($crmContact);

        $request->validate([
            'profile_image' => ['required', 'image', 'max:2048', new SafeUploadFile()],
        ]);

        $profileImage = $request->file('profile_image');
        $path = $profileImage->storeAs(
            'crm-profile-images',
            StoredFileName::forUpload($profileImage),
            'public'
        );
        $previousPath = $crmContact->profile_image;
        $this->contactService->updateProfileImage($crmContact, $path);
        $this->propertyFileService->deleteProfileImage($previousPath, $crmContact->id);

        return redirect()->back();
    }

    public function uploadPropertyFile(Request $request, CrmContact $crmContact): RedirectResponse
    {
        $this->abortIfMirrored($crmContact);

        $request->validate([
            'property_id' => 'required|integer|exists:crm_properties,id',
            'file' => [
                'required',
                'file',
                'mimes:' . CrmPropertyFileService::ALLOWED_EXTENSIONS,
                'max:' . CrmPropertyFileService::MAX_KILOBYTES,
                new SafeUploadFile(),
            ],
        ]);

        $propertyId = $this->uploadPropertyId($request);
        $this->authorizePropertyEdits([$propertyId]);

        $file = $request->file('file');
        // Eigenschaftsdateien liegen auf der privaten local-Disk; Auslieferung nur über downloadPropertyFile().
        $path = $file->storeAs(CrmPropertyFileService::DIRECTORY, StoredFileName::forUpload($file), 'local');

        $previousPath = $crmContact->propertyValues()->where('crm_property_id', $propertyId)->value('value');
        $this->contactService->savePropertyFile(
            $crmContact,
            $propertyId,
            $path,
            $this->propertyFileService->displayName($file->getClientOriginalName(), $path)
        );
        $this->propertyFileService->delete($previousPath);

        return redirect()->back();
    }

    /**
     * Ändert nur den Anzeigenamen der Datei (Download-Name), nicht die Datei auf der Disk.
     */
    public function renamePropertyFile(Request $request, CrmContact $crmContact): RedirectResponse
    {
        $this->abortIfMirrored($crmContact);

        $request->validate([
            'property_id' => 'required|integer|exists:crm_properties,id',
            'file_name' => 'required|string|max:200',
        ]);

        $propertyId = $this->uploadPropertyId($request);
        $this->authorizePropertyEdits([$propertyId]);

        $path = $this->propertyFileService->normalisePath(
            $crmContact->propertyValues()->where('crm_property_id', $propertyId)->value('value')
        );
        abort_if($path === null, 404);

        $fileName = $this->propertyFileService->displayName($request->input('file_name'), $path);
        if ($fileName === null) {
            throw ValidationException::withMessages(['file_name' => __('Please enter a valid file name.')]);
        }

        $this->contactService->renamePropertyFile($crmContact, $propertyId, $fileName);

        return redirect()->back();
    }

    public function deletePropertyFile(Request $request, CrmContact $crmContact): RedirectResponse
    {
        $this->abortIfMirrored($crmContact);

        $request->validate([
            'property_id' => 'required|integer|exists:crm_properties,id',
        ]);

        $propertyId = $this->uploadPropertyId($request);
        $this->authorizePropertyEdits([$propertyId]);

        $previousPath = $crmContact->propertyValues()->where('crm_property_id', $propertyId)->value('value');
        $this->contactService->savePropertyFile($crmContact, $propertyId, null, null);
        $this->propertyFileService->delete($previousPath);

        return redirect()->back();
    }

    /**
     * Gleiche Gruppen-Sichtbarkeit wie getData()/tooltipInfo().
     */
    public function downloadPropertyFile(
        Request $request,
        CrmContact $crmContact,
        CrmProperty $property
    ): StreamedResponse {
        abort_unless($property->type === CrmPropertyTypeEnum::UPLOAD, 404);

        $user = auth()->user();
        $deptIds = $user->departments?->pluck('id')->toArray() ?? [];
        $isCrmManager = $user->can(PermissionEnum::CRM_MANAGER->value);

        $visiblePropertyIds = $this->propertyGroupService->getVisiblePropertyIds($user->id, $deptIds, $isCrmManager);
        abort_unless(in_array($property->id, array_map('intval', $visiblePropertyIds), true), 403);

        $propertyValue = $crmContact->propertyValues()
            ->where('crm_property_id', $property->id)
            ->first(['value', 'file_name']);
        $path = $this->propertyFileService->normalisePath($propertyValue?->value);
        abort_if($path === null, 404);

        // Altbestand ohne gespeicherten Namen: Hash-Name der Datei
        return PrivateFileResponse::make(
            $path,
            $propertyValue->file_name ?? basename($path),
            $request->boolean('inline')
        );
    }

    /**
     * Resolve the accommodation_id from a CRM contact's polymorphic entity.
     */
    private function resolveAccommodationId(CrmContact $crmContact): int
    {
        $entity = $crmContact->entity;

        if (!$entity || !($entity instanceof \Artwork\Modules\Accommodation\Models\Accommodation)) {
            abort(422, 'CRM contact is not linked to an accommodation.');
        }

        return $entity->id;
    }

    public function updateRoomTypes(Request $request, CrmContact $crmContact): RedirectResponse
    {
        $validated = $request->validate([
            'room_types' => 'array',
            'room_types.*' => 'integer|exists:accommodation_room_types,id',
            'room_type_costs' => 'array',
            'room_type_costs.*' => 'nullable|numeric|min:0',
        ]);

        $accommodationId = $this->resolveAccommodationId($crmContact);
        $roomTypeIds = $validated['room_types'] ?? [];
        $costs = $validated['room_type_costs'] ?? [];

        $syncData = [];
        foreach ($roomTypeIds as $roomTypeId) {
            $syncData[$roomTypeId] = [
                'accommodation_id' => $accommodationId,
                'cost_per_night' => $costs[$roomTypeId] ?? 0,
            ];
        }

        $crmContact->roomTypes()->sync($syncData);

        return redirect()->back();
    }

    public function storeRoomType(Request $request, CrmContact $crmContact): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'cost_per_night' => 'nullable|numeric|min:0',
        ]);

        $accommodationId = $this->resolveAccommodationId($crmContact);

        $roomType = AccommodationRoomType::create(['name' => $validated['name']]);

        $crmContact->roomTypes()->attach($roomType->id, [
            'accommodation_id' => $accommodationId,
            'cost_per_night' => $validated['cost_per_night'] ?? 0,
        ]);

        return redirect()->back();
    }

    public function updateRoomTypeName(
        Request $request,
        CrmContact $crmContact,
        AccommodationRoomType $roomType
    ): RedirectResponse {
        // Nur Zimmertypen dieses Unterkunfts-Kontakts, sonst ließe sich jede Zimmertyp-ID ändern.
        $this->resolveAccommodationId($crmContact);
        abort_unless($crmContact->roomTypes()->whereKey($roomType->id)->exists(), 404);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $roomType->update(['name' => $validated['name']]);

        return redirect()->back();
    }

    public function destroyRoomType(CrmContact $crmContact, AccommodationRoomType $roomType): RedirectResponse
    {
        $this->resolveAccommodationId($crmContact);

        $crmContact->roomTypes()->detach($roomType->id);

        return redirect()->back();
    }

    /**
     * Die Datei-Endpunkte gelten nur für Upload-Eigenschaften, sonst landete ein Dateipfad in einem Textfeld.
     */
    private function uploadPropertyId(Request $request): int
    {
        $property = CrmProperty::query()->findOrFail((int) $request->input('property_id'));

        if ($property->type !== CrmPropertyTypeEnum::UPLOAD) {
            throw ValidationException::withMessages([
                'property_id' => __('This property does not accept files.'),
            ]);
        }

        return (int) $property->id;
    }

    /**
     * @return array<int, int>
     */
    private function editablePropertyIds(): array
    {
        $user = auth()->user();
        $deptIds = $user->departments?->pluck('id')->toArray() ?? [];
        $isCrmManager = $user->can(PermissionEnum::CRM_MANAGER->value);

        return array_map(
            'intval',
            $this->propertyGroupService->getEditablePropertyIds($user->id, $deptIds, $isCrmManager)
        );
    }

    private function authorizePropertyEdits(array $propertyIds): void
    {
        if (empty($propertyIds)) {
            return;
        }

        $forbidden = array_diff(
            array_map('intval', $propertyIds),
            $this->editablePropertyIds()
        );

        if (!empty($forbidden)) {
            abort(403, 'Keine Berechtigung zum Bearbeiten dieser Eigenschaften.');
        }
    }
}
