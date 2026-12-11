<?php

namespace Artwork\Modules\User\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\User\Http\Requests\StoreUserWorkTimePatternRequest;
use Artwork\Modules\User\Http\Requests\UpdateUserWorkTimePatternRequest;
use Artwork\Modules\User\Models\UserWorkTimePattern;
use Artwork\Modules\User\Services\UserWorkTimePatternService;
use Artwork\Modules\User\Services\WorkingHourCacheService;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Artwork\Modules\WorkTime\Support\WorkTimeAccounting;

class UserWorkTimePatternController extends Controller
{
    public function __construct(
        protected UserWorkTimePatternService $userWorkTimePatternService,
        protected WorkingHourCacheService $workingHourCacheService,
    ) {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(): \Inertia\Response
    {
        abort_unless(WorkTimeAccounting::isEnabled(), 403);

        return Inertia::render('Settings/WorkTimePattern/Index', [
            // users_count: Personen, deren Arbeitszeit-Sätze das Muster verwenden (für Zeile und Löschdialog)
            'workTimePatterns' => UserWorkTimePattern::query()
                ->withCount(['userWorkTime as users_count' => static function ($query): void {
                    $query->select(DB::raw('count(distinct user_id)'));
                }])
                ->orderBy('name')
                ->get(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreUserWorkTimePatternRequest $request): \Illuminate\Http\RedirectResponse
    {
        $this->userWorkTimePatternService->create($request->patternData());

        return redirect()->route('shift.work-time-pattern')
            ->with('success', __('Work time pattern created'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(
        UpdateUserWorkTimePatternRequest $request,
        UserWorkTimePattern $userWorkTimePattern
    ): \Illuminate\Http\RedirectResponse {
        $this->userWorkTimePatternService->update($userWorkTimePattern, $request->patternData());

        $affectedUserIds = $userWorkTimePattern->userWorkTime()->pluck('user_id')->unique();
        foreach ($affectedUserIds as $userId) {
            $this->workingHourCacheService->forgetForEntity('user', $userId);
        }

        return redirect()->route('shift.work-time-pattern')
            ->with('success', __('Work time pattern saved'));
    }

    /**
     * Muster löschen: Die Arbeitszeit-Sätze der Personen bleiben mit ihren Tagessollzeiten erhalten und
     * verlieren nur den Verweis auf das Muster (spätere Änderungen an Mustern erreichen sie nicht mehr).
     */
    public function destroy(UserWorkTimePattern $userWorkTimePattern): \Illuminate\Http\RedirectResponse
    {
        $affectedUserIds = $userWorkTimePattern->userWorkTime()->pluck('user_id')->unique();

        $this->userWorkTimePatternService->delete($userWorkTimePattern);

        foreach ($affectedUserIds as $userId) {
            $this->workingHourCacheService->forgetForEntity('user', $userId);
        }

        return redirect()->route('shift.work-time-pattern')
            ->with('success', __('Work time pattern deleted'));
    }
}
