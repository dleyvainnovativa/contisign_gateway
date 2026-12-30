<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class AgentEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'events'                => ['required', 'array', 'min:1', 'max:200'],
            'events.*.type'         => ['required', 'string', 'max:100'],
            'events.*.document_uuid' => ['nullable', 'uuid'],
            'events.*.message'      => ['nullable', 'string', 'max:1000'],
            'events.*.context'      => ['nullable', 'array'],
            'events.*.occurred_at'  => ['nullable', 'date'],
        ];
    }
}
