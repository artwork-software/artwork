<?php

namespace Artwork\Modules\User\Http\Requests;

class UpdateUserWorkTimePatternRequest extends StoreUserWorkTimePatternRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'id' => 'required|integer|exists:user_work_time_patterns,id',
            ...parent::rules()
        ];
    }

    /**
     * Die ID dient nur der Prüfung, gespeichert wird das Muster aus der Route.
     *
     * @return array<string, mixed>
     */
    public function patternData(): array
    {
        $data = parent::patternData();
        unset($data['id']);

        return $data;
    }
}
