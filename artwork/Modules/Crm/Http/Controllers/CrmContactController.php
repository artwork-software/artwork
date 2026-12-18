<?php

namespace Artwork\Modules\Crm\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Accommodation\Models\AccommodationRoomType;
use Artwork\Modules\Crm\Enums\CrmContactChannelEnum;
use Artwork\Modules\Crm\Enums\CrmPropertyTypeEnum;
use Artwork\Modules\Crm\Enums\CrmSystemContactTypeEnum;
use Artwork\Modules\Crm\Exceptions\MirroredCrmContactException;
use Artwork\Modules\Crm\Http\Requests\CrmPropertyFileRequest;
use Artwork\Modules\Crm\Http\Requests\RenameCrmPropertyFileRequest;
use Artwork\Modules\Crm\Http\Requests\StoreCrmContactRequest;
use Artwork\Modules\Crm\Http\Requests\UpdateCrmContactRequest;
use Artwork\Modules\Crm\Http\Requests\UpdateCrmProfileImageRequest;
use Artwork\Modules\Crm\Http\Requests\UploadCrmPropertyFileRequest;
use Artwork\Modules\Crm\Models\CrmContact;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Models\CrmProperty;
use Artwork\Modules\Crm\Services\CrmContactFileService;
use Artwork\Modules\Crm\Services\CrmContactService;
use Artwork\Modules\Crm\Services\CrmPropertyFileService;
use Artwork\Modules\Crm\Services\CrmPropertyGroupService;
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
        private readonly CrmContactFileService $contactFileService,
    ) {
    }

    private function abortIfMirrored(CrmContact $crmContact): void
    {
        if ($crmContact->isMirrored()) {
            throw new MirroredCrmContactException();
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

        // Nur in Eigenschaften suchen, die die Person sehen darf; sonst verrät die Trefferliste
        // Werte vertraulicher Gruppen.
        $visiblePropertyIds = $this->propertyGroupService->visiblePropertyIdsFor(auth()->user());

        $contacts = $this->contactService->searchForLinking(
            $request->get('search'),
            $typeId,
            20,
            $visiblePropertyIds,
            $request->boolean('organizations')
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

        $groups = $this->propertyGroupService->visibleGroupsFor(auth()->user());
        $editablePropertyIds = array_flip($this->propertyGroupService->editablePropertyIdsFor(auth()->user()));
        $typeProperties = $contactType->properties->keyBy('id');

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

        $visiblePropertyIds = $this->propertyGroupService->visiblePropertyIdsFor(auth()->user());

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
            'email' => $visibleValue(CrmContactChannelEnum::EMAIL->propertyName()),
            'phone_number' => $visibleValue(CrmContactChannelEnum::PHONE->propertyName()),
            'city' => $visibleValue('Stadt'),
        ]);
    }

    public function getData(CrmContact $crmContact): JsonResponse
    {
        $crmContact->load(['contactType.properties', 'propertyValues.property.group']);

        $groups = $this->propertyGroupService->visibleGroupsFor(auth()->user());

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

    public function store(StoreCrmContactRequest $request): JsonResponse|RedirectResponse
    {
        $contact = $this->contactService->store($request->validated(), $request->propertyValues());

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

    public function update(UpdateCrmContactRequest $request, CrmContact $crmContact): RedirectResponse
    {
        $this->contactService->update($crmContact, $request->validated(), $request->propertyValues());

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

    /**
     * Gibt dem Kontakt einen weiteren Kontakttyp neben seinem Haupttyp.
     */
    public function addType(Request $request, CrmContact $crmContact): RedirectResponse
    {
        $this->abortIfMirrored($crmContact);

        $validated = $request->validate([
            'crm_contact_type_id' => ['required', 'integer', CrmContactType::writableExistsRule()],
        ]);

        $type = CrmContactType::findOrFail($validated['crm_contact_type_id']);

        if (!$type->canBeAdditionalType()) {
            abort(422, __('System contact types can only be the main type of a contact.'));
        }

        $this->contactService->addAdditionalType($crmContact, $type);

        return redirect()->back();
    }

    /**
     * Nimmt dem Kontakt einen weiteren Kontakttyp; Werte, die nur zu diesem Typ gehören, entfallen.
     */
    public function removeType(CrmContact $crmContact, CrmContactType $crmContactType): RedirectResponse
    {
        $this->abortIfMirrored($crmContact);

        $this->contactService->removeAdditionalType($crmContact, $crmContactType);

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
            if ($contact->isMirrored()) {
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

    public function updateProfileImage(UpdateCrmProfileImageRequest $request, CrmContact $crmContact): RedirectResponse
    {
        $this->contactFileService->replaceProfileImage($crmContact, $request->uploadedFile('profile_image'));

        return redirect()->back();
    }

    public function uploadPropertyFile(UploadCrmPropertyFileRequest $request, CrmContact $crmContact): RedirectResponse
    {
        $this->contactFileService->replacePropertyFile(
            $crmContact,
            $request->property(),
            $request->uploadedFile('file'),
        );

        return redirect()->back();
    }

    /**
     * Ändert nur den Anzeigenamen der Datei (Download-Name), nicht die Datei auf der Disk.
     */
    public function renamePropertyFile(RenameCrmPropertyFileRequest $request, CrmContact $crmContact): RedirectResponse
    {
        $property = $request->property();
        $path = $this->contactFileService->storedPath($crmContact, $property);
        abort_if($path === null, 404);

        $fileName = $this->propertyFileService->displayName($request->input('file_name'), $path);
        if ($fileName === null) {
            throw ValidationException::withMessages(['file_name' => __('Please enter a valid file name.')]);
        }

        $this->contactService->renamePropertyFile($crmContact, $property->id, $fileName);

        return redirect()->back();
    }

    public function deletePropertyFile(CrmPropertyFileRequest $request, CrmContact $crmContact): RedirectResponse
    {
        $this->contactFileService->removePropertyFile($crmContact, $request->property());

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
        $visiblePropertyIds = $this->propertyGroupService->visiblePropertyIdsFor(auth()->user());
        abort_unless(in_array($property->id, $visiblePropertyIds, true), 403);

        return $this->contactFileService->download($crmContact, $property, $request->boolean('inline'));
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
}
