<?php

namespace Artwork\Modules\Budget\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSageAssignedDataCommentRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sageAssignedDataId' => 'required|int|exists:sage_assigned_data,id',
            'comment' => 'required|string'
        ];
    }
}
