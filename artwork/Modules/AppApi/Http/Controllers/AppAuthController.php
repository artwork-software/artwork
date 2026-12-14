<?php

namespace Artwork\Modules\AppApi\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\AppApi\Http\Requests\AppDiscoverRequest;
use Artwork\Modules\AppApi\Http\Requests\AppLoginRequest;
use Artwork\Modules\AppApi\Services\AppCrmService;
use Artwork\Modules\AppApi\Services\AppInventoryService;
use Artwork\Modules\AppApi\Services\AppShiftPlanService;
use Artwork\Modules\AppApi\Services\AppSystemComponentService;
use Artwork\Modules\AppApi\Services\AppTokenService;
use Artwork\Modules\AppApi\Services\AppTwoFactorAuthenticationService;
use Artwork\Modules\AppApi\Support\PublicFileUrl;
use Artwork\Modules\ExternalUserManagement\Service\CredentialLoginService;
use Artwork\Modules\ExternalUserManagement\Service\TrustedLoginSources;
use Artwork\Modules\GeneralSettings\Models\GeneralSettings;
use Artwork\Modules\ModuleSettings\Services\ModuleSettingsService;
use Artwork\Modules\Ticketing\Services\TicketingDoorService;
use Artwork\Modules\User\Models\User;
use Artwork\Modules\User\Repositories\UserRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\AccessToken;

class AppAuthController extends Controller
{
    public function __construct(
        private readonly AppTwoFactorAuthenticationService $twoFactorAuthenticationService,
        private readonly CredentialLoginService $credentialLoginService,
        private readonly AppShiftPlanService $shiftPlanService,
        private readonly UserRepository $userRepository,
        private readonly AppTokenService $appTokenService,
        private readonly TicketingDoorService $door,
        private readonly AppInventoryService $inventory,
        private readonly TrustedLoginSources $trustedLoginSources,
        private readonly AppSystemComponentService $systemComponents,
        private readonly AppCrmService $crm,
        private readonly ModuleSettingsService $moduleSettingsService,
    ) {
    }

    /**
     * Lets the app find the instance that holds an account before it sends a
     * password anywhere. Only a hash of the email arrives here, so instances
     * never see addresses of other customers' users.
     */
    public function discover(AppDiscoverRequest $request, GeneralSettings $generalSettings): JsonResponse
    {
        return response()->json([
            'known' => $this->userRepository->existsWithEmailHash($request->validated('email_hash')),
            'name' => $generalSettings->page_title,
        ]);
    }

    public function login(AppLoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // Same credential path as the web login form: LDAP bind, OIDC lockout, timing-safe local hash.
        try {
            $user = $this->credentialLoginService->attempt($validated['email'], $validated['password']);
        } catch (ValidationException) {
            // Deactivated accounts (reported only after a valid password). Same answer as any other
            // failed attempt, the app has no separate message for it.
            $user = null;
        }

        if ($user === null) {
            // Uniform message — never reveal whether the email exists.
            return response()->json(['message' => __('These credentials do not match our records.')], 401);
        }

        if (
            !$this->twoFactorAuthenticationService->verify(
                $user,
                $validated['code'] ?? null,
                $validated['recovery_code'] ?? null,
            )
        ) {
            return response()->json([
                'message' => __('A valid two-factor authentication code is required.'),
                'two_factor_required' => true,
                'errors' => [
                    'code' => [__('The provided two factor authentication code was invalid.')],
                ],
            ], 422);
        }

        $token = $this->appTokenService->issue($user, $validated['device_name']);
        $this->trustedLoginSources->rememberIp($user, $request->ip());

        return response()->json([
            'token' => $token,
            'user' => $this->userPayload($user),
        ]);
    }

    /**
     * The instance block: the house's big logo stands in for missing photos as in the web (big_logo); the
     * time zone is the one core keeps venue clock times in.
     */
    public function me(Request $request, GeneralSettings $generalSettings): JsonResponse
    {
        $logoPath = $generalSettings->big_logo_path;

        return response()->json([
            'user' => $this->userPayload($request->user()),
            'instance' => [
                'logo_url' => $logoPath ? PublicFileUrl::for($logoPath) : null,
                'timezone' => config('app.timezone'),
            ],
        ]);
    }

    public function logout(Request $request): Response
    {
        // App routes are bearer-only (api.app), so the current token is always a real access token.
        $token = $request->user()->token();
        if ($token instanceof AccessToken) {
            $token->revoke();
        }

        return response()->noContent();
    }

    /**
     * The app validates this shape (id, name, email, permissions) on the
     * device — removing or renaming fields breaks logins there. The permissions
     * block drives menu visibility in the app: can_view_shift_plan follows the
     * shift-plan endpoints (own roster permission + shift plan module), so the
     * app never shows a Dienstplan that answers 403; can_run_ticket_admission,
     * can_view_inventory, can_view_crm and can_view_tasks follow their endpoints the same way.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     email: string,
     *     permissions: array{
     *         can_view_shift_plan: bool,
     *         can_run_ticket_admission: bool,
     *         can_view_inventory: bool,
     *         can_create_events: bool,
     *         can_view_crm: bool,
     *         can_view_tasks: bool,
     *     },
     * }
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->full_name,
            'email' => $user->email,
            'permissions' => [
                'can_view_shift_plan' => $this->shiftPlanService->canViewOwnShiftPlan($user),
                'can_run_ticket_admission' => $this->door->mayRunDoor($user),
                'can_view_inventory' => $this->inventory->canViewInventory($user),
                'can_create_events' => $this->systemComponents->canCreateEvents($user),
                'can_view_crm' => $this->crm->canViewCrm($user),
                'can_view_tasks' => $this->moduleSettingsService->isModuleOpenFor($user, 'tasks'),
            ],
        ];
    }
}
