<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ApproveActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * "message" is only sent when the user edited the draft. If it is sent, it can't be empty.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'message' => ['sometimes', 'required', 'string', 'max:3000'],
        ];
    }
}
