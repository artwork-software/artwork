<?php

namespace App\Http\Requests;

use Artwork\Modules\Craft\Models\Craft;
use Artwork\Modules\Craft\Services\CraftScopeService;
use Artwork\Modules\Shift\Rules\IsoWeekExists;
use Artwork\Modules\User\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Festschreibungs-Anfrage im Freigabe-Workflow. Wie bei der direkten Festschreibung
 * (CommitShiftsRequest) dürfen Nicht-Admins nur Gewerke einreichen, die sie planen dürfen
 * (CraftScopeService); fremde Gewerke → 422.
 */
class StoreShiftPlanRequestRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // KW 53 nur in 53-Wochen-Jahren (IsoWeekExists) — eine Anfrage für eine nicht
            // existierende KW würde sonst still auf die letzte KW des Jahres gedeckelt.
            'week_number' => ['required', 'integer', 'min:1', 'max:53', new IsoWeekExists('year')],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            // Entweder ein einzelnes Gewerk (Altbestand) oder eine Mehrfachauswahl —
            // die Anfragen werden im Controller weiterhin pro Gewerk getrennt angelegt.
            'craft_id' => ['required_without:craft_ids', 'integer', 'exists:crafts,id'],
            'craft_ids' => ['required_without:craft_id', 'array', 'min:1'],
            'craft_ids.*' => ['integer', 'distinct', 'exists:crafts,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var User|null $user */
            $user = $this->user();
            if ($user === null) {
                return;
            }

            $craftIds = $this->input('craft_ids');
            if (!is_array($craftIds) || $craftIds === []) {
                $craftIds = [$this->input('craft_id')];
            }

            $forbidden = app(CraftScopeService::class)->forbiddenCraftIds(
                $user,
                array_values(array_filter(array_map('intval', $craftIds)))
            );
            if ($forbidden === []) {
                return;
            }

            $names = Craft::query()->whereKey($forbidden)->orderBy('name')->pluck('name')->all();
            $validator->errors()->add(
                'craft_ids',
                __('You are not allowed to commit this craft.')
                    . ($names !== [] ? ' (' . implode(', ', $names) . ')' : '')
            );
        });
    }
}
