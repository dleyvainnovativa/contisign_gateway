<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class EnrollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authenticated by the enrollment code itself
    }

    public function rules(): array
    {
        return [
            'code'        => ['required', 'string', 'max:64'],
            'name'        => ['nullable', 'string', 'max:255'],
            'hostname'    => ['nullable', 'string', 'max:255'],
            'app_version' => ['nullable', 'string', 'max:50'],
        ];
    }
}
