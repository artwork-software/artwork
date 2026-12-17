<?php

namespace Artwork\Modules\Crm\Http\Controllers;

use App\Http\Controllers\Controller;
use Artwork\Core\Validation\Rules\HexColorRule;
use Artwork\Core\Validation\Rules\IconNameRule;
use Artwork\Modules\Crm\Events\CrmSettingsChanged;
use Artwork\Modules\Crm\Models\CrmContactType;
use Artwork\Modules\Crm\Services\CrmContactTypeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Artwork\Modules\Shift\Support\SafeBroadcast;

class CrmContactTypeController extends Controller
{
    public function __construct(
        private readonly CrmContactTypeService $service,
    ) {
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'icon' => ['nullable', 'string', new IconNameRule()],
            'color' => ['nullable', 'string', new HexColorRule()],
            'is_organization' => 'sometimes|boolean',
            'properties' => 'sometimes|array',
            'properties.*.id' => 'required|integer|exists:crm_properties,id',
            'properties.*.is_required' => 'boolean',
            'properties.*.show_in_list' => 'boolean',
            'properties.*.is_filterable' => 'boolean',
            'properties.*.sort_order' => 'nullable|integer',
        ]);

        $properties = $validated['properties'] ?? null;
        unset($validated['properties']);

        $validated['slug'] = $this->uniqueSlug($validated['name']);

        $type = $this->service->store($validated);

        if ($properties !== null) {
            $this->service->syncProperties($type, $properties);
        }

        SafeBroadcast::send(new CrmSettingsChanged());

        return redirect()->back()->with('success', __('Contact type created'));
    }

    /**
     * Slug ist eindeutig (auch gegenüber gelöschten Typen) – vorher 500 bei gleichem Namen.
     */
    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'type';
        $slug = $base;
        for ($suffix = 2; CrmContactType::withTrashed()->where('slug', $slug)->exists(); $suffix++) {
            $slug = $base . '-' . $suffix;
        }

        return $slug;
    }

    public function update(Request $request, CrmContactType $crmContactType): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'icon' => ['nullable', 'string', new IconNameRule()],
            'color' => ['nullable', 'string', new HexColorRule()],
            'is_organization' => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
            'sort_order' => 'sometimes|integer',
            'properties' => 'sometimes|array',
            'properties.*.id' => 'required|integer|exists:crm_properties,id',
            'properties.*.is_required' => 'boolean',
            'properties.*.show_in_list' => 'boolean',
            'properties.*.is_filterable' => 'boolean',
            'properties.*.sort_order' => 'nullable|integer',
        ]);

        $properties = $validated['properties'] ?? null;
        unset($validated['properties']);

        $this->service->update($crmContactType, $validated);

        if ($properties !== null) {
            $this->service->syncProperties($crmContactType, $properties);
        }

        SafeBroadcast::send(new CrmSettingsChanged());

        return redirect()->back()->with('success', __('Contact type saved'));
    }

    public function reorder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'types' => 'required|array',
            'types.*.id' => 'required|integer|exists:crm_contact_types,id',
            'types.*.sort_order' => 'required|integer',
        ]);

        $this->service->reorder($validated['types']);

        SafeBroadcast::send(new CrmSettingsChanged());

        return redirect()->back();
    }

    public function syncProperties(Request $request, CrmContactType $crmContactType): RedirectResponse
    {
        $validated = $request->validate([
            'properties' => 'present|array',
            'properties.*.id' => 'required|integer|exists:crm_properties,id',
            'properties.*.is_required' => 'boolean',
            'properties.*.show_in_list' => 'boolean',
            'properties.*.is_filterable' => 'boolean',
            'properties.*.sort_order' => 'nullable|integer',
        ]);

        $this->service->syncProperties($crmContactType, $validated['properties']);

        SafeBroadcast::send(new CrmSettingsChanged());

        return redirect()->back()->with('success', __('Contact type saved'));
    }

    public function destroy(CrmContactType $crmContactType): RedirectResponse
    {
        $this->service->destroy($crmContactType);

        SafeBroadcast::send(new CrmSettingsChanged());

        return redirect()->back()->with('success', __('Contact type deleted'));
    }
}
