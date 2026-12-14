<?php

namespace App\Http\Controllers;

use Artwork\Modules\Project\Models\ProjectState;
use Illuminate\Http\RedirectResponse;
use Artwork\Core\Validation\MasterDataName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;

class ProjectStatesController extends Controller
{
    /**
     * Farbe eines Status, der ohne Farbe angelegt wird (Spalte ist Pflicht).
     */
    private const DEFAULT_COLOR = '#FCFCFB';

    public function store(Request $request): void
    {
        MasterDataName::validate($request);

        ProjectState::create([
            'name' => $request->name,
            'color' => $request->input('color') ?: self::DEFAULT_COLOR,
            'is_planning' => $request->boolean('is_planning'),
        ]);
    }

    public function destroy(ProjectState $projectStates): void
    {
        $projectStates->delete();
    }

    public function forceDelete(int $id): RedirectResponse
    {
        $projectStates = ProjectState::onlyTrashed()->findOrFail($id);
        $projectStates->forceDelete();

        return Redirect::route('projects.settings.trashed');
    }

    public function restore(int $id): RedirectResponse
    {
        $projectStates = ProjectState::onlyTrashed()->findOrFail($id);
        $projectStates->restore();

        return Redirect::route('projects.settings.trashed');
    }

    public function update(Request $request, ProjectState $projectStates): void
    {
        MasterDataName::validate($request, updating: true);

        $attributes = array_filter(
            $request->only(['name', 'color']),
            static fn (mixed $value): bool => $value !== null && $value !== ''
        );
        if ($request->has('is_planning')) {
            $attributes['is_planning'] = $request->boolean('is_planning');
        }

        $projectStates->update($attributes);
    }
}
