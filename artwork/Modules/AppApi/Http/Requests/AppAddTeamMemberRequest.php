<?php

namespace Artwork\Modules\AppApi\Http\Requests;

use Illuminate\Validation\Rule;

class AppAddTeamMemberRequest extends AppTeamRightsRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->whereNull('deactivated_at')->where('is_deleted_placeholder', false),
            ],
            ...parent::rules(),
        ];
    }
}
