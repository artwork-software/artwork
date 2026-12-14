<?php

namespace App\Http\Controllers;

use App\Settings\ShiftSettings;
use Artwork\Modules\Craft\Models\Craft;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\GeneralSettings\Services\GeneralSettingsService;
use Artwork\Modules\Permission\Enums\PermissionEnum;
use Artwork\Modules\Permission\Services\ShiftSettingsPermissionService;
use Artwork\Modules\Shift\Models\ShiftCommitWorkflowUser;
use Artwork\Modules\Shift\Services\GlobalQualificationService;
use Artwork\Modules\Shift\Services\ShiftQualificationService;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Inertia\Response;
use Inertia\ResponseFactory;
use Psr\Log\LoggerInterface;
use Throwable;

class ShiftSettingsController extends Controller
{
    public function __construct(
        private readonly Redirector $redirector,
        private readonly ResponseFactory $responseFactory,
        protected GlobalQualificationService $globalQualificationService,
        protected GeneralSettingsService $generalSettingsService,
    ) {
    }

    public function index(
        ShiftQualificationService $shiftQualificationService,
        ShiftSettings $shiftSettings,
        GeneralSettings $generalSettings
    ): Response {
        return $this->responseFactory->render('Settings/ShiftSettings', [
            'nightTimes' => [
                'start_night_time' => substr((string) $generalSettings->start_night_time, 0, 5),
                'end_night_time' => substr((string) $generalSettings->end_night_time, 0, 5),
            ],
            'crafts' => $this->craftsForSettings(),
            // Auswahlliste der Planer:innen (AddCraftsModal): Name, Bild — keine vollen User-Modelle
            'usersWithPermission' => User::permission(PermissionEnum::SHIFT_PLANNER->value)->get()
                ->each->setVisible(User::AVATAR_FIELDS),
            // Verwendungszahl für die Rückfrage beim Löschen (Besetzungszeilen in Schichten)
            'shiftQualifications' => $shiftQualificationService->getAllOrderedByPosition()
                ->loadCount('shiftsQualifications'),
            'shiftSettings' => $shiftSettings,
            'shiftCommitWorkflowUsers' => ShiftCommitWorkflowUser::with('user')
                ->orderBy('user_id')
                ->get()
                ->each(static fn (ShiftCommitWorkflowUser $workflowUser) => $workflowUser->user
                    ?->setVisible(User::AVATAR_FIELDS)),
            'globalQualifications' => $this->globalQualificationService->getAll(),
        ]);
    }

    /**
     * Gewerke für die Einstellungen: Planer:innen schlank (CraftService::PLANER_VISIBLE), Gewerksleitungen
     * mit Pivot (AddCraftsModal baut daraus manager_id/manager_type) — keine vollen User-Modelle.
     * `shifts_count` nennt die Rückfrage beim Löschen eines Gewerks.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Craft>
     */
    private function craftsForSettings(): \Illuminate\Database\Eloquent\Collection
    {
        $crafts = Craft::query()
            ->with('managingUsers', 'managingFreelancers', 'managingServiceProviders', 'qualifications')
            ->withCount('shifts')
            ->orderBy('position')
            ->get();

        foreach ($crafts as $craft) {
            \Artwork\Modules\Craft\Services\CraftService::slimPlaners($craft);
            $craft->managingUsers->each->setVisible([...User::AVATAR_FIELDS, 'type', 'pivot']);
        }

        return $crafts;
    }

    public function updateShiftSettingsUseFirstNameForSort(
        Request $request,
        ShiftSettings $shiftSettings,
        LoggerInterface $logger
    ): RedirectResponse {
        try {
            $shiftSettings->use_first_name_for_sort = $request->boolean('use_first_name_for_sort');
            $shiftSettings->save();
        } catch (Throwable $t) {
            $logger->error('Failed to save shift setting use_first_name_for_sort: ' . $t->getMessage());

            return $this->redirector->back()->with(
                'error',
                ['shift_settings' => __('flash-messages.shift-settings.error.update')]
            );
        }

        return $this->redirector->back();
    }


    public function updateCalendarAboShowAllShifts(
        Request $request,
        ShiftSettings $shiftSettings,
        LoggerInterface $logger
    ): RedirectResponse {
        try {
            $shiftSettings->calendar_abo_show_all_shifts = $request->boolean('calendar_abo_show_all_shifts');
            $shiftSettings->save();
        } catch (Throwable $t) {
            $logger->error('Failed to save shift setting calendar_abo_show_all_shifts: ' . $t->getMessage());

            return $this->redirector->back()->with(
                'error',
                ['shift_settings' => __('flash-messages.shift-settings.error.update')]
            );
        }

        return $this->redirector->back();
    }

