<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maxKb = (int) config('gateway.validation.max_file_mb', 15) * 1024;

        return [
            // Client-generated, persistent idempotency key.
            'uuid'              => ['required', 'uuid'],
            'file'              => ['required', 'file', "max:$maxKb"],
            'original_filename' => ['nullable', 'string', 'max:512'],
            'relative_path'     => ['nullable', 'string', 'max:1024'],
            'sha256'            => ['nullable', 'string', 'size:64'],
            'extension'         => ['nullable', 'string', 'max:12'],
        ];
    }
}
