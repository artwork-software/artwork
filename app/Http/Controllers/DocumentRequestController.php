<?php

namespace App\Http\Controllers;

use Artwork\Modules\CompanyType\Models\CompanyType;
use Artwork\Modules\Contract\Models\Contract;
use Artwork\Modules\Contract\Models\ContractType;
use Artwork\Modules\Crm\Models\CrmPropertyGroup;
use Artwork\Modules\Crm\Services\CrmContactService;
use Artwork\Modules\Crm\Services\CrmContactTypeService;
use Artwork\Modules\Crm\Services\CrmPropertyGroupService;
use Artwork\Modules\Currency\Models\Currency;
use Artwork\Modules\DocumentRequest\Http\Resources\DocumentRequestResource;
use Artwork\Modules\DocumentRequest\Models\DocumentRequest;
use Artwork\Modules\DocumentRequest\Services\DocumentRequestAutoAssignService;
use Artwork\Modules\EventType\Models\EventType;
use Artwork\Modules\Notification\Enums\NotificationEnum;
use Artwork\Modules\Notification\Services\NotificationService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Events\UpdateProjectContractsDocuments;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Services\ProjectTabService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Inertia\Response;
use Inertia\ResponseFactory;
use Artwork\Modules\Shift\Support\SafeBroadcast;

