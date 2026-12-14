<?php

namespace Artwork\Modules\GeneralSettings\Services;

use Artwork\Modules\GeneralSettings\Http\Requests\UpdateBudgetAccountManagementGlobalRequest;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Illuminate\Http\Request;

class GeneralSettingsService
{
    public function __construct(private readonly GeneralSettings $generalSettings)
    {
    }

    public function updateBudgetAccountManagementGlobalFromRequest(
        UpdateBudgetAccountManagementGlobalRequest $request
    ): void {
        $this->generalSettings->budget_account_management_global = $request->boolean('enabled');

        $this->generalSettings->save();
    }

    public function updateBudgetAccountDisplay(string $mode): void
    {
        $this->generalSettings->budget_account_display = $mode;

        $this->generalSettings->save();
    }

    public function updateAllowedFileMimeTypesFromRequest(
        Request $request
    ): void {
        $fileTypes = $this->extractFileTypes($request);
        $mimeProperty = $this->assembleMimetypePropertyName($request->input('data')['name']);
        $fileSizeProperty = $this->assembleFilesizePropertyName($request->input('data')['name']);
        $this->generalSettings->$mimeProperty = $fileTypes;
        $this->generalSettings->$fileSizeProperty = $request->input('data')['fileSize'];
        $this->generalSettings->save();
    }

    private function extractFileTypes(Request $request): array
    {
        $fileTypes = [];
        foreach ($request->input('data')['fileTypes'] as $fileType) {
            $fileTypes[] = $fileType['name'];
        }

        return $fileTypes;
    }

    private function assembleMimetypePropertyName($name): string
    {
        return sprintf("allowed_%s_file_mimetypes", $name);
    }

    private function assembleFilesizePropertyName($name): string
    {
        return sprintf("allowed_%s_file_size", $name);
    }

    public function getAllowedProjectFileMimeTypes(): array
    {
        return [
            'mime_types' => $this->generalSettings->allowed_project_file_mimetypes,
            'file_size' => $this->generalSettings->allowed_project_file_size
        ];
    }

    public function getAllowedRoomFileMimeTypes(): array
    {
        return [
            'mime_types' => $this->generalSettings->allowed_room_file_mimetypes,
            'file_size' => $this->generalSettings->allowed_room_file_size
        ];
    }

    public function getAllowedBrandingFileMimeTypes(): array
    {
        return [
            'mime_types' => $this->generalSettings->allowed_branding_file_mimetypes,
            'file_size' => $this->generalSettings->allowed_branding_file_size
        ];
    }
    public function getAllowedContractFileMimeTypes(): array
    {
        return [
            'mime_types' => $this->generalSettings->allowed_contract_file_mimetypes,
            'file_size' => $this->generalSettings->allowed_contract_file_size
        ];
    }


    /* Update $event_time_length_minutes in GeneralSettings from Request */
    public function updateEventTimeLengthMinutesFromRequest(Request $request): void
    {
        $this->generalSettings->event_time_length_minutes = $request->integer('event_time_length_minutes');
        $this->generalSettings->save();
    }

    /* Update $event_start_time in GeneralSettings from Request */
    public function updateEventStartTimeFromRequest(Request $request): void
    {
        $this->generalSettings->event_start_time = $request->get('event_start_time') ?? '09:00';
        $this->generalSettings->save();
    }

    public function updateEventAllDayDefaultFromRequest(Request $request): void
    {
        $this->generalSettings->event_all_day_default = $request->boolean('event_all_day_default');
        $this->generalSettings->save();
    }

    public function updateWarningMultipleAssignmentsFromRequest(Request $request): void
    {
        // boolean(): fehlender Wert warf einen TypeError (500), "false" als Text wurde zu true
        $this->generalSettings->warn_multiple_assignments = $request->boolean('warn_multiple_assignments');
        $this->generalSettings->save();
    }

    public function updateInventoryDetailedArticlesAlwaysQuantityOne(Request $request): void
    {
        $this->generalSettings->inventory_detailed_articles_always_quantity_one =
            (bool) $request->get('enabled');
        $this->generalSettings->save();
    }

    public function updateInventoryDisplaySettings(Request $request): void
    {
        // Ohne Validierung führte ein Array als Präfix zu einem 500er und "false" als Text zu true
        $validated = $request->validate([
            'inventory_show_inventory_number_as_name' => ['nullable', 'boolean'],
            'inventory_number_prefix' => ['nullable', 'string', 'max:255'],
        ]);

        $this->generalSettings->inventory_show_inventory_number_as_name =
            (bool) ($validated['inventory_show_inventory_number_as_name'] ?? false);
        $this->generalSettings->inventory_number_prefix =
            (string) ($validated['inventory_number_prefix'] ?? '');
        $this->generalSettings->save();
    }

    public function updateInventoryArticleImageMaxSize(Request $request): void
    {
        $validated = $request->validate([
            'inventory_article_image_max_size_mb' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $this->generalSettings->inventory_article_image_max_size_mb =
            (int) $validated['inventory_article_image_max_size_mb'];
        $this->generalSettings->save();
    }

    public function updateInventoryArticleImageKeepOriginal(Request $request): void
    {
        $validated = $request->validate([
            'inventory_article_image_keep_original' => ['required', 'boolean'],
        ]);

        $this->generalSettings->inventory_article_image_keep_original =
            (bool) $validated['inventory_article_image_keep_original'];
        $this->generalSettings->save();
    }
}
