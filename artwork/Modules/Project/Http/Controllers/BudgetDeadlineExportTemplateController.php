<?php

namespace Artwork\Modules\Project\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Modules\Project\Http\Requests\BudgetDeadlineExportTemplateRequest;
use Artwork\Modules\Project\Models\BudgetDeadlineExportTemplate;
use Artwork\Modules\User\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Vorlagen des Budget-Exports nach Stichtag: für alle mit Zugriff auf den Export sichtbar und nutzbar,
 * ändern und löschen nur die anlegende Person oder Admins (BudgetDeadlineExportTemplatePolicy).
 */
class BudgetDeadlineExportTemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(
            BudgetDeadlineExportTemplate::query()
                ->orderBy('name')
                ->get()
                ->map(fn (BudgetDeadlineExportTemplate $template) => $this->serialize($template, $request->user()))
                ->values()
        );
    }

    public function store(BudgetDeadlineExportTemplateRequest $request): JsonResponse
    {
        $template = BudgetDeadlineExportTemplate::create([
            ...$request->templateData(),
            'created_by' => $request->user()->id,
        ]);

        return response()->json($this->serialize($template, $request->user()));
    }

    public function update(
        BudgetDeadlineExportTemplateRequest $request,
        BudgetDeadlineExportTemplate $budgetDeadlineExportTemplate
    ): JsonResponse {
        $this->authorize('update', $budgetDeadlineExportTemplate);

        $budgetDeadlineExportTemplate->update($request->templateData());

        return response()->json($this->serialize($budgetDeadlineExportTemplate->fresh(), $request->user()));
    }

    public function destroy(BudgetDeadlineExportTemplate $budgetDeadlineExportTemplate): JsonResponse
    {
        $this->authorize('delete', $budgetDeadlineExportTemplate);

        $budgetDeadlineExportTemplate->delete();

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(BudgetDeadlineExportTemplate $template, User $user): array
    {
        return [
            'id' => $template->id,
            'name' => $template->name,
            'is_detailed' => $template->is_detailed,
            'columns' => $template->columns,
            'start_date' => $template->start_date?->format('Y-m-d'),
            'end_date' => $template->end_date?->format('Y-m-d'),
            'created_by' => $template->created_by,
            'can_manage' => $user->can('update', $template),
        ];
    }
}
