<?php

namespace App\Http\Controllers;

use Artwork\Modules\MoneySource\Models\MoneySourceCategory;
use Artwork\Modules\MoneySource\Models\MoneySourceCategoryMapping;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;

class MoneySourceCategoryController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        MoneySourceCategory::create(['name' => $this->validatedName($request)]);

        return Redirect::back()->with('success', __('Source category created'));
    }

    /**
     * Umbenennen: die Zuordnungen der Finanzierungsquellen bleiben erhalten.
     */
    public function update(Request $request, MoneySourceCategory $moneySourceCategory): RedirectResponse
    {
        $moneySourceCategory->update(['name' => $this->validatedName($request, $moneySourceCategory)]);

        return Redirect::back()->with('success', __('Source category saved'));
    }

    public function destroy(MoneySourceCategory $moneySourceCategory): RedirectResponse
    {
        foreach (
            MoneySourceCategoryMapping::query()
                ->where('money_source_category_id', '=', $moneySourceCategory->id)
                ->get() as $moneySourceCategoryMapping
        ) {
            $moneySourceCategoryMapping->delete();
        }

        $moneySourceCategory->delete();

        return Redirect::back()->with('success', __('Source category deleted'));
    }

    /**
     * Name ohne Leerzeichen am Rand und eindeutig unter den Quellenkategorien.
     */
    private function validatedName(Request $request, ?MoneySourceCategory $ignore = null): string
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => trim($request->input('name'))]);
        }

        return $request->validate(
            [
                'name' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('money_source_categories', 'name')->ignore($ignore?->id),
                ],
            ],
            [
                'name.required' => __('Please enter a name for the source category.'),
                'name.unique' => __('A source category with this name already exists.'),
            ]
        )['name'];
    }
}