    public function updateAllowShiftOverbooking(
        Request $request,
        ShiftSettings $shiftSettings,
        LoggerInterface $logger
    ): RedirectResponse {
        try {
            $shiftSettings->allow_shift_overbooking = $request->boolean('allow_shift_overbooking');
            $shiftSettings->save();
        } catch (Throwable $t) {
            $logger->error('Failed to save shift setting allow_shift_overbooking: ' . $t->getMessage());

            return $this->redirector->back()->with(
                'error',
                ['shift_settings' => __('flash-messages.shift-settings.error.update')]
            );
        }

        return $this->redirector->back();
    }

    public function updateGranularPermissions(
        Request $request,
        ShiftSettings $shiftSettings,
        ShiftSettingsPermissionService $permissionService
    ): RedirectResponse {
        $enabled = $request->boolean('granular_permissions_enabled');

        // Defaults nur EINMALIG verteilen. Sonst würde ein erneutes Off→On
        // individuell entzogene granulare Rechte wieder zurückbringen.
        if ($enabled && !$shiftSettings->granular_defaults_granted) {
            $permissionService->grantGranularDefaultsToMasterPermissionHolders();
            $shiftSettings->granular_defaults_granted = true;
        }

        $shiftSettings->granular_permissions_enabled = $enabled;
        $shiftSettings->save();

        return $this->redirector->back();
    }

    public function updateOwnRosterUncommittedShiftVisibility(
        Request $request,
        ShiftSettings $shiftSettings
    ): RedirectResponse {
        $shiftSettings->hide_uncommitted_shifts_from_own_roster = $request->boolean(
            'hide_uncommitted_shifts_from_own_roster'
        );
        $shiftSettings->save();

        return $this->redirector->back();
    }

    public function updateShiftConfirmationSettings(
        Request $request,
        ShiftSettings $shiftSettings
    ): RedirectResponse {
        $shiftSettings->shift_confirmation_enabled = $request->boolean('shift_confirmation_enabled');
        $shiftSettings->shift_confirmation_in_history = $request->boolean('shift_confirmation_in_history');
        $shiftSettings->save();

        return $this->redirector->back();
    }

    public function updateProjectAssignmentsEnabled(
        Request $request,
        ShiftSettings $shiftSettings
    ): RedirectResponse {
        $shiftSettings->project_assignments_enabled = $request->boolean('project_assignments_enabled');
        $shiftSettings->save();

        return $this->redirector->back();
    }

    public function updateWorkTimeAccountingEnabled(
        Request $request,
        ShiftSettings $shiftSettings
    ): RedirectResponse {
        $shiftSettings->work_time_accounting_enabled = $request->boolean('work_time_accounting_enabled');
        $shiftSettings->save();

        return $this->redirector->back();
    }

    /**
     * Kennzeichnung kurzfristiger Änderungen an verbindlichen Diensten: Schalter und Stichzeit am
     * Vortag des Dienstbeginns.
     */
    public function updateShortNoticeMarking(Request $request, ShiftSettings $shiftSettings): RedirectResponse
    {
        $validated = $request->validate([
            'short_notice_marking_enabled' => ['required', 'boolean'],
            'short_notice_cutoff_time' => ['required', 'date_format:H:i'],
        ]);

        $shiftSettings->short_notice_marking_enabled = (bool) $validated['short_notice_marking_enabled'];
        $shiftSettings->short_notice_cutoff_time = $validated['short_notice_cutoff_time'];
        $shiftSettings->save();

        return $this->redirector->back();
    }

    /**
     * Nachtarbeitszeitraum (GeneralSettings start_night_time/end_night_time):
     * Stunden in diesem Fenster bucht der WorkTimeBookingService als Nachtstunden.
     */
    public function updateNightTimes(Request $request, GeneralSettings $generalSettings): RedirectResponse
    {
        $validated = $request->validate([
            'start_night_time' => ['required', 'date_format:H:i'],
            'end_night_time' => ['required', 'date_format:H:i', 'different:start_night_time'],
        ]);

        $generalSettings->start_night_time = $validated['start_night_time'];
        $generalSettings->end_night_time = $validated['end_night_time'];
        $generalSettings->save();

        return $this->redirector->back()->with(
            'success',
            ['shift_night_times' => __('The night work period has been saved.')]
        );
    }

    public function saveWarningMultipleAssignments(Request $request): void
    {
        $this->generalSettingsService->updateWarningMultipleAssignmentsFromRequest($request);
    }
}
