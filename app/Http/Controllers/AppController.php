<?php

namespace App\Http\Controllers;

use App\Actions\Fortify\PasswordValidationRules;
use App\Providers\RouteServiceProvider;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\Inventory\Services\InventoryShopStartPage;
use Artwork\Modules\GeneralSettings\Services\SetupTokenService;
use Artwork\Modules\Role\Enums\RoleEnum;
use Artwork\Modules\User\Http\Requests\UserCreateRequest;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Services\UserService;
use Artwork\Modules\User\Http\Requests\ToggleUseProjectTimePeriodRequest;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Inertia\Response;
use Inertia\ResponseFactory;
use ZxcvbnPhp\Zxcvbn;

class AppController extends Controller
{
    use PasswordValidationRules;

    public function __construct(
        private readonly UserService $userService,
        private readonly Redirector $redirector,
        private readonly SetupTokenService $setupTokenService,
    ) {
    }

    public function getPasswordScore(Request $request): int
    {
        $validated = $request->validate(['password' => ['required', 'string', 'max:255']]);

        return (new Zxcvbn())->passwordStrength($validated['password'])['score'];
    }

    //@todo: fix phpcs error - refactor function name to toggleHints
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function toggle_hints(): RedirectResponse
    {
        $user = Auth::user();

        $user->update([
            'toggle_hints' => !$user->toggle_hints
        ]);

        return Redirect::back();
    }

    //@todo: fix phpcs error - refactor function name to toggleCalendarSettingsProjectStatus
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function toggle_calendar_settings_project_status(): RedirectResponse
    {
        $user = Auth::user();

        $calendarSettings = $user->calendar_settings()->first();

        $user->calendar_settings()->update([
            'project_status' => !$calendarSettings->project_status
        ]);

        return Redirect::back();
    }

    //@todo: fix phpcs error - refactor function name to toggleCalendarSettingsOptions
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function toggle_calendar_settings_options(): RedirectResponse
    {
        $user = Auth::user();

        $calendarSettings = $user->calendar_settings()->first();

        $user->calendar_settings()->update([
            'options' => !$calendarSettings->options
        ]);

        return Redirect::back();
    }

    //@todo: fix phpcs error - refactor function name to toggleCalendarSettingsProjectManagement
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function toggle_calendar_settings_project_management(): RedirectResponse
    {
        $user = Auth::user();

        $calendarSettings = $user->calendar_settings()->first();

        $user->calendar_settings()->update([
            'project_management' => !$calendarSettings->project_management
        ]);

        return Redirect::back();
    }

    //@todo: fix phpcs error - refactor function name to toggleCalendarSettingsRepeatingEvents
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function toggle_calendar_settings_repeating_events(): RedirectResponse
    {
        $user = Auth::user();

        $calendarSettings = $user->calendar_settings()->first();

        $user->calendar_settings()->update([
            'repeating_events' => !$calendarSettings->repeating_events
        ]);

        return Redirect::back();
    }

    //@todo: fix phpcs error - refactor function name to toggleCalendarSettingsWorkShifts
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function toggle_calendar_settings_work_shifts(): RedirectResponse
    {
        $user = Auth::user();

        $calendarSettings = $user->calendar_settings()->first();

        $user->calendar_settings()->update([
            'work_shifts' => !$calendarSettings->work_shifts
        ]);

        return Redirect::back();
    }

    public function toggleCalendarSettingsUseProjectPeriod(
        ToggleUseProjectTimePeriodRequest $request
    ): RedirectResponse|bool {
        $user = $this->userService->getAuthUser();
        $user->calendarSettingsFor($request->boolean('is_planning'), $request->boolean('is_daily_view'))->update([
            'use_project_time_period' => $request->boolean('use_project_time_period'),
            'time_period_project_id' => $request->integer('project_id')
        ]);

        if ($request->boolean('is_axios')) {
            return true;
        }

        // Aus dem Planungskalender heraus dort bleiben, statt im normalen Kalender zu landen
        return $this->redirector->route(
            $request->boolean('is_planning') ? 'planning-event-calendar.index' : 'events'
        );
    }

