<?php

namespace App\Http\Controllers;

use Artwork\Modules\Project\Http\Requests\StoreProjectRoleRequest;
use Artwork\Modules\Project\Models\ProjectRole;
use Artwork\Modules\Project\Services\ProjectRoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ProjectRoleController extends Controller
{

    public function __construct(
        private readonly ProjectRoleService $projectRoleService
    ) {
    }

    /**
     * Rollen in ihrer Reihenfolge, je Rolle mit der Zahl der Teamzuordnungen (`usage_count`).
     */
    public function index(): \Inertia\Response
    {
        $usageCounts = $this->projectRoleService->usageCounts();

        return Inertia::render('Settings/ProjectRoles', [
            'projectRoles' => ProjectRole::query()
                ->get(['id', 'name', 'position'])
                ->map(static fn (ProjectRole $projectRole): array => [
                    'id' => $projectRole->id,
                    'name' => $projectRole->name,
                    'position' => $projectRole->position,
                    'usage_count' => $usageCounts[$projectRole->id] ?? 0,
                ])
                ->values(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): void
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreProjectRoleRequest $request): void
    {
        $this->projectRoleService->createByRequest($request->validated());

        session()->flash('success', __('Project role created'));
    }

    /**
     * Display the specified resource.
     */
    public function show(ProjectRole $projectRole): void
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ProjectRole $projectRole): void
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(StoreProjectRoleRequest $request, ProjectRole $projectRole): void
    {
        $this->projectRoleService->updateByRequest($projectRole, $request->validated());

        session()->flash('success', __('Project role saved'));
    }

    /**
     * Speichert die Reihenfolge: `ids` sind die Rollen in der gewünschten Reihenfolge.
     */
    public function reorder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['required', 'integer', 'distinct', Rule::exists('project_roles', 'id')],
        ]);

        $this->projectRoleService->reorder(array_map('intval', $validated['ids']));

        return Redirect::back()->with('success', __('Order saved'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ProjectRole $projectRole): void
    {
        $this->projectRoleService->delete($projectRole);

        session()->flash('success', __('Project role deleted'));
    }
}
