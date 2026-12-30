<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class DocumentStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Bounded batch — never one HTTP request per document.
            'uuids'   => ['required', 'array', 'min:1', 'max:500'],
            'uuids.*' => ['uuid'],
        ];
    }
}
