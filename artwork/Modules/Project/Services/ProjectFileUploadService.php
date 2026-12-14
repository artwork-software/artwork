<?php

namespace Artwork\Modules\Project\Services;

use Artwork\Core\FileHandling\Naming\StoredFileName;
use Artwork\Core\FileHandling\Upload\ArtworkFileTypes;
use Artwork\Core\FileHandling\Upload\HandlesFileUpload;
use Artwork\Modules\Change\Services\ChangeService;
use Artwork\Modules\GeneralSettings\Services\GeneralSettingsService;
use Artwork\Modules\Notification\Enums\NotificationEnum;
use Artwork\Modules\Notification\Services\NotificationService;
use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;
use Artwork\Modules\Project\Events\UploadNewDocumentInProject;
use Artwork\Modules\Project\Models\Comment;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectFile;
use Artwork\Modules\Scheduling\Services\SchedulingService;
use Artwork\Modules\Shift\Support\SafeBroadcast;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores a document of a project (web document components and the app): the instance's file
 * rules, the limits of the upload area it came through, the history entry, the team's change
 * notice and the notification to everyone with access to the file.
 */
class ProjectFileUploadService
{
    use HandlesFileUpload;

    public function __construct(
        protected readonly GeneralSettingsService $generalSettingsService,
        private readonly ChangeService $changeService,
        private readonly NotificationService $notificationService,
        private readonly ProjectTabService $projectTabService,
        private readonly ProjectDocumentPlacementService $placementService,
        private readonly ProjectTabDocumentService $projectTabDocumentService,
        private readonly SchedulingService $schedulingService,
    ) {
    }

    /**
     * @param array<int, mixed>|null $visibleIn upload areas the file shows in; null = by its tab
     * @param array<int, mixed>|null $accessibleUserIds people with access besides the uploader
     */
    public function store(
        User $uploader,
        Project $project,
        UploadedFile $file,
        ?int $tabId,
        ?string $placementKey,
        ?array $visibleIn = null,
        ?array $accessibleUserIds = null,
        ?string $comment = null,
        bool $budgetDocument = false,
    ): ProjectFile {
        if (!Storage::exists('project_files')) {
            Storage::makeDirectory('project_files');
        }

        $this->handleFile(ArtworkFileTypes::PROJECT, $file);

        // Upload über einen Bereich der Dateiupload-Komponente: dessen Grenzen und gewählte Sichtbarkeit
        $placementKey = $this->placementKeyOf($placementKey, $tabId);
        if ($placementKey !== null) {
            $this->placementService->assertUploadAllowed($project, $placementKey, $file);
            $visibleIn = $visibleIn !== null
                ? $this->placementService->normalizeVisibleIn(
                    $visibleIn,
                    $tabId,
                    $this->projectTabDocumentService->selectablePlacementKeys($uploader),
                )
                : null;
        } else {
            $visibleIn = null;
        }

        $originalName = $file->getClientOriginalName();
        $basename = StoredFileName::forUpload($file);

        Storage::putFileAs('project_files', $file, $basename);

        $projectFile = $project->project_files()->create([
            'tab_id' => $tabId,
            'visible_in' => $visibleIn,
            'uploaded_via' => $placementKey,
            'name' => $originalName,
            'basename' => $basename,
            // Upload aus den Budget-Informationen (ProjectFileUploadModal): nur Freigabeliste und Admins
            'is_budget_document' => $tabId === null && $budgetDocument,
        ]);

        $projectFile->accessingUsers()->sync(collect($accessibleUserIds ?? []));
        if (!in_array($uploader->id, $accessibleUserIds ?? [])) {
            $projectFile->accessingUsers()->save($uploader);
        }

        if ($comment !== null && $comment !== '') {
            $projectFile->comments()->save(Comment::create([
                'text' => $comment,
                'user_id' => $uploader->id,
                'project_file_id' => $projectFile->id,
            ]));
        }

        $this->changeService->saveFromBuilder(
            $this->changeService
                ->createBuilder()
                ->setType('public_changes')
                ->setModelClass(Project::class)
                ->setModelId($project->id)
                ->setTranslationKey('Added file')
                ->setTranslationKeyPlaceholderValues([$originalName])
        );

        $this->schedulingService->schedulePublicChangesForTeam($project);
        $this->notifyAccessingUsers($project, $projectFile);

        SafeBroadcast::send(new UploadNewDocumentInProject($projectFile, $project->id));

        return $projectFile;
    }

    /**
     * Der Bereich muss existieren und im Upload-Tab liegen; sonst zählt der Upload wie bisher nur zum Tab.
     */
    private function placementKeyOf(?string $key, ?int $tabId): ?string
    {
        if ($key === null || $key === '' || $tabId === null) {
            return null;
        }

        $placement = $this->placementService->find($key);
        if ($placement === null || !in_array($tabId, $placement['tab_ids'], true)) {
            throw ValidationException::withMessages([
                'placementKey' => __('validation.in', ['attribute' => 'placementKey']),
            ]);
        }

        return $key;
    }

    private function notifyAccessingUsers(Project $project, ProjectFile $projectFile): void
    {
        $this->notificationService->setIcon('green');
        $this->notificationService->setPriority(3);
        $this->notificationService->setNotificationConstEnum(NotificationEnum::NOTIFICATION_CONTRACTS_DOCUMENT_CHANGED);
        $this->notificationService->setProjectId($project->id);

        foreach ($projectFile->accessingUsers()->get() as $projectFileUser) {
            $notificationTitle = __('notification.project.file.permission_add', [], $projectFileUser->language);
            $this->notificationService->setTitle($notificationTitle);
            $this->notificationService->setBroadcastMessage([
                'id' => Str::uuid()->toString(),
                'type' => 'success',
                'message' => $notificationTitle,
            ]);
            $this->notificationService->setDescription([
                1 => [
                    'type' => 'string',
                    'title' => $projectFile->name,
                    'href' => null,
                ],
                2 => [
                    'type' => 'link',
                    'title' => $project->name,
                    'href' => route('projects.tab', [
                        $project->id,
                        $this->projectTabService->getFirstProjectTabWithTypeIdOrFirstProjectTabId(
                            ProjectTabComponentEnum::BUDGET
                        ),
                    ]),
                ],
            ]);
            $this->notificationService->setNotificationTo($projectFileUser);
            $this->notificationService->createNotification();
        }
    }
}