class DocumentRequestController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly ProjectTabService $projectTabService,
        private readonly CrmContactTypeService $crmContactTypeService,
        private readonly CrmContactService $crmContactService,
        private readonly CrmPropertyGroupService $crmPropertyGroupService,
    ) {
    }

    /**
     * Display a listing of the document requests.
     */
    public function index(): Response|ResponseFactory
    {
        $userId = Auth::id();

        $eagerLoad = [
            'requester',
            'requested',
            'project',
            'contract',
            'contractType',
            'companyType',
            'crmContact.contactType',
        ];

        // Get requests created by the user
        $createdRequests = DocumentRequest::where('requester_id', $userId)
            ->with($eagerLoad)
            ->get();

        // Get requests assigned to the user
        $assignedRequests = DocumentRequest::where('requested_id', $userId)
            ->with($eagerLoad)
            ->get();

        // Nicht zugewiesene Anfragen nur mit Erstellen-/Bearbeiten-Recht bzw. Admin – vorher gingen sie
        // an alle in die Seiten-Props, obwohl das Frontend den Tab nur Berechtigten zeigt.
        $unassignedRequests = $this->canSeeForeignRequests()
            ? DocumentRequest::whereNull('requested_id')->with($eagerLoad)->get()
            : collect();

        // Offene Anfragen, die anderen Personen zugewiesen sind (unabhängig davon, wer sie erstellt hat).
        // Sichtbarkeit wie beim Tab "Nicht zugewiesen": nur mit Erstellen-/Bearbeiten-Recht bzw. Admin.
        $assignedToOthersRequests = collect();
        if ($this->canSeeForeignRequests()) {
            $assignedToOthersRequests = DocumentRequest::whereNotNull('requested_id')
                ->where('requested_id', '!=', $userId)
                ->where('status', '!=', DocumentRequest::STATUS_COMPLETED)
                ->with($eagerLoad)
                ->orderBy('deadline_date')
                ->orderBy('created_at')
                ->get();
        }

        return inertia('DocumentRequests/Index', [
            'createdRequests' => DocumentRequestResource::collection($createdRequests)->resolve(),
            'assignedRequests' => DocumentRequestResource::collection($assignedRequests)->resolve(),
            'unassignedRequests' => DocumentRequestResource::collection($unassignedRequests)->resolve(),
            'assignedToOthersRequests' => DocumentRequestResource::collection($assignedToOthersRequests)->resolve(),
            'contract_types' => ContractType::all(),
            'company_types' => CompanyType::all(),
            'currencies' => Currency::all(),
            'first_project_calendar_tab_id' => $this
                ->projectTabService
                ->getFirstProjectTabWithTypeIdOrFirstProjectTabId(
                    ProjectTabComponentEnum::CALENDAR
                ),
            'crmContactTypes' => $this->crmContactTypeService->getActive(),
            // Der Projekt-Stichtag folgt dem frühesten Termin eines Stichtag-Termintyps („Erste Vorstellung“)
            'budgetDeadlineFollowsEvents' => EventType::query()->where('use_as_budget_deadline', true)->exists(),
        ]);
    }

    /**
     * Fremde Anfragen (nicht zugewiesen / an andere zugewiesen) sehen nur Personen,
     * die Anfragen erstellen oder bearbeiten dürfen, sowie Admins.
     */
    private function canSeeForeignRequests(): bool
    {
        $user = Auth::user();

        return $user !== null && (
            $user->hasRole(RoleEnum::ARTWORK_ADMIN->value)
            || $user->can(PermissionEnum::DOCUMENT_REQUEST_CREATE->value)
            || $user->can(PermissionEnum::DOCUMENT_REQUEST_EDIT->value)
        );
    }

    /**
     * Store a newly created document request.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'requested_id' => 'nullable|exists:users,id',
            'project_id' => 'nullable|exists:projects,id',
            'contract_partner' => 'nullable|string|max:255',
            'contract_value' => 'nullable|numeric',
            'ksk_liable' => 'boolean',
            'ksk_amount' => 'nullable|numeric',
            'ksk_reason' => 'nullable|string',
            'foreign_tax' => 'boolean',
            'foreign_tax_amount' => 'nullable|numeric',
            'foreign_tax_city' => 'nullable|string|max:255',
            'foreign_tax_country' => 'nullable|string|max:255',
            'foreign_tax_reason' => 'nullable|string',
            'reverse_charge_amount' => 'nullable|numeric',
            'deadline_date' => 'nullable|date',
            'contract_type_id' => 'nullable|exists:contract_types,id',
            'company_type_id' => 'nullable|exists:company_types,id',
            'comment' => 'nullable|string',
            'contract_state' => 'nullable|string|max:255',
            'contract_state_comment' => 'nullable|string',
            'crm_contact_id' => 'nullable|exists:crm_contacts,id',
            'skip_auto_assign' => 'sometimes|boolean',
        ]);

        $this->authorizeProjectReference($validated['project_id'] ?? null);

        // Niemand gewählt: die einzige Person mit der hinterlegten Projektrolle erhält die Anfrage.
        // Ausnahme: der Vorschlag wurde im Fenster bewusst entfernt (skip_auto_assign)
        $requestedId = $validated['requested_id'] ?? null;
        if ($requestedId === null && !($validated['skip_auto_assign'] ?? false)) {
            $requestedId = app(DocumentRequestAutoAssignService::class)
                ->resolveAssigneeId($validated['project_id'] ?? null);
        }

        $documentRequest = DocumentRequest::create([
            'requester_id' => Auth::id(),
            'requested_id' => $requestedId,
            'project_id' => $validated['project_id'] ?? null,
            'status' => DocumentRequest::STATUS_OPEN,
            'contract_partner' => $validated['contract_partner'] ?? null,
            'contract_value' => $validated['contract_value'] ?? null,
            'ksk_liable' => $validated['ksk_liable'] ?? false,
            'ksk_amount' => $validated['ksk_amount'] ?? null,
            'ksk_reason' => $validated['ksk_reason'] ?? null,
            'foreign_tax' => $validated['foreign_tax'] ?? false,
            'foreign_tax_amount' => $validated['foreign_tax_amount'] ?? null,
            'foreign_tax_city' => $validated['foreign_tax_city'] ?? null,
            'foreign_tax_country' => $validated['foreign_tax_country'] ?? null,
            'foreign_tax_reason' => $validated['foreign_tax_reason'] ?? null,
            'reverse_charge_amount' => $validated['reverse_charge_amount'] ?? null,
            'deadline_date' => $validated['deadline_date'] ?? null,
            'contract_type_id' => $validated['contract_type_id'] ?? null,
            'company_type_id' => $validated['company_type_id'] ?? null,
            'comment' => $validated['comment'] ?? null,
            'contract_state' => $validated['contract_state'] ?? null,
            'contract_state_comment' => $validated['contract_state_comment'] ?? null,
            'crm_contact_id' => $validated['crm_contact_id'] ?? null,
        ]);

        // Send notification to requested user (only if a user was assigned)
        if ($documentRequest->requested_id) {
            $this->sendDocumentRequestNotification($documentRequest);
        }

        return Redirect::back();
    }

    /**
     * Update the specified document request.
     */
    public function update(Request $request, DocumentRequest $documentRequest): RedirectResponse
    {
        $validated = $request->validate([
            'requested_id' => 'sometimes|exists:users,id',
            'project_id' => 'nullable|exists:projects,id',
            'status' => 'sometimes|in:open,in_progress,completed',
            'contract_partner' => 'nullable|string|max:255',
            'contract_value' => 'nullable|numeric',
            'ksk_liable' => 'boolean',
            'ksk_amount' => 'nullable|numeric',
            'ksk_reason' => 'nullable|string',
            'foreign_tax' => 'boolean',
            'foreign_tax_amount' => 'nullable|numeric',
            'foreign_tax_city' => 'nullable|string|max:255',
            'foreign_tax_country' => 'nullable|string|max:255',
            'foreign_tax_reason' => 'nullable|string',
            'reverse_charge_amount' => 'nullable|numeric',
            'deadline_date' => 'nullable|date',
            'contract_type_id' => 'nullable|exists:contract_types,id',
            'company_type_id' => 'nullable|exists:company_types,id',
            'comment' => 'nullable|string',
            'contract_state' => 'nullable|string|max:255',
            'contract_state_comment' => 'nullable|string',
            'contract_id' => 'nullable|exists:contracts,id',
            'crm_contact_id' => 'nullable|exists:crm_contacts,id',
        ]);

        if (
            array_key_exists('project_id', $validated)
            && (int) $validated['project_id'] !== (int) $documentRequest->project_id
        ) {
            $this->authorizeProjectReference($validated['project_id']);
        }

        if (
            array_key_exists('requested_id', $validated)
            && (int) $validated['requested_id'] !== (int) $documentRequest->requested_id
        ) {
            $this->authorizeReassignment(
                $documentRequest,
                array_key_exists('project_id', $validated) ? $validated['project_id'] : $documentRequest->project_id
            );
        }

        if (
            !empty($validated['contract_id'])
            && (int) $validated['contract_id'] !== (int) $documentRequest->contract_id
        ) {
            $this->authorizeContractLink((int) $validated['contract_id']);
        }

        $documentRequest->update($validated);

        // If contract was uploaded and status changed to completed, notify requester
        // Only send notification if a user was assigned
        if (
            isset($validated['contract_id'])
             && $validated['status'] === DocumentRequest::STATUS_COMPLETED
             && $documentRequest->requested_id
        ) {
            $this->sendDocumentRequestCompletedNotification($documentRequest);
        }

        // Broadcast update for project contracts/documents component
        if ($documentRequest->project_id) {
            SafeBroadcast::send(new UpdateProjectContractsDocuments($documentRequest->project_id));
        }

        return Redirect::back();
    }

    /**
     * Eine Anfrage darf nur auf ein Projekt verweisen, das die Person sieht – über die eigene Anfrage
     * ließe sich sonst ein Vertrag an ein beliebiges Projekt hängen (ContractController).
     */
    private function authorizeProjectReference(mixed $projectId): void
    {
        if ($projectId === null) {
            return;
        }

        $this->authorize('view', Project::findOrFail((int) $projectId));
    }

    /**
     * Wer eine Anfrage zugewiesen bekommt, darf den Vertrag in deren Projekt hochladen, auch ohne
     * Projektrecht (ContractController::authorizeContractStore). Neu zuweisen darf bei Anfragen mit
     * Projekt deshalb nur, wer die Anfrage erstellt hat oder das Projekt sieht; sonst könnte man sich
     * selbst eintragen und so in fremde Projekte hochladen.
     */
    private function authorizeReassignment(DocumentRequest $documentRequest, mixed $projectId): void
    {
        if ($projectId === null || (int) $documentRequest->requester_id === (int) Auth::id()) {
            return;
        }

        $this->authorize('view', Project::findOrFail((int) $projectId));
    }

    /**
     * Verknüpft werden nur Verträge, die die Person selbst sehen darf: die Anfrage zeigt Dateinamen
     * des Vertrags allen Beteiligten.
     */
    private function authorizeContractLink(int $contractId): void
    {
        $this->authorize('view', Contract::findOrFail($contractId));
    }

    /**
     * Remove the specified document request.
     */
    public function destroy(DocumentRequest $documentRequest): RedirectResponse
    {
        $documentRequest->delete();

        return Redirect::route('document-requests.index');
    }

    /**
     * Link a contract to a document request (fulfill the request).
     */
    public function linkContract(Request $request, DocumentRequest $documentRequest): RedirectResponse
    {
        $validated = $request->validate([
            'contract_id' => 'required|exists:contracts,id',
        ]);
        $this->authorizeContractLink((int) $validated['contract_id']);

        $documentRequest->update([
            'contract_id' => $validated['contract_id'],
            'status' => DocumentRequest::STATUS_COMPLETED,
        ]);

        // Notify requester that the document has been uploaded (only if a user was assigned)
        if ($documentRequest->requested_id) {
            $this->sendDocumentRequestCompletedNotification($documentRequest);
        }

        // Broadcast update for project contracts/documents component
        if ($documentRequest->project_id) {
            SafeBroadcast::send(new UpdateProjectContractsDocuments($documentRequest->project_id));
        }

        return Redirect::back();
    }

    /**
     * Get CRM contact data for a document request (permission-aware).
     */
    public function getCrmContactData(DocumentRequest $documentRequest): JsonResponse
    {
        // Kontaktdaten (inkl. Eigenschaften) nur für Beteiligte oder Berechtigte – vorher ohne Prüfung
        $userId = Auth::id();
        abort_unless(
            (int) $documentRequest->requester_id === $userId
            || (int) $documentRequest->requested_id === $userId
            || $this->canSeeForeignRequests(),
            403
        );

        if (!$documentRequest->crm_contact_id) {
            return response()->json(null);
        }

        $contact = $this->crmContactService->findById($documentRequest->crm_contact_id);

        if (!$contact) {
            return response()->json(null);
        }

        $contact->load(['contactType.properties', 'propertyValues.property.group']);

        $groups = $this->crmPropertyGroupService->visibleGroupsFor(auth()->user());

        // Werte vertraulicher Gruppen ohne Freigabe nicht ausliefern – vorher wurden nur die
        // Gruppen gefiltert, die Werte (Stundensatz, Geburtsdatum …) lagen trotzdem im JSON
        $visiblePropertyIds = $groups->flatMap(fn (CrmPropertyGroup $group) => $group->properties)->pluck('id')->all();
        $contact->setRelation(
            'propertyValues',
            $contact->propertyValues->whereIn('crm_property_id', $visiblePropertyIds)->values()
        );

        return response()->json([
            'contact' => $contact,
            // Nur Gruppen und Felder, nicht wer sie bearbeiten darf
            'propertyGroups' => $groups->makeHidden(['permissions', 'can_edit']),
        ]);
    }

    /**
     * Send notification when a document request is created.
     */
    private function sendDocumentRequestNotification(DocumentRequest $documentRequest): void
    {
        $requestedUser = $documentRequest->requested;
        $requesterUser = $documentRequest->requester;

        $this->notificationService->setIcon('blue');
        $this->notificationService->setPriority(2);

        if ($documentRequest->project_id) {
            $this->notificationService->setProjectId($documentRequest->project_id);
        }

        $this->notificationService->setNotificationConstEnum(
            NotificationEnum::NOTIFICATION_DOCUMENT_REQUEST_CREATED
        );

        $notificationTitle = __(
            'notification.document_request.created',
            ['name' => $requesterUser->first_name . ' ' . $requesterUser->last_name],
            $requestedUser->language
        );

        $broadcastMessage = [
            'id' => Str::uuid()->toString(),
            'type' => 'success',
            'message' => $notificationTitle
        ];

        $notificationDescription = [
            1 => [
                'type' => 'link',
                'title' => __('View document requests', [], $requestedUser->language),
                'href' => route('document-requests.index'),
            ]
        ];

        $this->notificationService->setTitle($notificationTitle);
        $this->notificationService->setBroadcastMessage($broadcastMessage);
        $this->notificationService->setDescription($notificationDescription);
        $this->notificationService->setNotificationTo($requestedUser);
        $this->notificationService->createNotification();
    }

    /**
     * Send notification when a document request is completed.
     */
    private function sendDocumentRequestCompletedNotification(DocumentRequest $documentRequest): void
    {
        $requesterUser = $documentRequest->requester;
        $requestedUser = $documentRequest->requested;

        $this->notificationService->setIcon('green');
        $this->notificationService->setPriority(2);

        if ($documentRequest->project_id) {
            $this->notificationService->setProjectId($documentRequest->project_id);
        }

        $this->notificationService->setNotificationConstEnum(
            NotificationEnum::NOTIFICATION_DOCUMENT_REQUEST_COMPLETED
        );

        $notificationTitle = __(
            'notification.document_request.completed',
            [
                'user' => $requestedUser->first_name . ' ' . $requestedUser->last_name,
                'title' => $documentRequest->displayTitle(),
            ],
            $requesterUser->language
        );

        $broadcastMessage = [
            'id' => Str::uuid()->toString(),
            'type' => 'success',
            'message' => $notificationTitle
        ];

        $notificationDescription = [
            1 => [
                'type' => 'link',
                'title' => __('View document requests', [], $requesterUser->language),
                'href' => route('document-requests.index'),
            ]
        ];

        $this->notificationService->setTitle($notificationTitle);
        $this->notificationService->setBroadcastMessage($broadcastMessage);
        $this->notificationService->setDescription($notificationDescription);
        $this->notificationService->setNotificationTo($requesterUser);
        $this->notificationService->createNotification();
    }
}