    public function toggleCalendarSettingsUseProjectPeriodShiftPlan(
        ToggleUseProjectTimePeriodRequest $request
    ): RedirectResponse|bool {
        $user = $this->userService->getAuthUser();
        $settings = $request->boolean('is_daily_view')
            ? $user->shift_plan_daily_settings()
            : $user->shift_plan_settings();

        $settings->update([
            'use_project_time_period' => $request->boolean('use_project_time_period'),
            'time_period_project_id' => $request->integer('project_id')
        ]);

        if ($request->boolean('is_axios')) {
            return true;
        }

        return $this->redirector->route('shifts.plan');
    }

    public function index(
        Request $request,
        GeneralSettings $settings,
        InventoryShopStartPage $shopStartPage
    ): RedirectResponse {
        if (!$settings->setup_finished) {
            return Redirect::route('setup');
        }

        // Shop als Startseite: Besucher*innen ohne Anmeldung landen im Shop, Geräte des Hauses bei der Anmeldung
        return $shopStartPage->sendsToShop($request) ? Redirect::route('shop.index') : Redirect::route('login');
    }

    public function showSetupPage(
        Request $request,
        GeneralSettings $settings
    ): RedirectResponse|Response|ResponseFactory {
        //setup process finished
        if ($settings->setup_finished) {
            return Redirect::route('login');
        }

        // Ohne ENV-Token und ohne gespeicherten Hash (z. B. Installation ohne Docker-Entrypoint)
        // wird hier einmalig ein Token erzeugt; den Klartext sieht nur, wer das Server-Log lesen kann.
        $generatedToken = $this->setupTokenService->ensureToken();
        if ($generatedToken !== null) {
            Log::warning(
                'artwork setup token generated. Open the setup URL to create the first administrator: '
                . $this->setupTokenService->setupUrl($generatedToken)
            );
        }

        return inertia('Auth/Register', [
            'setupToken' => (string) $request->query('token', ''),
            'setupTokenFromEnv' => $this->setupTokenService->configuredToken() !== null,
        ]);
    }

    public function createAdmin(
        UserCreateRequest $request,
        GeneralSettings $settings,
        StatefulGuard $guard
    ): Redirector|Application|RedirectResponse {
        // Account-Takeover-Schutz: nach abgeschlossenem Setup darf hier kein weiterer
        // Admin mehr anonym angelegt werden (der GET-Handler leitet bereits um, der POST
        // war bislang ungeschützt).
        abort_if($settings->setup_finished, 403);

        // Der erste Admin braucht den Einmal-Token aus Log/ENV, sonst wird der erste Besucher einer
        // frisch deployten Instanz Admin.
        if (!$this->setupTokenService->isValid($request->input('setup_token'))) {
            throw ValidationException::withMessages([
                'setup_token' => __('The setup token is invalid.'),
            ]);
        }

        // Lock gegen parallele Setup-POSTs; die Prüfung wird innerhalb des Locks wiederholt.
        return Cache::lock('setup', 10)->block(
            5,
            function () use ($request, $settings, $guard): Redirector|Application|RedirectResponse {
                $settings->refresh();
                abort_if($settings->setup_finished, 403);

                return $this->createInitialAdmin($request, $settings, $guard);
            }
        );
    }

    private function createInitialAdmin(
        UserCreateRequest $request,
        GeneralSettings $settings,
        StatefulGuard $guard
    ): Redirector|Application|RedirectResponse {
        /** @var User $user */
        $user = User::create($request->userData());

        $user->assignRole(RoleEnum::ARTWORK_ADMIN->value);
        $this->userService->initializeAccountDefaults($user);
        $guard->login($user);

        $settings->setup_finished = true;
        $settings->company_name = $request['business'];
        $settings->save();

        $this->setupTokenService->clear();

        return redirect(RouteServiceProvider::HOME);
    }
}
