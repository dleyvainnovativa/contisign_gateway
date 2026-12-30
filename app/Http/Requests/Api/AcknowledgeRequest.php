<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class AcknowledgeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'acknowledgements'              => ['required', 'array', 'min:1', 'max:500'],
            'acknowledgements.*.uuid'       => ['required', 'uuid'],
            // 'archived' (moved to successful folder) or 'archive_failed'.
            'acknowledgements.*.result'     => ['required', 'in:archived,archive_failed'],
            'acknowledgements.*.detail'     => ['nullable', 'string', 'max:500'],
        ];
    }
}
